<?php
// index.php: the public page of Preview by Asresoft (preview.asresoft.com).
require __DIR__ . '/app/bootstrap.php';

$acct = pv_account($pdo);
$co = rtrim(sp_config()['company_url'], '/');
$canonicalUrl = pv_url();
$pageTitle = 'Preview by Asresoft: Free Instagram Post Preview & Mockup Tool';
$pageDesc = 'See your Instagram post, carousel, reel or story exactly as it will look in the feed, inside a phone, before you publish. Free. Send your client one link to approve it.';

$faqs = [
    ['q' => 'Is Preview by Asresoft free?', 'a' => 'Yes. The free plan includes one brand, up to ' . pv_limits()['posts'] . ' posts and ' . pv_limits()['storage_mb'] . ' MB of uploads. Agencies that need previews for several brands can ask us about the team plan.'],
    ['q' => 'Which Instagram formats can I preview?', 'a' => 'Single image posts in 4:5, 1:1, 3:4 and 1.91:1, carousels of up to 20 slides, reels, stories with several frames, sponsored ads with a button, and the 3:4 profile grid.'],
    ['q' => 'Does my client need an account to see the preview?', 'a' => 'No. Every post gets its own private link. Your client opens it on their phone or computer and swipes through the post. They cannot change anything.'],
    ['q' => 'Why can\'t I change the brand name later?', 'a' => 'The free plan is for one brand. Locking its name and Instagram handle keeps it fair for everyone. You can still change the profile picture and every post.'],
    ['q' => 'Does Preview by Asresoft post to Instagram?', 'a' => 'No. It never connects to your Instagram account. It only shows how a post will look, so you and your client can check it before you publish.'],
    ['q' => 'Can I see which parts of a reel get covered?', 'a' => 'Yes. Turn on Safe zones on a reel or story to see roughly where Instagram puts its buttons, caption and profile name over your video.'],
];
$faqData = faq_schema($faqs);
unset($faqData['@context']);
$pageSchema = ['@context' => 'https://schema.org', '@graph' => [
    [
        '@type' => 'WebApplication',
        'name' => 'Preview by Asresoft',
        'url' => pv_url(),
        'description' => $pageDesc,
        'applicationCategory' => 'DesignApplication',
        'operatingSystem' => 'All',
        'isAccessibleForFree' => true,
        'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'USD'],
        'creator' => ['@type' => 'Organization', 'name' => 'Asresoft', 'url' => $co . '/'],
    ],
    $faqData,
]];
$start = $acct && $acct['email_verified_at'] ? pv_url('app.php') : pv_url('signup.php');
$extra = '<meta name="description" content="' . e($pageDesc) . '">' . "\n"
    . '<link rel="canonical" href="' . e($canonicalUrl) . '">' . "\n"
    . '<meta property="og:type" content="website"><meta property="og:site_name" content="Preview by Asresoft">' . "\n"
    . '<meta property="og:title" content="' . e($pageTitle) . '"><meta property="og:description" content="' . e($pageDesc) . '">' . "\n"
    . '<meta property="og:url" content="' . e($canonicalUrl) . '"><meta property="og:image" content="' . e($co) . '/assets/brand/og-image.png">' . "\n"
    . '<meta name="twitter:card" content="summary_large_image">' . "\n"
    . json_ld($pageSchema);
pv_head($pageTitle, 'pv-land', $extra);
?>
<header class="lbar">
    <a class="logo" href="<?php echo e(pv_url()); ?>">Preview <small>by Asresoft</small></a>
    <nav>
        <?php if ($acct && $acct['email_verified_at']): ?>
            <a class="btn pri" href="<?php echo e($start); ?>">Open my previews</a>
        <?php else: ?>
            <a class="btn link" href="<?php echo e(pv_url('login.php')); ?>">Sign in</a>
            <a class="btn pri" href="<?php echo e($start); ?>">Start free</a>
        <?php endif; ?>
    </nav>
