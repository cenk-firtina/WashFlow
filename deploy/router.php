<?php
// Sadece YEREL test: `php -S localhost:8080 router.php`.
// .htaccess yerine gecer: /api -> api/index.php, statik dosyalar, SPA fallback.
$root = __DIR__;
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if (strpos($uri, '/api') === 0) {
    require $root . '/api/index.php';
    return true;
}

$file = $root . $uri;
if ($uri !== '/' && is_file($file)) {
    return false; // yerlesik sunucu statik dosyayi servis etsin
}

header('Content-Type: text/html; charset=utf-8');
readfile($root . '/index.html');
return true;
