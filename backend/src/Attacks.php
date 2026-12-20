<?php
declare(strict_types=1);

namespace App;

/**
 * URL mutation operators, ported line by line from ml/attacks.py (the code
 * that produced the paper's results). With the same seed they produce the same
 * mutated URL as the Python version (tests/ParityTest.php).
 */
final class Attacks
{
    public const SUB = ['secure', 'login', 'verify', 'update', 'auth', 'account', 'billing', 'support'];
    public const TLD = [
        1 => ['com', 'net', 'org', 'co'],
        2 => ['io', 'info', 'biz', 'site'],
        3 => ['shop', 'click', 'top', 'xyz'],
    ];
    // Cyrillic look-alikes
    public const GLYPH = ['a' => 'а', 'c' => 'с', 'e' => 'е', 'i' => 'і', 'o' => 'о', 'p' => 'р',
        'x' => 'х', 'y' => 'у', 's' => 'ѕ', 'l' => 'ӏ'];
    public const FAMILIES = ['subdomain', 'typo', 'tldswap', 'homoglyph'];
    public const EXTRA_FAMILIES = ['template'];
    public const PATH_FAMILIES = ['padding', 'path'];
    public const PAD = ['secure', 'official', 'verified', 'safe', 'trusted', 'support'];
    public const PATH = ['login', 'signin', 'account', 'verify', 'update', 'webscr'];
    public const DEPTHS = [1, 2, 3];
    public const IDENTITY = ['subdomain' => 'preserving', 'typo' => 'altering', 'tldswap' => 'altering',
        'homoglyph' => 'altering', 'template' => 'preserving', 'padding' => 'preserving', 'path' => 'preserving'];
    public const TEMPLATE_REGEX = '~^https://www\.[^/?#]+/?$~';

    /** @return string[] */
    public static function allFamilies(): array
    {
        return array_merge(self::FAMILIES, self::EXTRA_FAMILIES, self::PATH_FAMILIES);
    }

    public static function withHost(string $url, string $host): string
    {
        [$scheme, , $path, $query, $fragment] = UrlUtils::urlsplit($url);

        return UrlUtils::urlunsplit($scheme, $host, $path, $query, $fragment);
    }

    public static function subdomain(string $host, int $depth, PyRandom $rng): string
    {
        return implode('.', $rng->sample(self::SUB, $depth)) . '.' . $host;
    }

    public static function tldswap(string $host, int $depth, PyRandom $rng): string
    {
        $labels = explode('.', $host);
        $last = count($labels) - 1;
        $labels[$last] = $rng->choice(array_values(array_filter(self::TLD[$depth], static fn ($t) => $t !== $labels[$last])));

        return implode('.', $labels);
    }

    public static function typo(string $host, int $depth, PyRandom $rng): string
    {
        $labels = explode('.', $host);
        $cand = [];
        for ($k = 0; $k < count($labels) - 1; $k++) {
            if ($labels[$k] !== 'www') {
                $cand[] = $k;
            }
        }
        $cand = $cand ?: [0];
        $i = $cand[0]; // max(cand, key=len): first index with the longest label
        foreach ($cand as $k) {
            if (mb_strlen($labels[$k]) > mb_strlen($labels[$i])) {
                $i = $k;
            }
        }
        $s = mb_str_split($labels[$i]);
        for ($n = 0; $n < $depth; $n++) {
            if (count($s) < 3) {
                break;
            }
            $j = $rng->randrange(count($s) - 1);
            $op = $rng->choice(['swap', 'drop', 'dup']);
            if ($op === 'swap') {
                [$s[$j], $s[$j + 1]] = [$s[$j + 1], $s[$j]];
            } elseif ($op === 'drop') {
                array_splice($s, $j, 1);
            } else {
                array_splice($s, $j, 0, [$s[$j]]);
            }
        }
        $labels[$i] = implode('', $s);

        return implode('.', $labels);
    }

    public static function homoglyph(string $host, int $depth, PyRandom $rng): string
    {
        $labels = explode('.', $host);
        $out = [];
        foreach ($labels as $k => $lab) {
            if ($k === count($labels) - 1 || $lab === 'www') {
                $out[] = $lab;
                continue;
            }
            $chars = mb_str_split($lab);
            $idx = [];
            foreach ($chars as $j => $c) {
                if (isset(self::GLYPH[$c])) {
                    $idx[] = $j;
                }
            }
            $n = $idx ? max(1, (int) (count($idx) * 0.2 * $depth)) : 0;
            $pick = array_flip($rng->sample($idx, $n));
            $new = '';
            foreach ($chars as $j => $c) {
                $new .= isset($pick[$j]) ? self::GLYPH[$c] : $c;
            }
            try {
                $out[] = UrlUtils::idnaEncode($new);
            } catch (\Throwable) {
                $out[] = $lab;
            }
        }

        return implode('.', $out);
    }

    /** Rewrite a URL into the benign template: https://www.<host>, no path. */
    public static function templateMimic(string $url): string
    {
        $host = UrlUtils::hostname(UrlUtils::urlsplit($url)[1]) ?? '';
        if (!str_starts_with($host, 'www.')) {
            $host = 'www.' . $host;
        }

        return 'https://' . $host;
    }

    /** @param string[] $segments */
    private static function appendPath(string $url, array $segments): string
    {
        [$scheme, $netloc, $path, $query, $fragment] = UrlUtils::urlsplit($url);

        return UrlUtils::urlunsplit($scheme, $netloc, rtrim($path, '/') . '/' . implode('/', $segments), $query, $fragment);
    }

    public static function padding(string $url, int $depth, PyRandom $rng): string
    {
        return self::appendPath($url, [implode('-', $rng->sample(self::PAD, $depth))]);
    }

    public static function pathManip(string $url, int $depth, PyRandom $rng): string
    {
        return self::appendPath($url, $rng->sample(self::PATH, $depth));
    }

    /** Apply one attack family at a depth (mutate_url in ml/attacks.py). */
    public static function mutateUrl(string $url, string $family, int $depth, PyRandom $rng): string
    {
        if ($family === 'template') {
            return self::templateMimic($url);
        }
        if (!in_array($depth, self::DEPTHS, true)) {
            throw new \ValueError('Depth must be one of (1, 2, 3)');
        }
        if ($family === 'padding') {
            return self::padding($url, $depth, $rng);
        }
        if ($family === 'path') {
            return self::pathManip($url, $depth, $rng);
        }
        if (!in_array($family, self::FAMILIES, true)) {
            throw new \ValueError("Unknown attack family: $family");
        }
        $host = UrlUtils::hostname(UrlUtils::urlsplit($url)[1]) ?? '';

        return self::withHost($url, self::$family($host, $depth, $rng));
    }
}