</header>

<main>
    <section class="lhero">
        <div class="lhero-txt">
            <h1>See your Instagram post before you post it</h1>
            <p class="lead">Upload your designs and see them exactly as Instagram shows them, inside a phone: carousels, reels, stories, ads and the profile grid. Then send your client one link to approve.</p>
            <div class="row">
                <a class="btn pri big" href="<?php echo e($start); ?>"><?php echo $acct && $acct['email_verified_at'] ? 'Open my previews' : 'Create a free account'; ?></a>
                <?php if (!$acct): ?><a class="btn big" href="<?php echo e(pv_url('login.php')); ?>">Sign in</a><?php endif; ?>
            </div>
            <p class="fine">Free for one brand. No credit card. We never connect to your Instagram account.</p>
        </div>
        <div class="lhero-pic"><div id="demo"></div></div>
    </section>

    <section class="lsec">
        <h2>Every format Instagram has</h2>
        <div class="lcards">
            <article><h3>Carousels</h3><p>Up to 20 slides with swipe, arrows, dots and the 1/10 counter. You get a warning when a slide will be cropped.</p></article>
            <article><h3>Single posts</h3><p>4:5, 1:1, 3:4 and 1.91:1, with the export size in pixels for each.</p></article>
            <article><h3>Reels</h3><p>Your video full screen with the like, comment and share buttons, the caption and the audio line on top.</p></article>
            <article><h3>Stories</h3><p>Several frames with the progress bars, tap to go forward or back, and the reply bar.</p></article>
            <article><h3>Sponsored ads</h3><p>The "Sponsored" label and the ad button, like Shop now or Learn more, in the feed, reels and stories.</p></article>
            <article><h3>Profile grid</h3><p>See how your posts sit together on the profile, cropped to Instagram's 3:4 tiles.</p></article>
        </div>
    </section>

    <section class="lsec">
        <h2>How it works</h2>
        <ol class="lsteps">
            <li><strong>Add your brand.</strong> Its name, Instagram handle and profile picture.</li>
            <li><strong>Upload your designs.</strong> Images or videos, then write the caption, hashtags and likes.</li>
            <li><strong>Send the link.</strong> Your client opens it on their phone, swipes through and tells you it's approved.</li>
        </ol>
        <a class="btn pri big" href="<?php echo e($start); ?>">Start free</a>
    </section>

    <section class="lsec">
        <h2>Questions</h2>
        <div class="lfaq">
            <?php foreach ($faqs as $faq): ?>
                <details><summary><?php echo e($faq['q']); ?></summary><p><?php echo e($faq['a']); ?></p></details>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="lsec lcta">
        <h2>Want us to make the posts too?</h2>
        <p>Asresoft designs social media posts, reels and ads, and runs Meta and Google campaigns for businesses in India, Kuwait and worldwide.</p>
        <a class="btn pri big" href="<?php echo e(sp_config()['contact_url']); ?>">Talk to Asresoft</a>
    </section>
</main>
<footer class="lfoot">
    <span>Preview is made by <a href="<?php echo e($co); ?>/">Asresoft</a>, Mumbai.</span>
    <span><a href="<?php echo e(sp_config()['more_tools_url']); ?>">More free tools</a> · <a href="mailto:<?php echo e(sp_config()['contact_email']); ?>"><?php echo e(sp_config()['contact_email']); ?></a></span>
</footer>
<script src="<?php echo e(pv_asset('preview-phone.js')); ?>"></script>
<script>
(function () {
  PVPhone.mount(document.getElementById('demo'), {emptyHTML: '<div class="empty">Your designs show here</div>'})
    .set({type: 'carousel', ratio: '4:5', caption: 'Your caption, #hashtags and @mentions show here, just like on Instagram.', media: []},
         {name: 'Your brand', handle: 'your.brand'}, []);
})();
</script>
<?php pv_foot();
