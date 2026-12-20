<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

if (!is_file(__DIR__ . '/../models/original.php')) {
    fwrite(STDERR, "backend/models/original.php is missing. Export the models first:\n"
        . "  python ml/export_model.py\n");
    exit(1);
}
