/* Preview by Asresoft phone renderer: draws a post the way Instagram shows it.
 * Used by the editor (preview/app.php) and the client link page (p.php).
 *
 *   const ph = PVPhone.mount(element, {grid: true, emptyHTML: '...'});
 *   ph.set(post, brand, gridPosts);
 *
 * post:  {name, type: single|carousel|reel|story, ratio, caption, location,
 *         likes, comments, audio, sponsored, cta, media: [{url, kind, w, h}]}
 * brand: {name, handle, avatar, verified}
 * Every text value is escaped before it is put in the page.
 */
(function () {
  'use strict';
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); };
  var RATIO = {'4:5': '4/5', '1:1': '1/1', '3:4': '3/4', '1.91:1': '1.91/1'};
  var IC = {
    heart: '<path d="M12 20.5s-7.5-4.6-9.2-9.1C1.6 8.2 3.7 4.5 7.3 4.5c2 0 3.6 1.2 4.7 2.8 1.1-1.6 2.7-2.8 4.7-2.8 3.6 0 5.7 3.7 4.5 6.9-1.7 4.5-9.2 9.1-9.2 9.1z"/>',
    com: '<path d="M20.5 12a8.5 8.5 0 1 1-3.1-6.6L21 4l-1 4.2A8.4 8.4 0 0 1 20.5 12z"/>',
    send: '<path d="M21.5 3.5 2.8 10.2l7.3 3.1 3.1 7.3zM10.1 13.3l5.4-5.4"/>',
    save: '<path d="M5.5 3.5h13v17l-6.5-5.2-6.5 5.2z"/>',
    dots: '<circle cx="5" cy="12" r="1.3" fill="currentColor"/><circle cx="12" cy="12" r="1.3" fill="currentColor"/><circle cx="19" cy="12" r="1.3" fill="currentColor"/>',
    home: '<path d="M3.5 10.5 12 3.5l8.5 7V20.5h-5.5v-6h-6v6H3.5z"/>',
    search: '<circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 4.5 4.5"/>',
    plus: '<rect x="3.5" y="3.5" width="17" height="17" rx="5"/><path d="M12 8v8M8 12h8"/>',
    reel: '<rect x="3.5" y="3.5" width="17" height="17" rx="5"/><path d="M3.5 8.5h17M8.5 3.5l3 5M14 3.5l3 5M10.5 12v5l4-2.5z"/>',
    user: '<circle cx="12" cy="8.5" r="4"/><path d="M4.5 20.5c1-4 4-6 7.5-6s6.5 2 7.5 6"/>',
    cam: '<rect x="3" y="6.5" width="18" height="13" rx="3"/><circle cx="12" cy="13" r="3.5"/><path d="M8.5 6.5 10 4h4l1.5 2.5"/>',
    x: '<path d="M5 5l14 14M19 5 5 19"/>',
    music: '<path d="M9 18V6l10-2v12"/><circle cx="6.5" cy="18" r="2.5"/><circle cx="16.5" cy="16" r="2.5"/>',
    stack: '<rect x="7.5" y="3.5" width="13" height="13" rx="2"/><path d="M16.5 20.5h-11a2 2 0 0 1-2-2v-11"/>',
    grid: '<path d="M3.5 3.5h17v17h-17zM9.2 3.5v17M14.8 3.5v17M3.5 9.2h17M3.5 14.8h17"/>'
  };
  var ic = function (n, c, st) { return '<svg class="ic ' + (c || '') + '"' + (st ? ' style="' + st + '"' : '') + ' viewBox="0 0 24 24" aria-hidden="true">' + IC[n] + '</svg>'; };
  var VF = '<svg class="vf" viewBox="0 0 24 24" role="img" aria-label="Verified"><path fill="#0095f6" d="M12 1.5l2.6 1.9 3.2-.1 1 3 2.6 1.9-1 3 1 3-2.6 1.9-1 3-3.2-.1L12 22.5l-2.6-1.9-3.2.1-1-3L2.6 15.8l1-3-1-3 2.6-1.9 1-3 3.2.1z"/><path d="m7.8 12.2 2.8 2.8 5.6-5.6" stroke="#fff" stroke-width="2" fill="none"/></svg>';
  var safeUrl = function (u) { u = String(u || ''); return /^(https?:\/\/|\/|blob:)/.test(u) ? u : ''; };
  var touch = function () { return window.matchMedia && matchMedia('(pointer: coarse)').matches; };
  var reduce = function () { return window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches; };
  var TYPE_LABEL = {single: 'Post', carousel: 'Carousel', reel: 'Reel', story: 'Story'};

  function mount(root, opts) {
    opts = opts || {};
    var post = null, brand = null, gridPosts = [], storyT = null;
    var view = {tab: 'post', i: 0, dark: !!(window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches), safe: false, more: false};
    root.classList.add('pvp');
    root.innerHTML = '<div class="pvp-tabs"></div><div class="pvp-phone"><div class="pvp-scr"></div></div><p class="pvp-foot"></p>';
    var tabs = root.querySelector('.pvp-tabs'), phone = root.querySelector('.pvp-phone'), scr = root.querySelector('.pvp-scr'), foot = root.querySelector('.pvp-foot');

    var media = function (p) { return (p.media || []).filter(function (m) { return !m.hide && safeUrl(m.url); }); };
    var frames = function (p) { var m = media(p); return p.type === 'single' || p.type === 'reel' ? m.slice(0, 1) : m; };
    var handle = function () { return esc(((brand && (brand.handle || brand.name)) || 'your.brand').replace(/^@/, '')); };
    var mediaEl = function (m, attrs) {
      var u = esc(safeUrl(m.url));
      return m.kind === 'video' ? '<video src="' + u + '" muted loop playsinline autoplay preload="metadata" ' + (attrs || '') + '></video>' : '<img src="' + u + '" alt="" ' + (attrs || '') + '>';
    };
    var avatar = function (cls, st) {
      var b = brand || {}, u = safeUrl(b.avatar);
      var ini = String(b.name || b.handle || '?').trim().split(/\s+/).map(function (w) { return w[0]; }).join('').slice(0, 2).toUpperCase();
      return '<div class="av ' + (cls || '') + '"' + (st ? ' style="' + st + '"' : '') + '>' + (u ? '<img src="' + esc(u) + '" alt="">' : esc(ini)) + '</div>';
    };
    var capHTML = function (t) {
      return esc(t).replace(/(^|\s)([#@][\p{L}\p{N}_.]+)/gu, '$1<span class="t">$2</span>');
    };
    var verified = function () { return brand && brand.verified ? VF : ''; };
    var empty = function () { return opts.emptyHTML || '<div class="empty">Images have not been added yet.</div>'; };
    var dotsHTML = function (N, i) {
      var d = '', st = Math.max(0, Math.min(N - 5, i - 2));
      for (var k = st; k < Math.min(N, st + 5); k++) d += '<i class="' + (k === i ? 'on' : '') + (N > 5 && ((k === st && st > 0) || (k === st + 4 && k < N - 1)) ? ' sm' : '') + '"></i>';
      return d;
    };
    var sb = function (st) { return '<div class="sb"' + (st ? ' style="' + st + '"' : '') + '><span>9:41</span><i></i></div>'; };
    var tb = function (dark) { return '<div class="tb' + (dark ? ' tbd' : '') + '">' + ic('home') + ic('search') + ic('plus') + ic('reel') + (dark ? ic('user') : avatar('', 'width:26px;height:26px;font-size:10px')) + '</div>'; };

    function feed(p) {
      var f = frames(p), N = f.length, i = Math.min(view.i, Math.max(0, N - 1)), r = RATIO[p.ratio] || '4/5';
      var cap = p.caption ? '<div class="cap ' + (view.more ? '' : 'cl') + '"><b>' + handle() + '</b>' + capHTML(p.caption) + '</div>' : '';
      return sb() + '<div class="body">' +
        '<div class="hd">' + avatar('ring') + '<div class="who"><b>' + handle() + '</b>' + verified() + '<small>' + (p.sponsored ? 'Sponsored' : esc(p.location)) + '</small></div>' + ic('dots') + '</div>' +
        '<div class="car" style="aspect-ratio:' + r + '">' + (N ? '<div class="trk" tabindex="0" aria-label="Post media">' + f.map(function (m) { return mediaEl(m); }).join('') + '</div>' +
          (N > 1 ? '<span class="cnt">' + (i + 1) + '/' + N + '</span><button type="button" class="nv p" data-go="-1" aria-label="Previous"' + (i === 0 ? ' hidden' : '') + '>‹</button><button type="button" class="nv n" data-go="1" aria-label="Next"' + (i === N - 1 ? ' hidden' : '') + '>›</button>' : '') : empty()) + '</div>' +
        (p.sponsored && p.cta ? '<div class="cta">' + esc(p.cta) + '<span>›</span></div>' : '') +
        '<div class="acts">' + ic('heart') + ic('com') + ic('send') + '<div class="pd">' + (N > 1 ? dotsHTML(N, i) : '') + '</div>' + ic('save', 'sv') + '</div>' +
        (String(p.likes || '').trim() ? '<div class="lk">' + esc(p.likes) + ' likes</div>' : '') + cap +
        (p.caption && !view.more ? '<button type="button" class="more" data-more>more</button>' : '') +
        '<div class="meta">' + (String(p.comments || '').trim() ? '<div>View all ' + esc(p.comments) + ' comments</div>' : '') + '<div>Just now</div></div></div>' + tb(false);
    }
    function safe(top, bot, right) {
      return (top ? '<div class="safe" style="top:0;height:' + top + '%">Kept clear: profile and progress</div>' : '') +
        '<div class="safe" style="bottom:0;height:' + bot + '%">Kept clear: caption and buttons</div>' +
        (right ? '<div class="safe" style="top:' + top + '%;bottom:' + bot + '%;left:auto;right:0;width:' + right + '%"></div>' : '');
    }
    function reel(p) {
      var m = frames(p)[0], au = safeUrl(brand && brand.avatar);
      return '<div class="fm">' + (m ? mediaEl(m) : empty()) + '</div>' + (m ? '<div class="shade"></div>' : '') + sb('position:relative') +
        '<div class="rtop"><span>Reels</span>' + ic('cam') + '</div>' +
        '<div class="rail">' + ic('heart') + '<span>' + esc(p.likes) + '</span>' + ic('com') + '<span>' + esc(p.comments) + '</span>' + ic('send') + ic('dots') + '<div class="au">' + (au ? '<img src="' + esc(au) + '" alt="">' : '') + '</div></div>' +
        '<div class="rbot"><div class="hd">' + avatar() + '<div class="who" style="flex:none"><b>' + handle() + '</b>' + verified() + (p.sponsored ? '<small>Sponsored</small>' : '') + '</div><span class="fol">Follow</span></div>' +
        (p.caption ? '<div class="cap">' + capHTML(p.caption) + '</div>' : '') +
        '<div class="mus">' + ic('music', '', 'width:14px;height:14px') + esc(p.audio || ((brand && brand.handle) || 'your.brand') + ' · Original audio') + '</div>' +
        (p.sponsored && p.cta ? '<div class="rcta">' + esc(p.cta) + '<span>›</span></div>' : '') + '</div>' + tb(true) +
        (view.safe && m ? safe(0, 26, 14) : '');
    }
    function story(p) {
      var f = frames(p), N = f.length, i = Math.min(view.i, Math.max(0, N - 1)), m = f[i];
      return '<div class="fm">' + (m ? mediaEl(m, 'data-sm') : empty()) + '</div>' + (m ? '<div class="shade"></div>' : '') + sb('position:relative') +
        (N ? '<div class="prog">' + f.map(function (_, k) { return '<i class="' + (k < i ? 'done' : k === i ? 'now' : '') + '"><b></b></i>'; }).join('') + '</div>' : '') +
        '<div class="stop"><div class="hd">' + avatar() + '<div class="who"><b>' + handle() + '</b>' + verified() + ' <small class="inl">' + (p.sponsored ? 'Sponsored' : 'Just now') + '</small></div>' + ic('dots') + ic('x') + '</div></div>' +
        (N > 1 ? '<button type="button" class="tap l" data-go="-1" aria-label="Previous frame"></button><button type="button" class="tap r" data-go="1" aria-label="Next frame"></button>' : '') +
        (p.sponsored && p.cta ? '<div class="scta">' + esc(p.cta) + '</div>' : '<div class="sbot"><div class="msg">Send message</div>' + ic('heart') + ic('send') + '</div>') +
        (view.safe && m ? safe(14, 18, 0) : '');
    }
    function grid() {
      var list = gridPosts.filter(function (q) { return q.type !== 'story'; });
      var tiles = list.map(function (q, n) {
        var m = media(q)[0];
        return '<button type="button" data-pick="' + n + '" aria-label="' + esc(q.name || 'Post') + '">' + (m ? mediaEl(m, m.kind === 'video' ? '' : 'loading="lazy"') : '<div class="blank">' + esc(q.name) + '</div>') +
          (q.type === 'carousel' && media(q).length > 1 ? '<span class="ty">' + ic('stack') + '</span>' : q.type === 'reel' ? '<span class="ty">' + ic('reel') + '</span>' : '') + '</button>';
      }).join('');
      return sb() + '<div class="body"><div class="ph">' + avatar('ring') + '<div><b>' + handle() + '</b>' + verified() + '<div class="bn">' + esc(brand && brand.name) + '</div></div></div>' +
        '<div class="pbtn"><span class="pb">Follow</span><span>Message</span></div><div class="gt"><span class="on">' + ic('grid') + '</span>' + ic('reel') + ic('user') + '</div>' +
        '<div class="gr">' + tiles + '</div></div>' + tb(false);
    }

    function render() {
      clearTimeout(storyT);
      phone.classList.toggle('dk', view.dark);
      if (!post) { scr.className = 'pvp-scr'; scr.innerHTML = '<div class="empty">' + esc(opts.noPost || 'Nothing to preview yet.') + '</div>'; tabs.innerHTML = ''; foot.textContent = ''; return; }
      var t = view.tab === 'grid' ? 'grid' : post.type;
      scr.className = 'pvp-scr ' + (t === 'reel' || t === 'story' ? 'dui ' + t : t);
      scr.innerHTML = t === 'grid' ? grid() : t === 'reel' ? reel(post) : t === 'story' ? story(post) : feed(post);
      var trk = scr.querySelector('.trk');
      if (trk) {
        trk.scrollLeft = view.i * trk.clientWidth;
        trk.addEventListener('scroll', function () { flashCnt(); var k = Math.round(trk.scrollLeft / trk.clientWidth); if (k !== view.i) { view.i = k; paintCar(); } }, {passive: true});
        flashCnt();
      }
      if (t === 'story') {
        var N = frames(post).length;
        if (N && !reduce()) {
          var v = scr.querySelector('video[data-sm]');
          var run = function (ms) { var b = scr.querySelector('.prog i.now'); if (b) b.style.setProperty('--d', ms + 'ms'); storyT = setTimeout(function () { view.i = (view.i + 1) % N; render(); }, ms); };
          if (v) { v.loop = false; v.addEventListener('loadedmetadata', function () { run(Math.min(60, v.duration || 5) * 1000); }, {once: true}); } else run(5000);
        }
      }
      var nine = post.type === 'reel' || post.type === 'story';
      tabs.innerHTML = '<button type="button" class="tbtn' + (view.tab === 'post' ? ' on' : '') + '" data-tab="post">' + esc(TYPE_LABEL[post.type] || 'Post') + '</button>' +
        (opts.grid ? '<button type="button" class="tbtn' + (view.tab === 'grid' ? ' on' : '') + '" data-tab="grid">Profile grid</button>' : '') +
        '<button type="button" class="tbtn" data-dark>' + (view.dark ? 'Light' : 'Dark') + ' app</button>' +
        (nine && view.tab === 'post' ? '<button type="button" class="tbtn' + (view.safe ? ' on' : '') + '" data-safe>Safe zones</button>' : '');
      foot.textContent = view.tab === 'grid' ? 'Instagram shows each post as a 3:4 tile on the profile grid.' :
        nine ? (view.safe ? 'Shaded areas are roughly where Instagram covers the video with its own buttons and text.' : 'Turn on safe zones to see which parts get covered.') :
        frames(post).length > 1 ? (touch() ? 'Swipe the post to see every slide.' : 'Swipe in the phone, use the arrows, or press the left and right keys.') : '';
    }
    /* Like Instagram: the 2/10 counter shows while you swipe, then fades out. */
    var cntT = null;
    function flashCnt() {
      var c = scr.querySelector('.cnt'); if (!c) return;
      c.classList.add('on'); clearTimeout(cntT);
      cntT = setTimeout(function () { c.classList.remove('on'); }, 3000);
    }
    function paintCar() {
      var N = frames(post).length, i = view.i, c = scr.querySelector('.cnt'), a = scr.querySelector('.nv.p'), b = scr.querySelector('.nv.n'), pd = scr.querySelector('.pd');
      if (c) c.textContent = (i + 1) + '/' + N;
      if (a) a.hidden = i === 0;
      if (b) b.hidden = i === N - 1;
      if (pd) pd.innerHTML = dotsHTML(N, i);
    }
    function go(d) {
      if (!post || view.tab !== 'post') return;
      var N = frames(post).length; if (N < 2) return;
      var k = view.i + d;
      if (post.type === 'story') { view.i = (k + N) % N; render(); return; }
      if (k < 0 || k >= N) return;
      var trk = scr.querySelector('.trk');
      if (trk) trk.scrollTo({left: k * trk.clientWidth, behavior: reduce() ? 'auto' : 'smooth'});
    }
    root.addEventListener('click', function (e) {
      var t = e.target.closest('button'); if (!t || !root.contains(t)) return;
      var d = t.dataset;
      if (d.go) go(+d.go);
      else if (d.tab) { view.tab = d.tab; view.i = 0; render(); }
      else if ('dark' in d) { view.dark = !view.dark; render(); }
      else if ('safe' in d) { view.safe = !view.safe; render(); }
      else if ('more' in d) { view.more = true; render(); }
      else if (d.pick && opts.onPick) { var list = gridPosts.filter(function (q) { return q.type !== 'story'; }); opts.onPick(list[+d.pick]); }
    });
    document.addEventListener('keydown', function (e) {
      if (/INPUT|TEXTAREA|SELECT/.test(e.target.tagName) || e.target.isContentEditable) return;
      if (e.key === 'ArrowRight') go(1);
      if (e.key === 'ArrowLeft') go(-1);
    });
    if (window.ResizeObserver) new ResizeObserver(function () { var t = scr.querySelector('.trk'); if (t) t.scrollLeft = view.i * t.clientWidth; }).observe(phone);

    return {
      set: function (p, b, g, keep) {
        var same = post && p && post === p;
        post = p; brand = b; gridPosts = g || [];
        if (!keep && !same) { view.i = 0; view.more = false; view.tab = 'post'; }
        render();
      },
      showPost: function () { view.tab = 'post'; view.i = 0; render(); },
      render: render
    };
  }
  window.PVPhone = {mount: mount, esc: esc};
})();
