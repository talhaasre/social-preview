/* Preview by Asresoft editor (app.php). Talks to api.php. */
(function () {
  'use strict';
  var BOOT = JSON.parse(document.getElementById('pv-boot').textContent);
  var esc = PVPhone.esc, $ = function (s) { return document.querySelector(s); };
  var ED = $('#ed'), ST = $('#st');
  var TYPES = {single: ['Single image', 'Feed post'], carousel: ['Carousel', 'Up to 20 slides'], reel: ['Reel', '9:16 video'], story: ['Story', '9:16 frames']};
  var RATIOS = {'4:5': [4 / 5, '1080 × 1350'], '1:1': [1, '1080 × 1080'], '3:4': [3 / 4, '1080 × 1440'], '1.91:1': [1.91, '1080 × 566']};
  var EYE = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
  var EYE_OFF = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3l18 18"/><path d="M10.6 5.1A10 10 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3.2 4M6.6 6.6C3.7 8.4 2 12 2 12s3.6 7 10 7a9.6 9.6 0 0 0 5.4-1.6"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>';
  var S = {brands: [], posts: [], limits: {}, used: 0, brand: null, post: null, dirty: false, saving: null, timer: null, uploading: 0};

  var phone = PVPhone.mount($('#phone'), {
    grid: true,
    noPost: 'Create a post to see it here.',
    emptyHTML: '<div class="empty"><label class="up-empty">Add images, videos or a .zip<small>or drop them here</small><input type="file" accept="image/*,video/*,.zip,application/zip" multiple data-up="media"></label></div>',
    onPick: function (p) { if (p) { select(p.id); } }
  });

  function api(action, body, isForm) {
    var init = {method: body ? 'POST' : 'GET', credentials: 'same-origin', headers: {'X-CSRF-Token': BOOT.csrf}};
    if (body) {
      if (isForm) init.body = body; else { init.body = JSON.stringify(body); init.headers['Content-Type'] = 'application/json'; }
    }
    return fetch(BOOT.api + '?a=' + action, init).then(function (r) {
      return r.json().catch(function () { return {error: r.status === 413 ? 'That file is too large for the server.' : 'The server did not answer properly. Please try again.'}; }).then(function (j) {
        if (r.status === 401) { location.reload(); }
        if (!r.ok || j.error) throw new Error(j.error || 'Something went wrong.');
        return j;
      });
    });
  }
  var status = function (t) { ST.textContent = t || ''; };
  var mb = function (b) { return (b / 1048576).toFixed(b < 10485760 ? 1 : 0) + ' MB'; };
  var brandPosts = function () { return S.posts.filter(function (p) { return S.brand && p.brand_id === S.brand.id; }); };
  var cur = function () { return S.post; };
  var flat = function (p) { var d = p.data; return {id: p.id, name: p.name, type: d.type, ratio: d.ratio, caption: d.caption, location: d.location, likes: d.likes, comments: d.comments, audio: d.audio, sponsored: d.sponsored, cta: d.cta, media: d.media}; };

  function load() {
    api('state').then(function (j) {
      S.brands = j.brands; S.posts = j.posts; S.limits = j.limits; S.used = j.used;
      S.brand = S.brands[0] || null;
      var first = brandPosts()[0];
      S.post = first || null;
      renderAll();
    }).catch(function (e) { ED.innerHTML = '<div class="box"><p class="alert err">' + esc(e.message) + '</p></div>'; });
  }
  function select(id) {
    flush();
    S.post = S.posts.filter(function (p) { return p.id === id; })[0] || null;
    renderAll();
  }
  function paintPhone(keep) {
    var p = cur();
    phone.set(p ? flat(p) : null, S.brand, brandPosts().map(flat), keep);
  }

  /* ---------- rendering ---------- */
  function renderAll() {
    if (!S.brand) { renderBrandSetup(); phone.set(null, null, []); return; }
    var p = cur(), posts = brandPosts(), L = S.limits;
    var h = '';
    // Brand card
    var b = S.brand;
    h += '<div class="box brand"><div class="brand-row"><div class="av big">' + (b.avatar ? '<img src="' + esc(b.avatar) + '" alt="">' : esc((b.name || '?').trim().split(/\s+/).map(function (w) { return w[0]; }).join('').slice(0, 2).toUpperCase())) + '</div>' +
      '<div class="brand-txt"><strong>' + esc(b.name) + '</strong><span>@' + esc(b.handle) + '</span><small class="lock">Name and handle are fixed for this account</small></div>' +
      (S.brands.length > 1 ? '<select id="brandSel" aria-label="Brand">' + S.brands.map(function (x) { return '<option value="' + x.id + '"' + (x.id === b.id ? ' selected' : '') + '>' + esc(x.name) + '</option>'; }).join('') + '</select>' : '') + '</div>' +
      '<div class="row"><label class="btn">' + (b.avatar ? 'Change' : 'Upload') + ' profile picture<input type="file" accept="image/*" data-up="avatar" class="vh"></label>' +
      (b.avatar ? '<button type="button" class="btn" data-noav>Remove picture</button>' : '') +
      '<label class="ck"><input type="checkbox" id="bver"' + (b.verified ? ' checked' : '') + '> Verified badge</label></div>' +
      (S.brands.length < L.brands ? '<p class="fine"><button type="button" class="btn link" data-addbrand>Add another brand</button></p>' : '<p class="fine">Need previews for more brands? <a href="' + esc(BOOT.contact) + '" target="_blank" rel="noopener">Ask us about the team plan</a>.</p>') + '</div>';
    // Posts
    h += '<div class="box"><div class="box-h"><h2>Posts</h2><span class="muted sm">' + posts.length + ' of ' + L.posts + ' · ' + mb(S.used) + ' of ' + mb(L.storage) + ' used</span></div>' +
      '<div class="chips">' + (posts.map(function (q) { return '<button type="button" class="chip' + (p && q.id === p.id ? ' on' : '') + '" data-sel="' + q.id + '">' + esc(q.name || 'Untitled post') + '</button>'; }).join('') || '<span class="muted sm">No posts yet.</span>') + '</div>' +
      '<div class="row"><button type="button" class="btn pri" data-new>New post</button>' + (p ? '<button type="button" class="btn" data-dup>Duplicate</button><button type="button" class="btn dan" data-del>Delete</button>' : '') + '</div></div>';
    if (p) {
      var d = p.data, feedT = d.type === 'single' || d.type === 'carousel', rr = RATIOS[d.ratio] || RATIOS['4:5'], target = feedT ? rr[0] : 9 / 16;
      // Share
      h += '<div class="box share"><h2>Client link</h2><p class="muted sm">Anyone with this link sees this post read-only, without signing in. Changes you make show up when they reload.</p>' +
        '<div class="share-row"><input type="text" readonly value="' + esc(p.share) + '" id="shareUrl" aria-label="Client link"><button type="button" class="btn pri" data-copy>Copy</button></div>' +
        '<div class="row">' + (navigator.share ? '<button type="button" class="btn" data-share>Share…</button>' : '') + '<a class="btn" target="_blank" rel="noopener" href="' + esc(p.share) + '">Open</a><a class="btn" target="_blank" rel="noopener" href="https://wa.me/?text=' + encodeURIComponent('Here is the preview of the post: ' + p.share) + '">Send on WhatsApp</a><button type="button" class="btn link" data-relink>Make a new link</button></div>' +
        '<p class="fine">' + (p.views ? 'Opened ' + p.views + ' time' + (p.views === 1 ? '' : 's') + '.' : 'Not opened yet.') + ' A new link stops the old one from working.</p></div>';
      // Type + name
      h += '<div class="box"><h2>Post type</h2><div class="seg">' + Object.keys(TYPES).map(function (k) { return '<button type="button" data-type="' + k + '" class="' + (d.type === k ? 'on' : '') + '">' + TYPES[k][0] + '<small>' + TYPES[k][1] + '</small></button>'; }).join('') + '</div>' +
        '<div class="grid2"><label class="f">Post name (only you see this)<input type="text" data-k="name" maxlength="120" value="' + esc(p.name) + '"></label>' +
        (feedT ? '<label class="f">Shape<select data-k="ratio">' + Object.keys(RATIOS).map(function (k) { return '<option value="' + k + '"' + (d.ratio === k ? ' selected' : '') + '>' + k + ' · ' + RATIOS[k][1] + ' px</option>'; }).join('') + '</select></label>' : '<p class="fine">Reels and stories are 9:16. Export at 1080 × 1920 px.</p>') + '</div></div>';
      // Media
      var vis = 0;
      var ms = (d.media || []).map(function (m, k) {
        var r = m.w && m.h ? m.w / m.h : 0, bad = r && Math.abs(r / target - 1) > 0.03;
        var pos = m.hide ? 0 : ++vis, off = !m.hide && (d.type === 'single' || d.type === 'reel') && pos > 1;
        return '<div class="mi' + (m.hide ? ' hid' : '') + '"><div class="th">' + (m.kind === 'video' ? '<video src="' + esc(m.url) + '" muted preload="metadata"></video>' : '<img src="' + esc(m.url) + '" alt="" loading="lazy">') + '<span class="n">' + (m.hide ? 'Hidden' : pos) + '</span></div>' +
          '<div class="' + (bad || off ? 'w' : 'ok') + '">' + (m.hide ? 'Not in the preview' : off ? 'Not shown' : bad ? 'Will be cropped' : m.w ? m.w + '×' + m.h : (m.kind === 'video' ? 'Video' : '')) + '</div>' +
          '<div class="ctl"><button type="button" data-mv="' + k + ',-1" aria-label="Move left">‹</button>' +
          '<button type="button" data-eye="' + k + '" aria-pressed="' + !m.hide + '" aria-label="' + (m.hide ? 'Show in preview' : 'Hide from preview') + '" title="' + (m.hide ? 'Show in preview' : 'Hide from preview') + '">' + (m.hide ? EYE_OFF : EYE) + '</button>' +
          '<button type="button" data-rm="' + k + '" aria-label="Remove">✕</button><button type="button" data-mv="' + k + ',1" aria-label="Move right">›</button></div></div>';
      }).join('');
      h += '<div class="box"><h2>' + (d.type === 'carousel' ? 'Slides' : d.type === 'story' ? 'Story frames' : d.type === 'reel' ? 'Video' : 'Image') + '</h2>' +
        '<label class="drop" id="drop">Upload images, videos or a .zip<span>Click to choose, or drop files, folders or a zip (up to 300 MB) here. Each folder in a zip becomes its own post. ' + (feedT ? 'Export at ' + rr[1] + ' px. ' : '') + (d.type === 'carousel' ? 'The first slide sets the shape of every slide. ' : '') + 'Images up to ' + S.limits.image_mb + ' MB, videos up to ' + S.limits.video_mb + ' MB.</span><input type="file" accept="image/*,video/*,.zip,application/zip" multiple data-up="media" class="vh"></label>' +
        '<div class="media">' + ms + '</div><p class="fine" id="upst"></p></div>';
      // Details
      h += '<div class="box"><h2>Caption and details</h2><label class="f">Caption (hashtags and @mentions turn blue)<textarea data-k="caption" maxlength="2200">' + esc(d.caption) + '</textarea></label>' +
        '<div class="grid2"><label class="f">Likes (blank hides it)<input type="text" data-k="likes" maxlength="20" value="' + esc(d.likes) + '"></label>' +
        '<label class="f">Comments<input type="text" data-k="comments" maxlength="20" value="' + esc(d.comments) + '"></label>' +
        '<label class="f">Location<input type="text" data-k="location" maxlength="80" value="' + esc(d.location) + '"></label>' +
        '<label class="f">Audio line (reels)<input type="text" data-k="audio" maxlength="80" value="' + esc(d.audio) + '" placeholder="Original audio"></label>' +
        '<label class="ck"><input type="checkbox" data-k="sponsored"' + (d.sponsored ? ' checked' : '') + '> Sponsored ad</label>' +
        (d.sponsored ? '<label class="f">Ad button<input type="text" data-k="cta" maxlength="40" value="' + esc(d.cta) + '" placeholder="Shop now, Learn more…"></label>' : '') + '</div></div>';
    }
    h += '<p class="fine center">Want us to design and run the posts too? <a href="' + esc(BOOT.contact) + '" target="_blank" rel="noopener">Talk to Asresoft</a></p>';
    ED.innerHTML = h;
    paintPhone();
  }

  function renderBrandSetup() {
    ED.innerHTML = '<div class="box setup"><h2>Add your brand</h2><p class="muted">This is the Instagram account your posts are for. <strong>The name and handle can\'t be changed later</strong>, so check them before you save.</p>' +
      '<form id="brandForm" class="form"><label class="f">Brand name<input type="text" name="name" maxlength="120" required></label>' +
      '<label class="f">Instagram handle<span class="at"><span>@</span><input type="text" name="handle" maxlength="31" required pattern="@?[A-Za-z0-9._]{1,30}" autocapitalize="off" spellcheck="false"></span></label>' +
      '<label class="ck"><input type="checkbox" name="confirm" required> The name and handle are correct. I understand they can\'t be changed.</label>' +
      '<p class="alert err" id="bErr" hidden></p><button class="btn pri" type="submit">Save brand</button></form></div>';
  }

  /* ---------- saving ---------- */
  function touch(rerenderPhone) {
    S.dirty = true; status('Saving…');
    clearTimeout(S.timer); S.timer = setTimeout(flush, 700);
    if (rerenderPhone !== false) paintPhone(true);
  }
  function flush() {
    clearTimeout(S.timer);
    var p = cur();
    if (!S.dirty || !p) return S.saving || Promise.resolve();
    S.dirty = false;
    var body = {id: p.id, name: p.name, data: p.data};
    S.saving = (S.saving || Promise.resolve()).then(function () {
      return api('post_save', body).then(function () { if (!S.dirty) status('All changes saved'); })
        .catch(function (e) { status(e.message); S.dirty = true; });
    });
    return S.saving;
  }
  window.addEventListener('beforeunload', function (e) { if (S.dirty || S.uploading) { flush(); e.preventDefault(); e.returnValue = ''; } });

  /* ---------- uploads ---------- */
  function probe(file) {
    return new Promise(function (res) {
      var u = URL.createObjectURL(file), v = /^video\//.test(file.type), el = document.createElement(v ? 'video' : 'img');
      var done = function () { res({w: v ? el.videoWidth : el.naturalWidth, h: v ? el.videoHeight : el.naturalHeight}); URL.revokeObjectURL(u); };
      if (v) { el.preload = 'metadata'; el.onloadedmetadata = done; } else el.onload = done;
      el.onerror = function () { res({w: 0, h: 0}); URL.revokeObjectURL(u); };
      el.src = u;
    });
  }
  /* Turns what was chosen or dropped (files, folders, .zip files) into
     groups: loose files go to the open post, and each folder (in a zip or
     dropped from the computer) becomes a post of its own. */
  var MIME = {jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', webp: 'image/webp', gif: 'image/gif', mp4: 'video/mp4', mov: 'video/quicktime', m4v: 'video/mp4', webm: 'video/webm'};
  var ZIP_MAX = 300 * 1048576;
  var extOf = function (n) { var m = /\.([a-z0-9]+)$/i.exec(n || ''); return m ? m[1].toLowerCase() : ''; };
  var isZip = function (f) { return extOf(f.name) === 'zip' || /zip/.test(f.type || ''); };
  var junk = function (path) { return /(^|\/)(__MACOSX|\.)|(^|\/)(Thumbs\.db|desktop\.ini)$/i.test(path); };
  var natural = function (a, b) { return a.path.localeCompare(b.path, undefined, {numeric: true, sensitivity: 'base'}); };
  var media = function (f) { return /^(image|video)\//.test(f.type) || !!MIME[extOf(f.name)]; };
  function asFile(blob, name) { var t = blob.type || MIME[extOf(name)] || ''; return new File([blob], name.split('/').pop(), {type: t}); }

  var fflateReady = null;
  function loadFflate() {
    if (window.fflate) return Promise.resolve(window.fflate);
    if (!fflateReady) fflateReady = new Promise(function (res, rej) {
      var sc = document.createElement('script'); sc.src = BOOT.fflate; sc.onload = function () { res(window.fflate); }; sc.onerror = function () { fflateReady = null; rej(new Error('Could not load the unzip tool. Check your connection.')); };
      document.head.appendChild(sc);
    });
    return fflateReady;
  }
  /* Streams the zip, so a 300 MB file never sits in memory twice. */
  function unzip(file, base) {
    if (file.size > ZIP_MAX) return Promise.reject(new Error(file.name + ' is larger than 300 MB.'));
    return loadFflate().then(function (ff) {
      return new Promise(function (res, rej) {
        var out = [], pending = 0, ended = false, read = 0;
        var finish = function () {
          if (!ended || pending !== 0) return;
          // A zip that wraps everything in one folder ("campaign/...") counts as loose files.
          var tops = {}; out.forEach(function (x) { tops[x.path.split('/')[0]] = 1; });
          var k = Object.keys(tops);
          if (k.length === 1 && out.every(function (x) { return x.path.indexOf('/') > 0; })) out.forEach(function (x) { x.path = x.path.slice(k[0].length + 1); });
          out.forEach(function (x) { if (base) x.path = base + '/' + x.path; });
          res(out);
        };
        var uz = new ff.Unzip(function (entry) {
          var path = entry.name;
          if (/\/$/.test(path) || junk(path) || !MIME[extOf(path)]) return;
          var parts = []; pending++;
          entry.ondata = function (err, chunk, final) {
            if (err) { rej(err); return; }
            parts.push(chunk);
            if (final) { out.push({path: path, file: asFile(new Blob(parts), path)}); pending--; finish(); }
          };
          entry.start();
        });
        uz.register(ff.UnzipInflate);
        var reader = file.stream().getReader();
        (function pump() {
          reader.read().then(function (r) {
            if (r.done) { uz.push(new Uint8Array(0), true); ended = true; finish(); return; }
            read += r.value.length; progress('Unzipping ' + file.name, read / file.size);
            uz.push(r.value); pump();
          }).catch(rej);
        })();
      });
    });
  }
  /* Folders dropped from the computer (Chrome, Edge, Safari, Firefox). */
  function walk(entry, path) {
    return new Promise(function (res) {
      if (entry.isFile) { entry.file(function (f) { res([{path: path + f.name, file: f}]); }, function () { res([]); }); return; }
      if (!entry.isDirectory) { res([]); return; }
      var rd = entry.createReader(), all = [];
      (function more() {
        rd.readEntries(function (ents) {
          if (!ents.length) { Promise.all(all).then(function (l) { res([].concat.apply([], l)); }); return; }
          ents.forEach(function (en) { all.push(walk(en, path + entry.name + '/')); }); more();
        }, function () { res([]); });
      })();
    });
  }
  function collect(input) {
    // input: FileList / File[] or a DataTransfer
    var items = input && input.items && input.items.length && input.items[0].webkitGetAsEntry ? Array.prototype.map.call(input.items, function (it) { return it.webkitGetAsEntry(); }).filter(Boolean) : null;
    var start = items ? Promise.all(items.map(function (en) { return walk(en, ''); })).then(function (l) { return [].concat.apply([], l); })
      : Promise.resolve(Array.prototype.map.call(input.files || input, function (f) { return {path: f.webkitRelativePath || f.name, file: f}; }));
    return start.then(function (list) {
      var chain = Promise.resolve([]);
      list.filter(function (x) { return !junk(x.path); }).forEach(function (x) {
        chain = chain.then(function (acc) {
          if (isZip(x.file)) {
            var base = x.path.replace(/\.zip$/i, '').split('/').slice(0, -1).join('/');
            return unzip(x.file, base).then(function (l) { return acc.concat(l); });
          }
          return media(x.file) ? acc.concat([{path: x.path, file: x.file.type ? x.file : asFile(x.file, x.file.name)}]) : acc;
        });
      });
      return chain;
    }).then(function (list) {
      list.sort(natural);
      var groups = {'': []};
      list.forEach(function (x) { var i = x.path.indexOf('/'); var g = i > 0 ? x.path.slice(0, i) : ''; (groups[g] = groups[g] || []).push(x.file); });
      return groups;
    });
  }

  function progress(text, frac) {
    var el = $('#upq');
    if (!el) { el = document.createElement('div'); el.id = 'upq'; el.setAttribute('role', 'status'); el.innerHTML = '<span></span><i><b></b></i>'; document.body.appendChild(el); }
    if (text === null) { el.remove(); return; }
    el.querySelector('span').textContent = text;
    el.querySelector('b').style.width = Math.max(2, Math.min(100, Math.round((frac || 0) * 100))) + '%';
  }

  function ingest(input) {
    if (!S.brand) return;
    S.uploading++;
    progress('Reading files…', 0);
    collect(input).then(function (groups) {
      var names = Object.keys(groups).filter(function (g) { return groups[g].length; });
      if (!names.length) { status('No images or videos found. Use JPG, PNG, WebP, GIF, MP4, MOV or WebM.'); return; }
      var total = names.reduce(function (n, g) { return n + Math.min(groups[g].length, S.limits.frames); }, 0), done = 0, skipped = 0, chain = flush();
      var tick = function (label) { done++; progress('Uploading ' + done + ' of ' + total + (label ? ' · ' + label : ''), done / total); };
      names.forEach(function (g) {
        chain = chain.then(function () {
          var files = groups[g];
          if (g === '') {
            var p = cur();
            if (p) return sendTo(p, files, null, tick).then(function (n) { skipped += n; });
          }
          if (brandPosts().length >= S.limits.posts) { skipped += files.length; return; }
          var vids = files.filter(function (f) { return /^video\//.test(f.type); }).length;
          var type = files.length === 1 ? (vids ? 'reel' : 'single') : 'carousel';
          return api('post_create', {brand_id: S.brand.id, name: (g || 'Post ' + (brandPosts().length + 1)).slice(0, 120), data: {type: type, ratio: '4:5'}}).then(function (j) {
            S.posts.unshift(j.post); S.post = j.post; renderAll();
            return sendTo(j.post, files, g, tick).then(function (n) { skipped += n; });
          });
        });
      });
      return chain.then(function () {
        var made = names.filter(function (g) { return g; }).length;
        status((made ? made + ' post' + (made > 1 ? 's' : '') + ' made from folders. ' : '') + (skipped ? skipped + ' file' + (skipped > 1 ? 's' : '') + ' skipped (20 per post, 50 posts).' : 'Upload done'));
      });
    }).catch(function (e) { status(e.message || 'Upload failed.'); })
      .then(function () { S.uploading--; progress(null); renderAll(); });
  }

  /* Uploads files one by one (keeps their order) into post p. Returns how many did not fit. */
  function sendTo(p, files, label, tick) {
    var room = S.limits.frames - ((p.data && p.data.media) || []).length;
    var list = files.slice(0, Math.max(0, room)), chain = Promise.resolve();
    list.forEach(function (f) {
      chain = chain.then(function () {
        return probe(f).then(function (d) {
          var fd = new FormData(); fd.append('file', f, f.name); fd.append('w', d.w); fd.append('h', d.h);
          return api('upload', fd, true);
        }).then(function (j) {
          S.used = j.used;
          var q = S.posts.filter(function (x) { return x.id === p.id; })[0]; if (!q) return;
          q.data.media = (q.data.media || []).concat([j.media]);
          if (q === cur()) { touch(); } else { return api('post_save', {id: q.id, name: q.name, data: q.data}); }
        }).catch(function (e) { status(f.name + ': ' + e.message); })
          .then(function () { tick(label); if (cur() && cur().id === p.id) paintPhone(true); });
      });
    });
    return chain.then(function () { if (cur() && cur().id === p.id) { renderAll(); return flush().then(function () { return files.length - list.length; }); } return files.length - list.length; });
  }

  function upload(files, what) {
    if (what !== 'avatar') { ingest(files); return; }
    var f = Array.prototype.filter.call(files, function (x) { return /^image\//.test(x.type); })[0];
    if (!f) return;
    S.uploading++; status('Uploading…');
    probe(f).then(function (d) {
      var fd = new FormData(); fd.append('file', f); fd.append('w', d.w); fd.append('h', d.h);
      return api('upload', fd, true);
    }).then(function (j) {
      S.used = j.used;
      return api('brand_update', {id: S.brand.id, avatar: j.media.f}).then(function (r) { replaceBrand(r.brand); });
    }).catch(function (e) { status(e.message); }).then(function () { S.uploading--; });
  }
  function replaceBrand(b) {
    S.brands = S.brands.map(function (x) { return x.id === b.id ? b : x; });
    S.brand = b; renderAll(); status('Saved');
  }

  /* ---------- events ---------- */
  document.addEventListener('click', function (e) {
    var t = e.target.closest('button'); if (!t || !ED.contains(t)) return;
    var d = t.dataset, p = cur();
    if (d.sel) { select(+d.sel); }
    else if ('new' in d || 'dup' in d) {
      flush().then(function () {
        return 'dup' in d ? api('post_duplicate', {id: p.id}) : api('post_create', {brand_id: S.brand.id, name: 'Post ' + (brandPosts().length + 1), data: {type: p ? p.data.type : 'carousel', ratio: p ? p.data.ratio : '4:5'}});
      }).then(function (j) { S.posts.unshift(j.post); S.post = j.post; renderAll(); status('Post created'); })
        .catch(function (er) { status(er.message); });
    }
    else if ('del' in d && p) {
      if (!t.dataset.sure) { t.dataset.sure = '1'; t.textContent = 'Tap again to delete'; setTimeout(function () { if (t.isConnected) { delete t.dataset.sure; t.textContent = 'Delete'; } }, 3000); return; }
      S.dirty = false; clearTimeout(S.timer);
      api('post_delete', {id: p.id}).then(function (j) {
        S.used = j.used; S.posts = S.posts.filter(function (x) { return x.id !== p.id; });
        S.post = brandPosts()[0] || null; renderAll(); status('Post deleted');
      }).catch(function (er) { status(er.message); });
    }
    else if ('share' in d && p && navigator.share) {
      navigator.share({title: (S.brand ? S.brand.name + ' · ' : '') + p.name, text: 'Here is the preview of the post:', url: p.share}).catch(function () {});
    }
    else if ('copy' in d && p) {
      var inp = $('#shareUrl');
      (navigator.clipboard ? navigator.clipboard.writeText(p.share) : Promise.reject()).then(function () { t.textContent = 'Copied'; },
        function () { inp.select(); try { document.execCommand('copy'); t.textContent = 'Copied'; } catch (er) { status('Select the link and copy it.'); } });
      setTimeout(function () { if (t.isConnected) t.textContent = 'Copy'; }, 2000);
    }
    else if ('relink' in d && p) {
      if (!t.dataset.sure) { t.dataset.sure = '1'; t.textContent = 'Tap again: the old link will stop working'; return; }
      api('post_relink', {id: p.id}).then(function (j) { p.token = j.post.token; p.share = j.post.share; p.views = 0; renderAll(); status('New link made'); })
        .catch(function (er) { status(er.message); });
    }
    else if (d.type && p) { p.data.type = d.type; touch(); renderAll(); }
    else if (d.eye && p) { var it = p.data.media[+d.eye]; if (it) { if (it.hide) delete it.hide; else it.hide = true; touch(); renderAll(); } }
    else if (d.rm && p) { p.data.media.splice(+d.rm, 1); touch(); renderAll(); }
    else if (d.mv && p) {
      var a = d.mv.split(',').map(Number), k = a[0], j = k + a[1], M = p.data.media;
      if (j < 0 || j >= M.length) return;
      var tmp = M[k]; M[k] = M[j]; M[j] = tmp; touch(); renderAll();
    }
    else if ('noav' in d) { api('brand_update', {id: S.brand.id, avatar: ''}).then(function (r) { replaceBrand(r.brand); }); }
    else if ('addbrand' in d) { S.brand = null; renderAll(); }
  });
  var rt = null;
  document.addEventListener('input', function (e) {
    var k = e.target.dataset && e.target.dataset.k, p = cur(); if (!k || !p) return;
    var v = e.target.type === 'checkbox' ? e.target.checked : e.target.value;
    if (k === 'name') { p.name = v; var c = ED.querySelector('.chip.on'); if (c) c.textContent = v || 'Untitled post'; touch(false); return; }
    p.data[k] = v;
    touch(false);
    clearTimeout(rt); rt = setTimeout(function () { paintPhone(true); }, 150);
    if (k === 'sponsored' || k === 'ratio') renderAll();
  });
  document.addEventListener('change', function (e) {
    if (e.target.id === 'bver') { api('brand_update', {id: S.brand.id, verified: e.target.checked}).then(function (r) { replaceBrand(r.brand); }).catch(function (er) { status(er.message); }); }
    else if (e.target.id === 'brandSel') { flush(); var id = +e.target.value; S.brand = S.brands.filter(function (b) { return b.id === id; })[0]; S.post = brandPosts()[0] || null; renderAll(); }
    else if (e.target.dataset && e.target.dataset.up && e.target.files) { upload(e.target.files, e.target.dataset.up); e.target.value = ''; }
  });
  document.addEventListener('submit', function (e) {
    if (e.target.id !== 'brandForm') return;
    e.preventDefault();
    var f = e.target, err = $('#bErr');
    api('brand_create', {name: f.name.value, handle: f.handle.value, confirm: f.confirm.checked}).then(function (j) {
      S.brands.push(j.brand); S.brand = j.brand; S.post = null;
      return api('post_create', {brand_id: j.brand.id, name: 'Post 1', data: {type: 'carousel', ratio: '4:5'}});
    }).then(function (j) { S.posts.unshift(j.post); S.post = j.post; renderAll(); status('Brand saved'); })
      .catch(function (er) { err.textContent = er.message; err.hidden = false; });
  });
  ['dragover', 'dragleave', 'drop'].forEach(function (ev) {
    document.addEventListener(ev, function (e) {
      if (!cur()) return;
      e.preventDefault();
      var z = e.target.closest && e.target.closest('#drop, .empty');
      if (z) z.classList.toggle('over', ev === 'dragover');
      document.body.classList.toggle('dragging', ev === 'dragover');
      if (ev === 'drop' && e.dataTransfer && (e.dataTransfer.files.length || e.dataTransfer.items.length)) ingest(e.dataTransfer);
    });
  });

  /* ---------- phones: Edit / Preview switch ---------- */
  var APP = $('#app'), MT = $('#mtabs');
  function mode(m) {
    APP.classList.toggle('m-edit', m === 'edit'); APP.classList.toggle('m-prev', m === 'prev');
    if (MT) MT.querySelectorAll('button').forEach(function (b) { var on = b.dataset.m === m; b.classList.toggle('on', on); b.setAttribute('aria-pressed', on); });
    if (m === 'prev') { flush(); paintPhone(true); }
    window.scrollTo(0, 0);
  }
  if (MT) MT.addEventListener('click', function (e) { var b = e.target.closest('button'); if (b) mode(b.dataset.m); });

  load();
})();
