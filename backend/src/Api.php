<?php
declare(strict_types=1);

namespace App;

/**
 * The REST API: GET /health, POST /predict, POST /attack.
 *
 * Same contract as the original Flask app (JSON bodies, field names, 400 on
 * invalid input), so the Angular frontend works unchanged. handle() is pure
 * (no globals), which lets the PHPUnit tests call it without a web server.
 */
final class Api
{
    public const MAX_URL_LENGTH = 2048;
    public const ATTACK_NOTES = [
        'subdomain' => 'Prepends sensitive subdomain words. Keeps the registered domain.',
        'typo' => 'Swaps, drops or duplicates letters in the main domain label. Creates a lookalike domain.',
        'tldswap' => 'Replaces the top-level domain. Creates a lookalike domain.',
        'homoglyph' => 'Replaces letters with Cyrillic look-alikes (IDNA-encoded). Creates a lookalike domain.',
        'template' => 'Rewrites the URL to PhiUSIIL\'s benign template https://www.<host>. Keeps the domain.',
        'padding' => 'Appends trust words to the path. Keeps the domain.',
        'path' => 'Appends sensitive path segments. Keeps the domain.',
    ];
    public const DISCLAIMER = 'Research/teaching prototype only. This model relies heavily on URL '
        . 'templates and misses many phishing URLs that look like normal homepages. '
        . 'Do not use it to make real security decisions.';

    /** @param array<string, Model> $models keyed "original" (required) and "host_only" (optional) */
    public function __construct(private readonly array $models)
    {
        if (!isset($models['original'])) {
            throw new \InvalidArgumentException('The original model is required');
        }
    }

    public function model(string $key): Model
    {
        return $this->models[$key] ?? throw new \InvalidArgumentException("Unknown model: $key");
    }

    /** Load every exported model found in a directory. */
    public static function fromDirectory(string $dir): self
    {
        $models = ['original' => Model::load($dir . '/original.php')];
        if (is_file($dir . '/host_only.php')) {
            $models['host_only'] = Model::load($dir . '/host_only.php');
        }

        return new self($models);
    }

    /**
     * @return array{0: int, 1: array<string, mixed>} HTTP status and JSON body
     */
    public function handle(string $method, string $path, string $body = '', string $contentType = 'application/json'): array
    {
        $path = '/' . trim(parse_url($path, PHP_URL_PATH) ?: '/', '/');
        $routes = ['/health' => 'GET', '/predict' => 'POST', '/attack' => 'POST'];
        if (!isset($routes[$path])) {
            return [404, ['error' => 'Not found']];
        }
        if ($method !== $routes[$path]) {
            return [405, ['error' => 'Method not allowed']];
        }
        if ($path === '/health') {
            return [200, $this->health()];
        }
        $data = self::decodeJson($body, $contentType);
        try {
            return $path === '/predict' ? $this->predict($data) : $this->attack($data);
        } catch (\ValueError|\TypeError $e) {
            return [400, ['error' => 'Invalid input', 'detail' => $e->getMessage()]];
        } catch (\Throwable $e) {
            error_log("Request failed: $e");

            return [500, ['error' => ($path === '/predict' ? 'Prediction' : 'Attack') . ' processing failed']];
        }
    }

