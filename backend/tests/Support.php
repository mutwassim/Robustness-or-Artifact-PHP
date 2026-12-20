<?php
declare(strict_types=1);

namespace Tests;

use App\Api;

/** Loads the models once for the whole test run (they are large). */
final class Support
{
    private static ?Api $api = null;

    public static function api(): Api
    {
        return self::$api ??= Api::fromDirectory(__DIR__ . '/../models');
    }

    /** @return array{0: int, 1: array<string, mixed>} */
    public static function post(string $path, mixed $json): array
    {
        return self::api()->handle('POST', $path, json_encode($json), 'application/json');
    }

    public static function root(): string
    {
        return dirname(__DIR__, 2);
    }
}
