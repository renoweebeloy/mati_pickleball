<?php
ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);

$uri = ltrim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');

if ($uri === '' || $uri === 'index.php') {
    $target = __DIR__ . '/../index.php';
} elseif (str_starts_with($uri, 'api/')) {
    $file = basename($uri);
    $target = is_file(__DIR__ . '/../server_api/' . $file)
        ? __DIR__ . '/../server_api/' . $file
        : __DIR__ . '/../' . $file;
} else {
    $target = __DIR__ . '/../' . basename($uri);
}

if (is_file($target) && pathinfo($target, PATHINFO_EXTENSION) === 'php') {
    chdir(dirname($target));
    require $target;
    exit;
}

http_response_code(404);
echo 'Page not found.';