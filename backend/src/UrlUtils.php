<?php
declare(strict_types=1);

namespace App;

/**
 * URL helpers ported from ml/url_utils.py and Python's urllib.parse.
 *
 * The model was trained on URLs cleaned by Python, so these functions follow
 * Python 3.11 semantics (urlsplit/urlunsplit, str.strip, the "idna" codec)
 * rather than PHP's parse_url, which splits URLs differently.
 */
final class UrlUtils
{
    /** Characters Python's str.isspace() treats as whitespace. */
    public const PY_SPACE = '\x{09}-\x{0D}\x{1C}-\x{20}\x{85}\x{A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}';

    private const SCHEME_CHARS = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789+-.';
    private const USES_NETLOC = ['', 'ftp', 'http', 'gopher', 'nntp', 'telnet', 'imap', 'wais', 'file',
        'mms', 'https', 'shttp', 'snews', 'prospero', 'rtsp', 'rtsps', 'rtspu', 'rsync', 'svn', 'svn+ssh',
        'sftp', 'nfs', 'git', 'git+ssh', 'ws', 'wss', 'itms-services'];

    /**
     * Python urllib.parse.urlsplit (3.11). Returns
     * [scheme, netloc, path, query, fragment]; throws \ValueError like Python.
     *
     * @return array{0:string,1:string,2:string,3:string,4:string}
     */
    public static function urlsplit(string $url): array
    {
        // Strip leading/trailing C0 control characters and spaces, drop tab/CR/LF.
        $url = ltrim($url, "\x00..\x20");
        $url = str_replace(["\t", "\r", "\n"], '', $url);
        $scheme = $netloc = $query = $fragment = '';
        $i = strpos($url, ':');
        if ($i !== false && $i > 0 && ctype_alpha($url[0])) {
            $candidate = substr($url, 0, $i);
            if (strspn($candidate, self::SCHEME_CHARS) === strlen($candidate)) {
                $scheme = strtolower($candidate);
                $url = substr($url, $i + 1);
            }
        }
        if (substr($url, 0, 2) === '//') {
            $rest = substr($url, 2);
            $end = strcspn($rest, '/?#');
            $netloc = substr($rest, 0, $end);
            $url = substr($rest, $end);
            $open = str_contains($netloc, '[');
            $close = str_contains($netloc, ']');
            if ($open !== $close) {
                throw new \ValueError('Invalid IPv6 URL');
            }
        }
        if (str_contains($url, '#')) {
            [$url, $fragment] = explode('#', $url, 2);
        }
        if (str_contains($url, '?')) {
            [$url, $query] = explode('?', $url, 2);
        }
        self::checkNetloc($netloc);

        return [$scheme, $netloc, $url, $query, $fragment];
    }

    /** Python's _checknetloc: NFKC must not introduce URL delimiters. */
    private static function checkNetloc(string $netloc): void
    {
        if ($netloc === '' || mb_check_encoding($netloc, 'ASCII')) {
            return;
        }
        $n = str_replace(['@', ':', '#', '?'], '', $netloc);
        $n2 = \Normalizer::normalize($n, \Normalizer::FORM_KC);
        if ($n2 === false || $n2 === $n) {
            return;
        }
        foreach (['/', '?', '#', '@', ':'] as $c) {
            if (str_contains($n2, $c)) {
                throw new \ValueError("netloc '$netloc' contains invalid characters under NFKC normalization");
            }
        }
    }

    /** Python urllib.parse.urlunsplit (3.11). */
    public static function urlunsplit(string $scheme, string $netloc, string $path, string $query, string $fragment): string
    {
        $url = $path;
        if ($netloc !== '' || ($scheme !== '' && in_array($scheme, self::USES_NETLOC, true) && substr($url, 0, 2) !== '//')) {
            if ($url !== '' && $url[0] !== '/') {
                $url = '/' . $url;
            }
            $url = '//' . $netloc . $url;
        }
        if ($scheme !== '') {
            $url = $scheme . ':' . $url;
        }
        if ($query !== '') {
            $url .= '?' . $query;
        }
        if ($fragment !== '') {
            $url .= '#' . $fragment;
        }

        return $url;
    }

