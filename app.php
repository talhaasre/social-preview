<?php
// app.php: the Preview by Asresoft editor. Everything on the page talks to
// api.php; this file only checks the session and draws the frame.
require __DIR__ . '/app/bootstrap.php';

$acct = pv_require($pdo);
$boot = [
    'api' => pv_url('api.php'),
    'csrf' => csrf_token(),
    'name' => (string) $acct['full_name'],
    'contact' => sp_config()['contact_url'],
];
pv_head(PV_FULL, 'pv-app');
?>
<header class="appbar">
    <a class="logo" href="<?php echo e(pv_url()); ?>"><?php echo e(PV_NAME); ?> <small>by <?php echo e(sp_config()['company_name']); ?></small></a>
    <span class="st" id="st" aria-live="polite"></span>
    <span class="who-me"><?php echo e($acct['email']); ?> · <a href="<?php echo e(pv_url('logout.php')); ?>">Sign out</a></span>
</header>
<main class="app" id="app">
    <section class="ed" id="ed"><div class="box"><p class="muted">Loading your posts…</p></div></section>
    <section class="stage"><div id="phone"></div></section>
</main>
<script type="application/json" id="pv-boot"><?php echo json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES); ?></script>
<script src="<?php echo e(pv_asset('preview-phone.js')); ?>"></script>
<script src="<?php echo e(pv_asset('preview-app.js')); ?>"></script>
<?php pv_foot();
