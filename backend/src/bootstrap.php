<?php
declare(strict_types=1);

// Minimal PSR-4 style autoloader for App\ classes, so the API runs on a plain
// PHP install without Composer (Composer is only needed for PHPUnit).
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
