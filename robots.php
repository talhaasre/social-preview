<?php
// robots.php, served as /robots.txt
define('SP_LIGHT', true);
require __DIR__ . '/app/bootstrap.php';
header('Content-Type: text/plain; charset=utf-8');
echo "User-agent: *\nAllow: /\$\nDisallow: /p/\nDisallow: /app.php\nDisallow: /api.php\nDisallow: /media.php\n\nSitemap: " . sp_base() . "/sitemap.xml\n";
