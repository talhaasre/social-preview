# Preview by Asresoft (social-preview)

See an Instagram post exactly as it will look before it goes live, then send the
client one link to approve it. Made by [Asresoft](https://asresoft.com).

Live at **https://preview.asresoft.com**

## What it does

- Previews every post type inside a phone: single image, carousel (up to 20
  slides), reel, story, sponsored ad with a call-to-action button and the
  profile grid. Light and dark app, and safe-zone guides for reels and stories.
- Captions with hashtags and mentions, likes, comments, location, verified
  badge and audio line.
- A read-only client link for each post (`/p/<token>`). Making a new link stops
  the old one.
- Free accounts with email confirmation (6-digit code), password reset and
  one brand. The brand name and handle are fixed once saved, so a free account
  can't be reused for other clients. More brands per account is the team plan,
  switched on by raising `pv_accounts.max_brands` (or from the Asresoft ERP).
- Uploads are stored outside the web root with random names and served through
  `media.php` (video seeking supported).
- Sign-up protection: honeypot, time check, disposable email block, MX check,
  3 sign-ups per IP per day, login lockout and CSRF tokens.

Plain PHP 8 + MySQL/MariaDB. No Composer, no build step.

## Install on Hostinger (preview.asresoft.com)

1. **Subdomain.** hPanel → Domains → Subdomains → create `preview` for
   asresoft.com. Note its folder, for example `public_html/preview`.
   If the DNS is on Cloudflare, add an `A` record `preview` → the same IP as
   asresoft.com.
2. **SSL.** hPanel → Security → SSL → install the free certificate for
   preview.asresoft.com.
3. **Files.** Upload everything in this repo into the subdomain folder
   (or clone it there over SSH: `git clone https://github.com/talhaasre/social-preview.git .`).
4. **Database.** Use the same database as asresoft.com so the ERP can show the
   accounts (ERP → Website → Preview). The app only uses tables starting
   with `pv_` and creates them on the first visit.
5. **Settings.** Copy `config/config.sample.php` to
   `private/social-preview-config.php`. The `private` folder is the one next
   to `public_html` (the same one that holds the asresoft.com config), so it is
   never reachable from the web. Fill in the database, `app_url`
   (`https://preview.asresoft.com`) and the SMTP mailbox used for the codes.
6. **Upload limits.** hPanel → Advanced → PHP Configuration: set
   `upload_max_filesize` and `post_max_size` to at least 64M so 50 MB videos
   go through.
7. Open https://preview.asresoft.com, create an account and check that the
   code email arrives.

Uploads go to `private/social-preview-uploads` unless `uploads_dir` is set.
Back that folder up together with the database.

## Updating

Upload the changed files again (or `git pull`). Settings and uploads live
outside the app folder, so an update never touches them. Database changes run
by themselves on the next page load.

## Run it on your computer

```bash
cp config/config.sample.php config/config.php   # fill in a local database
php -S localhost:8000 dev-router.php
```

Set `'app_url' => 'http://localhost:8000'` and `'mx_check' => false` in the
local config. `config/config.php` is git-ignored.

## Files

| Path | What it is |
| --- | --- |
| `index.php` | Landing page |
| `signup.php`, `verify.php`, `login.php`, `forgot.php`, `logout.php` | Accounts |
| `app.php`, `api.php` | The editor and its JSON API |
| `p.php` | Client link page |
| `media.php` | Serves uploads |
| `app/` | Settings, database setup, mailer and shared code (blocked from the web) |
| `assets/` | CSS, the phone renderer and the editor script |

## License

Copyright © Asresoft. All rights reserved.
