<?php
declare(strict_types=1);

$uriPath = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

if ($uriPath === '/api' || str_starts_with($uriPath, '/api/')) {
    require __DIR__ . '/api.php';
    return true;
}

$fullPath = __DIR__ . $uriPath;
if ($uriPath !== '/' && is_file($fullPath)) {
    return false;
}

require __DIR__ . '/index.php';
return true;
