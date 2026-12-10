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
        <div class="lhero-pic">
            <div class="demo-tabs" role="group" aria-label="Try a format">
                <button type="button" class="on" data-demo="car">Carousel</button>
                <button type="button" data-demo="story">Story</button>
                <button type="button" data-demo="ad">Ad</button>
                <button type="button" data-demo="grid">Grid</button>
                <button type="button" data-demo="dark" aria-pressed="false">Dark</button>
            </div>
            <div id="demo"></div>
            <p class="demo-note">A real Asresoft carousel. Swipe it.</p>
        </div>
    </section>

    <section class="lsec">
        <h2>Every format Instagram has</h2>
        <div class="lcards">
            <article><span class="li"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="7.5" y="3.5" width="13" height="13" rx="2"/><path d="M16.5 20.5h-11a2 2 0 0 1-2-2v-11"/></svg></span><h3>Carousels</h3><p>Up to 20 slides with swipe, arrows, dots and the 1/10 counter. You get a warning when a slide will be cropped.</p></article>
            <article><span class="li"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="3.5" width="17" height="17" rx="3"/><circle cx="9" cy="9" r="1.8"/><path d="m20.5 15-5-5-9 10.5"/></svg></span><h3>Single posts</h3><p>4:5, 1:1, 3:4 and 1.91:1, with the export size in pixels for each.</p></article>
            <article><span class="li"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="3.5" width="17" height="17" rx="5"/><path d="M3.5 8.5h17M8.5 3.5l3 5M14 3.5l3 5M10.5 12v5l4-2.5z"/></svg></span><h3>Reels</h3><p>Your video full screen with the like, comment and share buttons, the caption and the audio line on top.</p></article>
            <article><span class="li"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5" stroke-dasharray="4 2.2"/><path d="M12 8v8M8 12h8"/></svg></span><h3>Stories</h3><p>Several frames with the progress bars, tap to go forward or back, and the reply bar.</p></article>
            <article><span class="li"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 10v4a1 1 0 0 0 1 1h2l5 4V5L7 9H5a1 1 0 0 0-1 1z"/><path d="M16 9a4 4 0 0 1 0 6M18.5 6.5a7.5 7.5 0 0 1 0 11"/></svg></span><h3>Sponsored ads</h3><p>The "Sponsored" label and the ad button, like Shop now or Learn more, in the feed, reels and stories.</p></article>
            <article><span class="li"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3.5 3.5h17v17h-17zM9.2 3.5v17M14.8 3.5v17M3.5 9.2h17M3.5 14.8h17"/></svg></span><h3>Profile grid</h3><p>See how your posts sit together on the profile, cropped to Instagram's 3:4 tiles.</p></article>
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
<div class="mcta" id="mcta" hidden>
    <a class="btn pri big" href="<?php echo e($start); ?>"><?php echo $acct && $acct['email_verified_at'] ? 'Open my previews' : 'Create a free account'; ?></a>
</div>
<footer class="lfoot">
    <span>Preview is made by <a href="<?php echo e($co); ?>/">Asresoft</a>, Mumbai.</span>
    <span><a href="<?php echo e(sp_config()['more_tools_url']); ?>">More free tools</a> · <a href="mailto:<?php echo e(sp_config()['contact_email']); ?>"><?php echo e(sp_config()['contact_email']); ?></a></span>
</footer>
<script src="<?php echo e(pv_asset('preview-phone.js')); ?>"></script>
<script>
(function () {
  var A = <?php echo json_encode(pv_url('assets/demo/'), JSON_UNESCAPED_SLASHES); ?>;
  var img = function (f, h) { return {url: A + f + '.webp', kind: 'image', w: 720, h: h || 900}; };
  var brand = {name: 'Asresoft', handle: 'asresoft', avatar: A + 'avatar.webp'};
  var P = {
    car: {name: '5 reasons', type: 'carousel', ratio: '4:5', location: 'Mumbai, India', likes: '1,284', comments: '86',
      caption: '5 reasons your ads get scrolled past, and the fix for each one. Save this for your next campaign. #marketing #instagramtips @asresoft',
      media: [img('slide-1'), img('slide-2'), img('slide-3'), img('slide-4')]},
    story: {name: 'Story', type: 'story', ratio: '9:16', media: [img('story', 1280)]},
    ad: {name: 'Website offer', type: 'single', ratio: '4:5', sponsored: true, cta: 'Learn more', likes: '942', comments: '51',
      caption: 'Your own online store, ready to sell. Website at ₹5,999 with hosting free for the first year. #ecommerce #smallbusiness',
      media: [img('ad')]}
  };
  var grid = [P.car, P.ad].concat([1, 2, 3, 4].map(function (n) { return {name: 'Post ' + n, type: 'single', media: [img('grid-' + n)]}; }));
  var el = document.getElementById('demo');
  var ph = PVPhone.mount(el, {grid: true});
  var note = document.querySelector('.demo-note');
  var notes = {car: 'A real Asresoft carousel. Swipe it.', story: 'Stories with the progress bars and the reply bar.', ad: 'Sponsored label and the ad button.', grid: 'How the posts sit together on the profile.'};
  var show = function (k) {
    ph.set(P[k === 'grid' ? 'car' : k], brand, grid);
    if (k === 'grid') el.querySelector('[data-tab=grid]').click();
    if (dark !== (el.querySelector('.pvp-phone').classList.contains('dk'))) el.querySelector('[data-dark]').click();
    note.textContent = notes[k];
  };
  var dark = false, cur = 'car';
  document.querySelector('.demo-tabs').addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b) return;
    if (b.dataset.demo === 'dark') { dark = !dark; b.setAttribute('aria-pressed', dark); b.classList.toggle('on', dark); }
    else { cur = b.dataset.demo; this.querySelectorAll('[data-demo]:not([data-demo=dark])').forEach(function (x) { x.classList.toggle('on', x === b); }); }
    show(cur);
  });
  show('car');

  // Phones: a "Create account" bar once the hero buttons scroll away.
  var bar = document.getElementById('mcta'), hero = document.querySelector('.lhero .row');
  if (bar && hero && 'IntersectionObserver' in window) {
    bar.hidden = false;
    new IntersectionObserver(function (en) { bar.classList.toggle('on', !en[0].isIntersecting && en[0].boundingClientRect.top < 0); }).observe(hero);
  }
})();
</script>
<?php pv_foot();
