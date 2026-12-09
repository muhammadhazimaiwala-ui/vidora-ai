<?php
// Local development router: php -S localhost:8000 -t public router.php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = __DIR__ . '/public' . $path;
if ($path !== '/' && is_file($file)) return false;
if ($path === '/' || $path === '') { require __DIR__ . '/public/index.php'; return true; }
http_response_code(404); echo 'Not found';
