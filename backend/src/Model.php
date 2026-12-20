<?php
declare(strict_types=1);

namespace App;

/**
 * Character n-gram TF-IDF + Logistic Regression inference in plain PHP.
 *
 * Reproduces the scikit-learn pipeline saved by ml/train_model.py:
 *   normalize_url -> [host only] -> lower-case -> collapse whitespace
 *   -> char 3-5-grams -> tf * idf -> l2 norm -> w.x + b -> sigmoid
 * Weights come from backend/models/*.php, written by ml/export_model.py.
 * With OPcache enabled the weight arrays are compiled once and shared by
 * every request.
 */
final class Model
{
    /** @var array<string, array{0: float, 1: float}> */
    private array $weights;

    /** @param array<string, mixed> $meta */
    private function __construct(public readonly array $meta)
    {
        $this->weights = $meta['weights'];
    }

    public static function load(string $file): self
    {
        if (!is_file($file)) {
            throw new \RuntimeException("Model file not found: $file (run: python ml/export_model.py)");
        }

        return new self(require $file);
    }

    public function title(): string
    {
        return (string) $this->meta['title'];
    }

    public function version(): ?string
    {
        return $this->meta['model_version'] ?? null;
    }

    /** The text the vectoriser sees for a raw URL. */
    public function view(string $url): string
    {
        $url = UrlUtils::normalizeUrl($url);
        if ($this->meta['view'] === 'host_only') {
            $url = UrlUtils::hostOnly($url);
        }

        return $url;
    }

    /** Probability of class 1 (Phishing), as predict_proba(...)[0][1]. */
    public function phishingProbability(string $url): float
    {
        $text = mb_strtolower($this->view($url), 'UTF-8');
        $text = preg_replace('/[' . UrlUtils::PY_SPACE . ']{2,}/u', ' ', $text) ?? $text;
        $chars = mb_str_split($text);
        $len = count($chars);
        [$minN, $maxN] = $this->meta['ngram_range'];

        $tf = [];
        for ($n = $minN; $n <= min($maxN, $len); $n++) {
            for ($i = 0; $i + $n <= $len; $i++) {
                $gram = implode('', array_slice($chars, $i, $n));
                if (isset($this->weights[$gram])) {
                    $tf[$gram] = ($tf[$gram] ?? 0) + 1;
                }
            }
        }
        $sq = 0.0;
        foreach ($tf as $gram => $count) {
            $w = $count * $this->weights[$gram][0];
            $sq += $w * $w;
        }
        $z = (float) $this->meta['intercept'];
        if ($sq > 0.0) {
            $norm = sqrt($sq);
            foreach ($tf as $gram => $count) {
                $z += ($count * $this->weights[$gram][0] / $norm) * $this->weights[$gram][1];
            }
        }

        return 1.0 / (1.0 + exp(-$z));
    }
}
