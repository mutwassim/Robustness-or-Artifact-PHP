<?php
declare(strict_types=1);

namespace Tests;

use App\Attacks;
use App\PyRandom;
use App\UrlUtils;
use PHPUnit\Framework\TestCase;

/** Attack operators (ported from ml/tests/test_attacks.py). */
final class AttacksTest extends TestCase
{
    private const PHISH = 'http://login-apple.com/verify';
    private const SAFE = 'https://www.southbankmosaics.com';

    public function testOperatorsAreDeterministicForASeed(): void
    {
        foreach (array_merge(Attacks::FAMILIES, Attacks::PATH_FAMILIES) as $family) {
            foreach (Attacks::DEPTHS as $depth) {
                $this->assertSame(
                    Attacks::mutateUrl(self::SAFE, $family, $depth, new PyRandom(7)),
                    Attacks::mutateUrl(self::SAFE, $family, $depth, new PyRandom(7)),
                );
            }
        }
    }

    public function testSubdomainKeepsRegisteredDomain(): void
    {
        $out = Attacks::mutateUrl(self::SAFE, 'subdomain', 2, new PyRandom(1337));
        $this->assertStringEndsWith('.www.southbankmosaics.com', $out);
        $this->assertSame(substr_count(self::SAFE, '.') + 2, substr_count($out, '.'));
    }

    public function testTemplateMimicProducesBenignTemplate(): void
    {
        $this->assertSame('https://www.login-apple.com', Attacks::templateMimic(self::PHISH));
        $this->assertSame(self::SAFE, Attacks::templateMimic(self::SAFE));
        $this->assertMatchesRegularExpression(Attacks::TEMPLATE_REGEX, Attacks::templateMimic(self::PHISH));
    }

    public function testHostOnlyRemovesEveryWwwLabel(): void
    {
        $this->assertSame('a.example.com', UrlUtils::hostOnly('https://www.a.www.example.com/x?y=1'));
    }

    public function testIdentityLabelsCoverAllFamilies(): void
    {
        foreach (Attacks::allFamilies() as $family) {
            $this->assertContains(Attacks::IDENTITY[$family], ['preserving', 'altering']);
        }
    }

    public function testBadDepthOrFamilyThrows(): void
    {
        $this->expectException(\ValueError::class);
        Attacks::mutateUrl(self::SAFE, 'typo', 9, new PyRandom(1));
    }
}
