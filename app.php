<?php
// app.php: the Preview by Asresoft editor. Everything on the page talks to
// api.php; this file only checks the session and draws the frame.
require __DIR__ . '/app/bootstrap.php';

$acct = pv_require($pdo);
$boot = [
    'api' => pv_url('api.php'),
    'fflate' => pv_asset('fflate.min.js'),
    'csrf' => csrf_token(),
    'name' => (string) $acct['full_name'],
    'contact' => sp_config()['contact_url'],
];
pv_head(PV_FULL, 'pv-app');
?>
<header class="appbar">
    <a class="logo" href="<?php echo e(pv_url()); ?>"><?php echo e(PV_NAME); ?> <small>by <?php echo e(sp_config()['company_name']); ?></small></a>
    <span class="st" id="st" aria-live="polite"></span>
    <span class="who-me"><span class="em"><?php echo e($acct['email']); ?> · </span><a href="<?php echo e(pv_url('logout.php')); ?>">Sign out</a></span>
</header>
<main class="app m-edit" id="app">
    <section class="ed" id="ed"><div class="box"><p class="muted">Loading your posts…</p></div></section>
    <section class="stage"><div id="phone"></div></section>
</main>
<nav class="mtabs" id="mtabs" aria-label="Switch view">
    <button type="button" class="on" data-m="edit" aria-pressed="true"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/></svg>Edit</button>
    <button type="button" data-m="prev" aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="6" y="2.5" width="12" height="19" rx="3"/><path d="M11 18.5h2"/></svg>Preview</button>
</nav>
<script type="application/json" id="pv-boot"><?php echo json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES); ?></script>
<script src="<?php echo e(pv_asset('preview-phone.js')); ?>"></script>
<script src="<?php echo e(pv_asset('preview-app.js')); ?>"></script>
<?php pv_foot();