    /** SplitResult.hostname: lower-cased host, or null when there is none. */
    public static function hostname(string $netloc): ?string
    {
        $hostinfo = ($p = strrpos($netloc, '@')) === false ? $netloc : substr($netloc, $p + 1);
        if (str_contains($hostinfo, '[')) {
            $after = substr($hostinfo, strpos($hostinfo, '[') + 1);
            $host = explode(']', $after, 2)[0];
        } else {
            $host = explode(':', $hostinfo, 2)[0];
        }
        if ($host === '') {
            return null;
        }
        if (str_contains($host, '%')) {
            [$a, $zone] = explode('%', $host, 2);
            return mb_strtolower($a, 'UTF-8') . '%' . $zone;
        }

        return mb_strtolower($host, 'UTF-8');
    }

    /** SplitResult.port: int, null, or \ValueError for a bad port (as in Python). */
    public static function port(string $netloc): ?int
    {
        $hostinfo = ($p = strrpos($netloc, '@')) === false ? $netloc : substr($netloc, $p + 1);
        if (str_contains($hostinfo, '[')) {
            $after = explode(']', substr($hostinfo, strpos($hostinfo, '[') + 1), 2)[1] ?? '';
            $port = str_contains($after, ':') ? explode(':', $after, 2)[1] : '';
        } else {
            $port = str_contains($hostinfo, ':') ? explode(':', $hostinfo, 2)[1] : '';
        }
        if ($port === '') {
            return null;
        }
        if (!ctype_digit($port)) {
            throw new \ValueError("Port could not be cast to integer value as '$port'");
        }
        $value = (int) $port;
        if ($value > 65535) {
            throw new \ValueError('Port out of range 0-65535');
        }

        return $value;
    }

    /** Python's str.encode("idna") (IDNA 2003, label by label). */
    public static function idnaEncode(string $host): string
    {
        $labels = preg_split('/[\x{002E}\x{3002}\x{FF0E}\x{FF61}]/u', $host);
        if (mb_check_encoding($host, 'ASCII')) {
            $labels = explode('.', $host);
            foreach (array_slice($labels, 0, -1) as $label) {
                if ($label === '' || strlen($label) >= 64) {
                    throw new \ValueError('label empty or too long');
                }
            }
            if (strlen((string) end($labels)) >= 64) {
                throw new \ValueError('label too long');
            }

            return $host;
        }
        $trailingDot = false;
        if (count($labels) > 1 && end($labels) === '') {
            $trailingDot = true;
            array_pop($labels);
        }
        $out = [];
        foreach ($labels as $label) {
            if ($label === '') {
                throw new \ValueError('label empty or too long');
            }
            if (mb_check_encoding($label, 'ASCII')) {
                $ascii = $label;
            } else {
                $ascii = idn_to_ascii($label, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
                if ($ascii === false) {
                    throw new \ValueError('IDNA encoding failed');
                }
            }
            if ($ascii === '' || strlen($ascii) >= 64) {
                throw new \ValueError('label empty or too long');
            }
            $out[] = $ascii;
        }

        return implode('.', $out) . ($trailingDot ? '.' : '');
    }

    /** ml/url_utils.py normalize_url: same URL cleaning as the training notebook. */
    public static function normalizeUrl(string $url): string
    {
        $url = preg_replace('/^[' . self::PY_SPACE . ']+|[' . self::PY_SPACE . ']+$/u', '', $url) ?? $url;
        $url = \Normalizer::normalize($url, \Normalizer::FORM_KC) ?: $url;
        $url = preg_replace('/[\x{00}-\x{1F}\x{7F}-\x{9F}]/u', '', $url) ?? $url;
        if (!str_contains($url, '://')) {
            $url = 'http://' . $url;
        }
        try {
            [$scheme, $netloc, $path, $query, $fragment] = self::urlsplit($url);
            $host = self::idnaEncode(self::hostname($netloc) ?? '');
            $port = self::port($netloc);
            if ($port) {
                $host .= ':' . $port;
            }

            return self::urlunsplit(strtolower($scheme), $host, $path, $query, $fragment);
        } catch (\Throwable) {
            return $url;
        }
    }

    /** Template-neutral view: the host with every 'www' label removed. */
    public static function hostOnly(string $url): string
    {
        $host = self::hostname(self::urlsplit($url)[1]) ?? '';

        return implode('.', array_filter(explode('.', $host), static fn (string $l) => $l !== 'www'));
    }
}
