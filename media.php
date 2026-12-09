<?php
// media.php: serves Preview by Asresoft uploads (images and videos).
// File names are random, so a file can only be fetched by someone who was
// given a post (or its client link). Only known image and video types are
// sent, with a fixed Content-Type, and never executed. Supports byte ranges
// so videos play and seek on iPhones.
define('SP_LIGHT', true); // config only: no session or database
require __DIR__ . '/app/bootstrap.php';

$f = (string) ($_GET['f'] ?? '');
$types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif',
    'mp4' => 'video/mp4', 'mov' => 'video/quicktime', 'webm' => 'video/webm'];
if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp|gif|mp4|mov|webm)$/', $f, $m)) {
    http_response_code(404);
    exit;
}
$path = sp_config()['uploads_dir'] . '/' . $f;
if (!is_file($path)) {
    http_response_code(404);
    exit;
}
$mime = $types[$m[1]];
// .mov files often play fine as mp4 in browsers that don't know quicktime.
$size = filesize($path);
$etag = '"' . md5($f . $size) . '"';

header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
header('Cache-Control: public, max-age=31536000, immutable');
header('ETag: ' . $etag);
header('Accept-Ranges: bytes');
header('X-Robots-Tag: noindex');
if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
    http_response_code(304);
    exit;
}
header('Content-Type: ' . $mime);

$start = 0;
$end = $size - 1;
if (isset($_SERVER['HTTP_RANGE']) && preg_match('/^bytes=(\d*)-(\d*)$/', trim($_SERVER['HTTP_RANGE']), $r)) {
    if ($r[1] === '' && $r[2] !== '') {
        $start = max(0, $size - (int) $r[2]);
    } else {
        $start = (int) $r[1];
        if ($r[2] !== '') {
            $end = min($end, (int) $r[2]);
        }
    }
    if ($start > $end || $start >= $size) {
        http_response_code(416);
        header('Content-Range: bytes */' . $size);
        exit;
    }
    http_response_code(206);
    header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
}
$length = $end - $start + 1;
header('Content-Length: ' . $length);
if ($_SERVER['REQUEST_METHOD'] === 'HEAD') {
    exit;
}
$fh = fopen($path, 'rb');
fseek($fh, $start);
while ($length > 0 && !feof($fh)) {
    $chunk = fread($fh, min(1048576, $length));
    echo $chunk;
    $length -= strlen($chunk);
    flush();
}
fclose($fh);
