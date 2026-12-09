<?php
// p.php: the read-only client link of an AsrePreview post, /p/<token>.
// No login: the long random token in the address is the permission. The
// page is never indexed.
require __DIR__ . '/app/bootstrap.php';

$t = (string) ($_GET['t'] ?? '');
$row = null;
if (preg_match('/^[a-f0-9]{24}$/', $t)) {
    $stmt = $pdo->prepare("SELECT p.*, b.name AS b_name, b.handle AS b_handle, b.avatar AS b_avatar, b.verified AS b_verified
        FROM pv_posts p JOIN pv_brands b ON b.id = p.brand_id JOIN pv_accounts a ON a.id = p.account_id
        WHERE p.token = ? AND a.status = 'active'");
    $stmt->execute([$t]);
    $row = $stmt->fetch() ?: null;
}

header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-cache, private');

if (!$row) {
    http_response_code(404);
    pv_head('Preview not found · ' . PV_NAME, 'pv-share');
    echo '<main class="share-wrap"><div class="gone"><h1>This preview isn\'t available</h1><p class="muted">The link may have been replaced with a new one, or the post was deleted. Ask the person who sent it for the latest link.</p>'
        . '<p><a class="btn" href="' . e(pv_url()) . '">What is ' . e(PV_NAME) . '?</a></p></div></main>';
    pv_foot();
    exit;
}

// Count opens, but not every reload by the same visitor in this session.
$seen = $_SESSION['pv_seen'] ?? [];
if (!isset($seen[$row['id']]) && empty($_SESSION['pv_account_id'])) {
    $pdo->prepare("UPDATE pv_posts SET views = views + 1, last_viewed_at = NOW() WHERE id = ?")->execute([$row['id']]);
    $seen[$row['id']] = 1;
    $_SESSION['pv_seen'] = array_slice($seen, -50, null, true);
}

$post = pv_post_public($row);
$brand = pv_brand_public(['id' => $row['brand_id'], 'name' => $row['b_name'], 'handle' => $row['b_handle'], 'avatar' => $row['b_avatar'], 'verified' => $row['b_verified']]);
$d = $post['data'];
$view = ['name' => $post['name'], 'type' => $d['type'] ?? 'carousel', 'ratio' => $d['ratio'] ?? '4:5', 'caption' => $d['caption'] ?? '',
    'location' => $d['location'] ?? '', 'likes' => $d['likes'] ?? '', 'comments' => $d['comments'] ?? '', 'audio' => $d['audio'] ?? '',
    'sponsored' => !empty($d['sponsored']), 'cta' => $d['cta'] ?? '', 'media' => $d['media']];
$types = ['single' => 'Feed post', 'carousel' => 'Carousel', 'reel' => 'Reel', 'story' => 'Story'];

pv_head($brand['name'] . ' · ' . $post['name'] . ' · preview', 'pv-share');
?>
<main class="share-wrap">
    <div class="share-title">
        <h1><?php echo e($brand['name']); ?></h1>
        <p class="muted"><?php echo e($post['name']); ?> · <?php echo e($types[$view['type']] ?? 'Post'); ?> · preview, not posted yet</p>
    </div>
    <div id="phone"></div>
    <p class="made">Made with <a href="<?php echo e(pv_url()); ?>?utm_source=client_link"><?php echo e(PV_NAME); ?></a>, free from <?php echo e(sp_config()['company_name']); ?></p>
</main>
<script type="application/json" id="pv-post"><?php echo json_encode(['post' => $view, 'brand' => $brand], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?></script>
<script src="<?php echo e(pv_asset('preview-phone.js')); ?>"></script>
<script>
(function () {
  var data = JSON.parse(document.getElementById('pv-post').textContent);
  PVPhone.mount(document.getElementById('phone'), {}).set(data.post, data.brand, []);
})();
</script>
<?php pv_foot();
