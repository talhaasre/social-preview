<?php
// api.php: JSON endpoints for the Preview by Asresoft editor (app.php).
// Every call needs a signed-in, confirmed account. Changes need the CSRF
// token in the X-CSRF-Token header.
require __DIR__ . '/app/bootstrap.php';

$acct = pv_require($pdo, true);
$aid = (int) $acct['id'];
$a = (string) ($_GET['a'] ?? '');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if ($a === 'state') {
        $stmt = $pdo->prepare("SELECT * FROM pv_posts WHERE account_id = ? ORDER BY created_at DESC, id DESC");
        $stmt->execute([$aid]);
        $lim = pv_limits();
        pv_json([
            'brands' => array_map('pv_brand_public', pv_brands($pdo, $aid)),
            'posts' => array_map('pv_post_public', $stmt->fetchAll()),
            'limits' => ['brands' => pv_max_brands($acct), 'posts' => $lim['posts'], 'frames' => $lim['frames'],
                'storage' => $lim['storage_mb'] * 1048576, 'image_mb' => $lim['image_mb'], 'video_mb' => $lim['video_mb']],
            'used' => pv_storage_used($pdo, $aid),
        ]);
    }
    pv_json(['error' => 'Unknown request.'], 404);
}

$sent = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if ($sent === '' || !hash_equals(csrf_token(), $sent)) {
    pv_json(['error' => 'Your session expired. Please reload the page.'], 403);
}
$in = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($in)) {
    $in = $_POST;
}

$brandOf = function ($id) use ($pdo, $aid) {
    $stmt = $pdo->prepare("SELECT * FROM pv_brands WHERE id = ? AND account_id = ?");
    $stmt->execute([(int) $id, $aid]);
    return $stmt->fetch() ?: null;
};
$postOf = function ($id) use ($pdo, $aid) {
    $stmt = $pdo->prepare("SELECT * FROM pv_posts WHERE id = ? AND account_id = ?");
    $stmt->execute([(int) $id, $aid]);
    return $stmt->fetch() ?: null;
};
$token = fn() => substr(bin2hex(random_bytes(16)), 0, 24);
$newPost = function ($brandId, $name, array $data) use ($pdo, $aid, $token, $postOf) {
    $count = $pdo->prepare("SELECT COUNT(*) FROM pv_posts WHERE brand_id = ?");
    $count->execute([$brandId]);
    if ((int) $count->fetchColumn() >= pv_limits()['posts']) {
        pv_json(['error' => 'You have reached ' . pv_limits()['posts'] . ' posts for this brand. Delete an old post to add a new one.'], 400);
    }
    $pdo->prepare("INSERT INTO pv_posts (account_id, brand_id, token, name, data) VALUES (?, ?, ?, ?, ?)")
        ->execute([$aid, $brandId, $token(), mb_substr($name, 0, 120), json_encode($data, JSON_UNESCAPED_UNICODE)]);
    return pv_post_public($postOf((int) $pdo->lastInsertId()));
};

