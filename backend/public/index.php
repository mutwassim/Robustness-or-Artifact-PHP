<?php
declare(strict_types=1);

/*
 * Front controller for the PHP REST API.
 *   Docker:  Apache rewrites every request here (see backend/Dockerfile).
 *   Local:   php -S 127.0.0.1:8080 -t backend/public backend/public/index.php
 */

require __DIR__ . '/../src/bootstrap.php';

use App\Api;

// CORS: the Angular app normally reaches the API through a same-origin proxy
// (/api), but a direct call from another origin (e.g. ng serve without the
// proxy) is allowed for the origins listed in CORS_ALLOWED_ORIGINS.
$allowed = array_filter(array_map('trim', explode(',', getenv('CORS_ALLOWED_ORIGINS') ?: 'http://localhost:4200,http://127.0.0.1:4200')));
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && (in_array('*', $allowed, true) || in_array($origin, $allowed, true))) {
    header('Access-Control-Allow-Origin: ' . (in_array('*', $allowed, true) ? '*' : $origin));
    header('Vary: Origin');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Max-Age: 600');
}
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'OPTIONS') {
    http_response_code(204);
    return;
}

// Strip an optional /api prefix so both /predict and /api/predict work.
$path = preg_replace('#^/api(?=/|$)#', '', $_SERVER['REQUEST_URI'] ?? '/') ?: '/';

try {
    $api = Api::fromDirectory(getenv('MODEL_DIR') ?: __DIR__ . '/../models');
    [$status, $payload] = $api->handle($method, $path, (string) file_get_contents('php://input'),
        $_SERVER['CONTENT_TYPE'] ?? '');
} catch (Throwable $e) {
    error_log("API start-up failed: $e");
    [$status, $payload] = [503, ['error' => 'Model not available']];
}

http_response_code($status);
header('Content-Type: application/json');
echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