    /** Like Flask's request.get_json(silent=True): null unless a JSON object was sent. */
    private static function decodeJson(string $body, string $contentType): mixed
    {
        if (stripos($contentType, 'json') === false) {
            return null;
        }
        try {
            $decoded = json_decode($body, false, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        // Objects become associative arrays; anything else (list, string, ...) is rejected later.
        return $decoded instanceof \stdClass ? json_decode($body, true) : false;
    }

    private static function isObject(mixed $data): bool
    {
        return is_array($data);
    }

    /** @return array<string, mixed> */
    private function health(): array
    {
        $original = $this->models['original'];

        return [
            'status' => 'ok',
            'features' => count($original->meta['features']),
            'task' => $original->meta['task'],
            'model_version' => $original->version(),
            'models' => array_keys($this->models),
            'attack_families' => Attacks::allFamilies(),
            'runtime' => 'php ' . PHP_VERSION,
        ];
    }

    /** @return array{0: int, 1: array<string, mixed>}|null */
    private static function validateUrl(mixed $data, ?string &$url): ?array
    {
        if (!self::isObject($data)) {
            return [400, ['error' => 'Expected a JSON object']];
        }
        $value = $data['URL'] ?? null;
        if (!is_string($value) || preg_replace('/[' . UrlUtils::PY_SPACE . ']/u', '', $value) === '') {
            return [400, ['error' => 'URL must be a non-empty string']];
        }
        if (mb_strlen($value) > self::MAX_URL_LENGTH) {
            return [400, ['error' => 'URL longer than ' . self::MAX_URL_LENGTH . ' characters']];
        }
        $url = $value;

        return null;
    }

    private static function round4(float $x): float
    {
        return (float) sprintf('%.4f', $x); // correctly rounded, like Python's round(x, 4)
    }

    /** Predictions from every loaded model for one URL. */
    public function score(string $url): array
    {
        $out = [];
        foreach ($this->models as $key => $model) {
            $p = $model->phishingProbability($url);
            $phishing = $p > 0.5; // argmax([1 - p, p]) picks class 0 on a tie
            $out[$key] = [
                'title' => $model->title(),
                'prediction' => $model->meta['class_names'][$phishing ? 1 : 0],
                'is_phishing' => $phishing,
                'phishing_probability' => self::round4($p),
            ];
        }

        return $out;
    }

    /** @return array{0: int, 1: array<string, mixed>} */
    private function predict(mixed $data): array
    {
        if (!self::isObject($data)) {
            return [400, ['error' => 'Expected a JSON object']];
        }
        $features = $this->models['original']->meta['features'];
        $missing = array_values(array_diff($features, array_keys($data)));
        $extra = array_values(array_diff(array_map('strval', array_keys($data)), $features));
        if ($missing || $extra) {
            return [400, ['error' => 'Input schema mismatch', 'missing' => $missing, 'extra' => $extra]];
        }
        if ($error = self::validateUrl($data, $url)) {
            return $error;
        }
        $model = $this->models['original'];
        $p = $model->phishingProbability($url);
        $phishing = $p > 0.5;

        return [200, [
            'prediction' => $model->meta['class_names'][$phishing ? 1 : 0],
            'is_phishing' => $phishing,
            'phishing_probability' => self::round4($p),
            'probabilities' => [self::round4(1.0 - $p), self::round4($p)],
            'task' => $model->meta['task'],
            'model_version' => $model->version(),
            'models' => $this->score($url),
            'disclaimer' => self::DISCLAIMER,
        ]];
    }

    /** @return array{0: int, 1: array<string, mixed>} */
    private function attack(mixed $data): array
    {
        if ($error = self::validateUrl($data, $url)) {
            return $error;
        }
        $families = Attacks::allFamilies();
        $family = $data['family'] ?? null;
        if (!in_array($family, $families, true)) {
            return [400, ['error' => 'family must be one of [\'' . implode("', '", $families) . '\']']];
        }
        $depth = $data['depth'] ?? 1;
        if (is_float($depth) && floor($depth) === $depth) {
            $depth = (int) $depth;
        }
        if ($family !== 'template' && !in_array($depth, Attacks::DEPTHS, true)) {
            return [400, ['error' => 'depth must be one of [1, 2, 3]']];
        }
        $seed = $data['seed'] ?? 1337;
        if (!is_int($seed)) {
            return [400, ['error' => 'seed must be an integer']];
        }
        $mutated = Attacks::mutateUrl($url, $family, is_int($depth) ? $depth : 1, new PyRandom($seed));
        if (mb_strlen($mutated) > self::MAX_URL_LENGTH) {
            return [400, ['error' => 'Mutated URL is too long']];
        }

        return [200, [
            'family' => $family,
            'depth' => $family !== 'template' ? $depth : null,
            'seed' => $seed,
            'identity' => Attacks::IDENTITY[$family],
            'note' => self::ATTACK_NOTES[$family],
            'original' => ['URL' => $url, 'models' => $this->score($url)],
            'mutated' => ['URL' => $mutated, 'models' => $this->score($mutated)],
            'disclaimer' => self::DISCLAIMER,
        ]];
    }
}
