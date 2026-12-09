<?php
// sitemap.php, served as /sitemap.xml. Only the public page is listed:
// accounts and client links are private.
define('SP_LIGHT', true);
require __DIR__ . '/app/bootstrap.php';
header('Content-Type: application/xml; charset=utf-8');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
    . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n"
    . '  <url><loc>' . e(sp_base() . '/') . '</loc><changefreq>monthly</changefreq><priority>1.0</priority></url>' . "\n"
    . '</urlset>' . "\n";