switch ($a) {
    case 'brand_create':
        if (count(pv_brands($pdo, $aid)) >= pv_max_brands($acct)) {
            pv_json(['error' => 'Your plan includes ' . pv_max_brands($acct) . ' brand. Contact us to add more brands.'], 400);
        }
        $name = trim(mb_substr(str_replace(chr(0), '', (string) ($in['name'] ?? '')), 0, 120));
        $handle = pv_clean_handle($in['handle'] ?? '');
        if ($name === '' || $handle === '') {
            pv_json(['error' => 'Enter the brand name and a valid Instagram handle (letters, numbers, dots and underscores).'], 400);
        }
        if (empty($in['confirm'])) {
            pv_json(['error' => 'Please confirm that the name and handle are correct.'], 400);
        }
        try {
            $pdo->prepare("INSERT INTO pv_brands (account_id, name, handle) VALUES (?, ?, ?)")->execute([$aid, $name, $handle]);
        } catch (PDOException $e) {
            pv_json(['error' => 'You already have a brand with that handle.'], 400);
        }
        pv_json(['brand' => pv_brand_public($brandOf((int) $pdo->lastInsertId()))]);

    case 'brand_update':
        // Only the picture and the verified tick can change: name and handle are fixed.
        $b = $brandOf($in['id'] ?? 0);
        if (!$b) {
            pv_json(['error' => 'Brand not found.'], 404);
        }
        $avatar = $b['avatar'];
        if (array_key_exists('avatar', $in)) {
            $f = (string) $in['avatar'];
            if ($f === '') {
                $avatar = '';
            } elseif (pv_file_valid($f)) {
                $chk = $pdo->prepare("SELECT kind FROM pv_media WHERE account_id = ? AND file = ?");
                $chk->execute([$aid, $f]);
                if ($chk->fetchColumn() === 'image') {
                    $avatar = $f;
                }
            }
        }
        $verified = array_key_exists('verified', $in) ? (!empty($in['verified']) ? 1 : 0) : (int) $b['verified'];
        $pdo->prepare("UPDATE pv_brands SET avatar = ?, verified = ? WHERE id = ?")->execute([$avatar, $verified, $b['id']]);
        pv_json(['brand' => pv_brand_public($brandOf($b['id']))]);

    case 'upload':
        if (empty($_FILES['file'])) {
            pv_json(['error' => 'No file was received. It may be larger than the server allows.'], 400);
        }
        $r = pv_store_upload($pdo, $acct, $_FILES['file'], $_POST['w'] ?? 0, $_POST['h'] ?? 0);
        if (is_string($r)) {
            pv_json(['error' => $r], 400);
        }
        pv_json(['media' => $r, 'used' => pv_storage_used($pdo, $aid)]);

    case 'post_create':
        $b = $brandOf($in['brand_id'] ?? 0);
        if (!$b) {
            pv_json(['error' => 'Add your brand first.'], 400);
        }
        $data = pv_clean_post($pdo, $aid, is_array($in['data'] ?? null) ? $in['data'] : []);
        pv_json(['post' => $newPost($b['id'], trim((string) ($in['name'] ?? '')) ?: 'Untitled post', $data)]);

    case 'post_duplicate':
        $p = $postOf($in['id'] ?? 0);
        if (!$p) {
            pv_json(['error' => 'Post not found.'], 404);
        }
        pv_json(['post' => $newPost($p['brand_id'], $p['name'] . ' copy', json_decode($p['data'], true) ?: [])]);

    case 'post_save':
        $p = $postOf($in['id'] ?? 0);
        if (!$p) {
            pv_json(['error' => 'This post was deleted.'], 404);
        }
        $data = pv_clean_post($pdo, $aid, is_array($in['data'] ?? null) ? $in['data'] : []);
        $name = trim(mb_substr(str_replace(chr(0), '', (string) ($in['name'] ?? '')), 0, 120)) ?: 'Untitled post';
        $pdo->prepare("UPDATE pv_posts SET name = ?, data = ? WHERE id = ?")->execute([$name, json_encode($data, JSON_UNESCAPED_UNICODE), $p['id']]);
        pv_json(['post' => pv_post_public($postOf($p['id']))]);

    case 'post_relink':
        $p = $postOf($in['id'] ?? 0);
        if (!$p) {
            pv_json(['error' => 'Post not found.'], 404);
        }
        $pdo->prepare("UPDATE pv_posts SET token = ?, views = 0 WHERE id = ?")->execute([$token(), $p['id']]);
        pv_json(['post' => pv_post_public($postOf($p['id']))]);

    case 'post_delete':
        $p = $postOf($in['id'] ?? 0);
        if ($p) {
            $pdo->prepare("DELETE FROM pv_posts WHERE id = ?")->execute([$p['id']]);
            pv_clean_unused_media($pdo, $aid);
        }
        pv_json(['ok' => true, 'used' => pv_storage_used($pdo, $aid)]);
}
pv_json(['error' => 'Unknown request.'], 404);
