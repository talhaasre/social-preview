<?php
// dev-router.php
// For running on your own computer only: php -S localhost:8000 dev-router.php
// It does what .htaccess does on Hostinger. Apache never uses this file.
if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if (preg_match('#(^|/)\.|^/(app|config)(/|$)#', $path)) {
    http_response_code(403);
    exit('Forbidden');
}
if ($path === '/robots.txt') {
    require __DIR__ . '/robots.php';
    return true;
}
if ($path === '/sitemap.xml') {
    require __DIR__ . '/sitemap.php';
    return true;
}
if (preg_match('#^/p/([a-f0-9]{24})/?$#i', $path, $m)) {
    $_GET['t'] = $m[1];
    require __DIR__ . '/p.php';
    return true;
}
return false;
