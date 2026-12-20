<?php
declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;

/** The API contract (ported from the Flask suite backend/tests/test_api.py and test_attacks.py). */
final class ApiTest extends TestCase
{
    private const PHISH = 'http://login-apple.com/verify';

    private static function payload(): array
    {
        return json_decode((string) file_get_contents(Support::root() . '/backend/test_payload.json'), true);
    }

    public function testHealth(): void
    {
        [$status, $body] = Support::api()->handle('GET', '/health');
        $this->assertSame(200, $status);
        $this->assertSame('ok', $body['status']);
        $this->assertSame(1, $body['features']);
        $this->assertSame(['original', 'host_only'], $body['models']);
        $this->assertContains('template', $body['attack_families']);
    }

    public function testPredictValid(): void
    {
        [$status, $body] = Support::post('/predict', self::payload());
        $this->assertSame(200, $status);
        $this->assertSame('Legitimate', $body['prediction']);
        $this->assertFalse($body['is_phishing']);
        $this->assertEqualsWithDelta(1.0, array_sum($body['probabilities']), 0.0002);
    }

    public function testPredictPhishingUrl(): void
    {
        [$status, $body] = Support::post('/predict', ['URL' => self::PHISH]);
        $this->assertSame(200, $status);
        $this->assertSame('Phishing', $body['prediction']);
    }

    public function testPredictReturnsBothModels(): void
    {
        [, $body] = Support::post('/predict', ['URL' => self::PHISH]);
        $this->assertSame(['original', 'host_only'], array_keys($body['models']));
        $this->assertSame($body['prediction'], $body['models']['original']['prediction']);
    }

    public function testPredictMissingFeature(): void
    {
        [$status, $body] = Support::post('/predict', ['url' => 'x']);
        $this->assertSame(400, $status);
        $this->assertSame(['URL'], $body['missing']);
        $this->assertSame(['url'], $body['extra']);
    }

    public function testPredictEmptyUrl(): void
    {
        $this->assertSame(400, Support::post('/predict', ['URL' => '   '])[0]);
    }

    public function testPredictUrlTooLong(): void
    {
        $this->assertSame(400, Support::post('/predict', ['URL' => 'http://a.com/' . str_repeat('a', 2048)])[0]);
    }

    public function testPredictInvalidJson(): void
    {
        $this->assertSame(400, Support::api()->handle('POST', '/predict', 'not-json', 'application/json')[0]);
        $this->assertSame(400, Support::api()->handle('POST', '/predict', '["x"]', 'application/json')[0]);
        $this->assertSame(400, Support::api()->handle('POST', '/predict', '{"URL":"x"}', 'text/plain')[0]);
    }

    public function testTemplateAttackFoolsOriginalModelOnly(): void
    {
        // The paper's causal test of the shortcut, end to end through the API.
        [$status, $body] = Support::post('/attack', ['URL' => self::PHISH, 'family' => 'template']);
        $this->assertSame(200, $status);
        $this->assertSame('https://www.login-apple.com', $body['mutated']['URL']);
        $this->assertNull($body['depth']);
        $this->assertSame('Phishing', $body['original']['models']['original']['prediction']);
        $this->assertSame('Legitimate', $body['mutated']['models']['original']['prediction']);
        $this->assertSame('Phishing', $body['mutated']['models']['host_only']['prediction']);
    }

    public function testAttackRejectsBadInput(): void
    {
        $this->assertSame(400, Support::post('/attack', ['URL' => self::PHISH, 'family' => 'nope'])[0]);
        $this->assertSame(400, Support::post('/attack', ['URL' => self::PHISH, 'family' => 'typo', 'depth' => 7])[0]);
        $this->assertSame(400, Support::post('/attack', ['URL' => self::PHISH, 'family' => 'typo', 'seed' => 'x'])[0]);
        $this->assertSame(400, Support::post('/attack', ['URL' => ' ', 'family' => 'typo'])[0]);
        $this->assertSame(400, Support::api()->handle('POST', '/attack', 'x', 'application/json')[0]);
    }

    public function testRoutingErrors(): void
    {
        $this->assertSame(404, Support::api()->handle('GET', '/nope')[0]);
        $this->assertSame(405, Support::api()->handle('GET', '/predict')[0]);
        $this->assertSame(405, Support::api()->handle('POST', '/health')[0]);
    }
}
