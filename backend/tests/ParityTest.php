<?php
declare(strict_types=1);

namespace Tests;

use App\Attacks;
use App\PyRandom;
use App\UrlUtils;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * PHP vs Python: every expected value in fixtures/parity.json was produced by
 * the original Python code (ml/make_fixtures.py): scikit-learn predict_proba,
 * ml/url_utils.normalize_url, ml/attacks.mutate_url and random.Random.
 */
final class ParityTest extends TestCase
{
    private static function fixtures(): array
    {
        static $data = null;

        return $data ??= json_decode((string) file_get_contents(__DIR__ . '/fixtures/parity.json'), true);
    }

    public static function predictionCases(): iterable
    {
        foreach (self::fixtures()['predictions'] as $i => $row) {
            yield "url $i" => [$row];
        }
    }

    public static function attackCases(): iterable
    {
        foreach (self::fixtures()['attacks'] as $row) {
            yield "{$row['family']} d{$row['depth']} s{$row['seed']} {$row['URL']}" => [$row];
        }
    }

    #[DataProvider('predictionCases')]
    public function testNormalisationAndProbabilitiesMatchScikitLearn(array $row): void
    {
        $this->assertSame($row['normalized'], UrlUtils::normalizeUrl($row['URL']), 'normalize_url');
        if ($row['host_view'] !== null) {
            $this->assertSame($row['host_view'], UrlUtils::hostOnly($row['normalized']), 'host_only');
        }
        foreach (['original', 'host_only'] as $key) {
            $actual = Support::api()->model($key)->phishingProbability($row['URL']);
            $this->assertEqualsWithDelta($row[$key], $actual, 1e-9, $key);
        }
    }

    #[DataProvider('attackCases')]
    public function testAttackMutationsMatchPython(array $row): void
    {
        $this->assertSame(
            $row['mutated'],
            Attacks::mutateUrl($row['URL'], $row['family'], $row['depth'], new PyRandom($row['seed'])),
        );
    }

    public function testRandomStreamMatchesCPython(): void
    {
        $expected = self::fixtures()['random'];
        $rng = new PyRandom($expected['seed']);
        $this->assertSame($expected['randrange_1000'], array_map(fn () => $rng->randrange(1000), range(1, 5)));
        $this->assertSame($expected['sample_8_3'], $rng->sample(range(0, 7), 3));
        $this->assertSame($expected['sample_100_30'], $rng->sample(range(0, 99), 30));
        $this->assertSame($expected['choice'], $rng->choice(['swap', 'drop', 'dup']));
    }
}
