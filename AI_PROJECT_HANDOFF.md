# Nishkarsha News Portal — Technical Handoff

**Last reviewed:** 2026-12-05
**Project root:** `C:\Nishkarsha\custom-news-portal`
**Repository:** `https://github.com/atreyabidur-cyber/newsportal` (`main`, remote `origin`)
**Purpose:** Current technical reference for another AI agent or developer. Read this before changing rendering, media, database behavior, URLs, or the newsroom.

> This document describes the local custom PHP/MySQL portal. It is not a deployment guide for the live WordPress site. Preserve the working tree and existing data; do not make a live-site change unless the user specifically asks for that change.

## 1. Current project state

Nishkarsha News is being rebuilt as a standalone PHP/MySQL site with a public homepage, ID-based article pages, category/search pages, and an English-language newsroom CMS under `/admin/`. It uses no WordPress runtime and no Composer/npm application framework. WordPress SQL/media are migration inputs; the imported article IDs, Nepali content, categories and legacy routes remain compatibility requirements.

The local development URL used in this work is `http://127.0.0.1:8000/`; newsroom URL: `http://127.0.0.1:8000/admin/`. This work has not deployed the custom site, changed DNS, or replaced the live WordPress site. The owner previously asked to keep the theme ZIP work aside and continue with the custom PHP site.

The Git remote is `atreyabidur-cyber/newsportal`. At the time this document was updated, there were local uncommitted changes in public/admin PHP, the public/admin CSS, editor JS, Sakhiya JS/worker, and shared PHP, plus the new ad stylesheet. **Run `git status --short` before working. Do not reset, clean, checkout over, or discard those changes.**

The user supplied article copy and WebP images for existing live IDs **31529** (Kamal-2 health volunteers and electric scooters; `kml swasthya.webp`) and **31533** (Chulachuli–Neuro Hospital discount agreement; `ws.webp`). They asked to add these to the local database. This document review did not query the database or verify the final stored rows/media paths. Check IDs and files before trying to insert again; never allocate replacement IDs or duplicate them.

## 2. Data and URL invariants

1. `articles.id` contains imported WordPress IDs. Preserve canonical article URLs such as `/archives/31521`; do not replace them with slugs or renumber rows.
2. Keep article text, paragraph boundaries, publication date/time, author, featured-image path, category links and existing IDs intact unless the user asks to edit that content.
3. Keep category IDs and original Nepali category names/slugs. Article category pages use `/category/{slug}`; old WordPress category paths can use `/archives/category/{slug}`.
4. Imported WordPress pages are stored in `pages`, served at `/page/{slug}`, and currently have no CMS editor.
5. Many imported media values use `/wp-content/uploads/...`. The files are served read-only from the upload directory in `wordpress-source.php`; they are not necessarily in `public/uploads`.
6. WordPress-generated media variants may exist in the backup tree. Do not delete the backup, originals, or variants based only on a filename search. First check both database references and `wordpress-source.php`; the backup is still a configured media source.
7. `safe_article_html()` preserves HTML paragraph blocks. For imported plain text, it converts blank-line-separated paragraphs into `<p>` blocks. Do not flatten paragraphs, escape paragraph tags into visible text, or render stored article body without this sanitizer.
8. Before any bulk database or media operation, make a dated database dump and file backup. Never run the importer over a working target DB.

## 3. Local setup and private configuration

Expected environment is Windows with XAMPP PHP and MySQL/MariaDB. PHP needs PDO MySQL and fileinfo. Typical executable paths are `C:\xampp\php\php.exe` and `C:\xampp\mysql\bin\mysql.exe`.

### Run the local migrated site

1. Start MySQL/MariaDB in XAMPP.
2. From the project folder run:

   ```powershell
   .\bin\run-migrated-site.ps1
   ```

   This selects `config.migrated.php` through `NISKARSHA_CONFIG` and starts PHP’s development server on port 8000 using `public/router.php`.
3. Open `http://127.0.0.1:8000/` and `/admin/`.
4. To create the first owner (only if one is not already provisioned):

   ```powershell
   $env:NISKARSHA_CONFIG = (Join-Path (Get-Location) 'config.migrated.php')
   C:\xampp\php\php.exe bin\create-admin.php
   ```

   The CLI requests name, email and a password of at least 12 characters. Do not create duplicate accounts for an existing email.

`config.php`, `config.migrated.php`, `wordpress-source.php`, SQL dumps and local media paths may contain secrets or private data. Never print their contents into a chat, commit them, or replace a working migrated config with the example config. Use `config.example.php` only as a template.

`bin/import-backup.ps1` and `bin/import-wordpress.php` are initial migration tools, not routine refresh commands. The PowerShell importer creates a separate source DB and target DB and refuses to replace an existing target. It may rebuild an incomplete source DB if `wp_posts` is missing. Confirm the exact DB names and back up before running either.

## 4. Code map

| Path | Purpose |
| --- | --- |
| `public/index.php` | Homepage, article, page, category, search, public ads and article widgets. |
| `public/router.php` | Local PHP-server routes for `/archives/{id}`, categories, pages and legacy upload files. |
| `public/.htaccess` | Apache routes, compression/cache settings, media rewrite and WASM/ONNX MIME/cache configuration. |
| `public/admin/index.php` | Auth, roles, newsroom views, story actions, ad manager and settings. Large procedural controller; inspect nearby flow before editing. |
| `public/admin/media-library.php` | Authenticated JSON index/search of original image entries from CMS uploads and legacy WordPress uploads. |
| `public/admin/media-upload.php` | Authenticated, CSRF-protected JSON upload endpoint. |
| `src/app.php` | PDO/config, schema helpers, WebP/media helpers, HTML sanitizer, date conversion, article save helpers and local preview seed. |
| `schema.sql` | Baseline/fresh-install schema; it is not permission to rebuild a populated/live DB. |
| `public/assets/site.css`, `site-refresh.css`, `site-layout.css`, `site-art-direction.css` | Public shared visual theme, layout, responsive breakpoints and current art direction. |
| `public/assets/article-refinements.css` | Article/sidebar visual refinements. It still contains unused daily-quiz selectors; quiz markup/script is not currently included by the public template. |
| `public/assets/ad-slots.css` | Public ad image sizing and placement gaps. |
| `public/assets/newsroom.css`, `newsroom.js` | Admin/editor theme, toolbar, autosave, image picker, upload conversion and media selection behavior. |
| `public/assets/sakhiya/` | Self-hosted Sakhiya v2b reader UI, Web Worker, JavaScript engine and ONNX model/frontend. |
| `public/assets/nepali-clock.js`, `scrollbar.css` | Nepal clock and custom scrollbar presentation. |
| `public/uploads/` | New CMS uploads (full-size WebP originals). |
| `storage/media-library-index-v2.json` | Cached original-image index; regenerated after a CMS image upload or cache expiry. |
| `bin/` | Migration, local server and first-owner helpers. |

There are no Composer/npm package manifests for the app. The old `public/assets/daily-quiz.js` file may still exist but is unused by `public/index.php`; do not assume a quiz is part of the active page.

## 5. Database and safe migrations

### Existing/base data

The important imported tables are `articles`, `categories`, `article_categories`, `authors`, `pages`, `admin_users`, `legacy_routes`, and `site_settings`. Historical import counts in `README.md` are only an earlier snapshot (8,726 articles, 2 pages, 24 categories and 8,248 featured-image paths); query the local target and record the query date before treating these as current counts.

### Additive CMS tables

`ensure_cms_tables()` in `src/app.php` creates missing CMS tables with `CREATE TABLE IF NOT EXISTS`; it does not alter article IDs/schema:

- `article_tags`: per-article tags, not a global taxonomy.
- `article_meta`: SEO/social fields and per-story `narration_enabled` flag.
- `article_revisions`: previous article snapshots.
- `article_autosaves`: one autosave per article.
- `article_trash`: reversible soft-trash state and prior status/date.
- `article_views`: cumulative page-load views and last-viewed timestamp.
- `site_settings`: key/value site identity, Facebook, nav and Khabarkit fields.
- `site_advertisements`: added ad inventory table. It is created by `ensure_advertisements_table()` when the authenticated newsroom initializes. Columns: autoincrement ID, slot key, image URL, optional target URL, alt text, position, created time; indexed by slot/order. There is no expiry field.

The public page reads `site_advertisements` and returns an empty ad map if the table does not yet exist. Visit the owner-only Advertising tab once to initialize it before managing ads. Keep schema changes additive and document them; do not replace imported tables.

Per-article rows have foreign keys that cascade on permanent article deletion. Trash is reversible; owner-only purge permanently removes the story and associated CMS history/meta/tag/view rows.

## 6. Public website behavior and design

### Routes and content

- Homepage: breaking ticker, latest three stories, category explorer, category/category-pair cards and footer.
- Article: `/archives/{ID}`. Article page has category badges, headline/byline, hero image, sanitized story body, optional legacy audio element, optional Sakhiya reader, related text links, category explorer, category blocks, Khabarkit promo, Facebook card and the ad slots listed below.
- Category: `/category/{slug}` (historical category route is also handled by the router).
- Page: `/page/{slug}`.
- Search: `/?q=...`.
- Public article queries require `status='published'` and allow `published_at` null or not later than MySQL current time. Scheduled articles are stored as published with a future date and become visible through the query when due; no cron publisher is required.
- Category/search results are capped at 60. Dashboard/article list cap, revision and media limits are listed under newsroom.

### Current theme decisions

- Visual language: Nishkarsha navy/blue and red palette, pale blue/white surfaces, abstract circle accents, compact rounded cards and section-specific card layouts.
- Devanagari fonts use Mukta/Noto Sans Devanagari with DM Sans/system fallbacks for Latin. Poppins is not used for Nepali body/headings because of Nepali numeral/glyph coverage.
- Homepage is responsive with separate desktop/tablet/mobile layouts. The lead story uses a dark blue lower gradient and larger white headline; the next two leading stories use coordinated overlays. Category blocks use consistent story-card sizing within each block, compact spacing and blue backgrounds. Category labels remain the source category names; do not transliterate/translate them as part of design work.
- Article desktop is a two-column layout with main story on the left and a normal-flow, non-sticky, non-scrollable sidebar on the right. The main story is narrowed and page whitespace tightened. On mobile, article/sidebar stack vertically. Long body images scale to the article width with automatic height. Keep headings, paragraphs and lists responsive.
- Article `थप समाचार` sidebar list is text-only (no thumbnails/date) and uses non-overlapping bullets. The custom scrollbar is in `public/assets/scrollbar.css`.
- Header, breaking ticker, top-story cards, category blocks, article sections, footer and social/Khabarkit cards have been refined across multiple feedback rounds. Preserve those current styles; check all CSS files in the public stylesheet chain before overriding a rule because `site-art-direction.css` contains later cascade overrides.
- Daily quiz concept was removed from current public article markup/script. Old quiz CSS and JS files may remain in the tree, unused.

### Homepage and article advertising slots

The owner can manage all six placements in `/admin/?tab=ads`. Each is a fixed named slot, not a campaign scheduler:

| Slot key | Rendered position | Admin size guidance |
| --- | --- | ---: |
| `home_after_ticker` | Homepage immediately after the breaking ticker, before latest news. | 1200 × 90 px |
| `home_between_top` | Homepage after the first/lead story and before the remaining top stories. | 1200 × 90 px |
| `home_category_break` | Homepage between the first category pair and later category sections. | 1200 × 150 px |
| `article_sidebar_mid` | Article sidebar after `थप समाचार`, before Khabarkit. | 300 × 400 px; target roughly twice Khabarkit card height. |
| `article_sidebar_lower` | Article sidebar after Facebook card in the lower sidebar space. | 300 × 400 px |
| `article_after_explorer` | Article content below the blue category explorer and before article-category blocks. | 1200 × 450 px |

Recommendations are image-source sizes, not fixed browser pixel dimensions; the images scale down to the responsive slot width. Upload a matching aspect ratio to avoid cropping. Every slot accepts any number of ads. Each new item is appended by `position`; public render order is `position,id`, so items stack in the order added. The UI supports add/remove, image description, optional secure HTTPS destination, inline creative thumbnails, and existing media-library selection/upload. There are no expiry dates, impressions, campaigns, billing or reporting. Khabarkit stays a separate always-rendered permanent promo card, with URL/title/body editable from the same ad admin screen.

Public slots are emitted by `render_ad_slot()` in `src/app.php`, with responsive styling in `public/assets/ad-slots.css`. Empty slots render no blank area. Linked ads open a new tab with `rel="sponsored noopener noreferrer"`. The owner-only POST actions validate the slot and URLs and use CSRF. Ad image URLs may be local root paths or HTTPS; destination URLs must be HTTPS.

### Dates and metadata

Nepali date/time uses `nishkarsha_bs_parts()` and `nishkarsha_bs_label()`; timezone is `Asia/Kathmandu`. The calendar data covers B.S. 2000–2089; extend/verify it before going outside that range. SEO/social title/description are in `article_meta`, with title/excerpt defaults. Open Graph image comes from the featured image.

## 7. Sakhiya self-hosted article narration

Sakhiya-New v2b is integrated and self-hosted under `public/assets/sakhiya/`; this is not a remote API integration. It runs in a browser Web Worker using local JS, WASM and an INT8 ONNX model. There is no server TTS job, external service, API key, recorded narration file requirement or audio generation endpoint. Existing legacy `narration_url` audio can still be rendered by the separate audio element when present and narration is enabled.

- Every published story is enabled by default unless `article_meta.narration_enabled='0'`. The owner/editor toggles the single “Sakhiya narration” checkbox on the story. There are no two narration fields in the current editor.
- Reader JS/CSS is only included on an article when narration is enabled; it does not download the model on normal page open. It checks browser support (Web Worker, WebAssembly SIMD, regex lookbehind and AudioContext) before showing controls. Unsupported browsers/devices do not get the player.
- First listen downloads required files (the UI estimates about 14 MB) and caches the versioned engine, lexicon and model in Cache Storage as `sakhiya-v2b-{version}`. After caching it can work offline. The worker frees itself after roughly 90 seconds of inactivity.
- Player text comes from the article title and `p/h2/h3/h4/li/blockquote` elements inside `.article-body`. It skips media/tables and controls; text is read from DOM text, not raw HTML, so formatting tags such as `<strong>` are not spoken as literal markup. The first paragraph removes a Nepali place dateline ending in `/` (for example `दमक/` or `चुलाचुली/`). Byline date/time is outside the article body and is not narrated.
- Text is split into sentence segments for synthesis and highlighting, but the current player buffers the complete article audio before playback begins. This was specifically changed to avoid voice changes/jitter while listening. It adds a wait before playback, especially on first use/long articles; once it starts, the segments are scheduled gaplessly with pauses/breath handling. Do not describe it as streaming the first sentence immediately.
- Controls include play/pause, previous/next sentence/paragraph position, speed options, progress, close/floating player and Media Session support where available. The same v2b speaker setting is used throughout.
- Model/version updates: change the `data-ver` value in `public/index.php` deliberately to invalidate prior cached assets. Worker URL also includes the worker file modification value.

If the sound still changes, stutters after preparation, speaks the dateline, or literal tags appear, reproduce on the local article page and inspect `sakhiya-player.js`, `sakhiya-worker.js`, `engine/tts.js`, and the server body sanitizer. Do not restore chunked early playback without checking the owner’s “generate the whole story, then play” preference.

## 8. Newsroom CMS current behavior

Admin tabs include dashboard, stories, new/edit story, categories, media, trash, settings, navigation, advertising, profile, users, revisions and private preview. The admin is English-first with the existing Nishkarsha logo/colors and a dark-blue left rail. It is custom CMS UI, not WordPress Gutenberg.

### Story editor

- Headline and content are primary fields. Slug and excerpt are hidden/autogenerated; existing IDs/URLs are retained. Do not put a manual URL slug back in the main editor without a user request.
- Contenteditable toolbar supports paragraph/heading style, bold, italic, underline, bullet list, quote, left/right/justify, text color, link, table, image, video, undo/redo (exact currently visible set is in `public/admin/index.php`). Inline image/video insertion uses the media picker. Browser `execCommand` remains a compatibility limitation.
- The main editor has SEO/social title and description fields. The page header has Save Draft and Preview actions. The right-side Publish card has an Immediately/Scheduled segmented control and the Publish/Update button; date-time input appears only for scheduling. Do not add duplicate Save Draft/Preview buttons into that card.
- Categories use the original DB category names (no parallel English translation labels), a fast prefix search, All/Selected tabs, compact borderless rows and selected count. Do not add large gaps/separators or make a short list unnecessarily scroll.
- Featured image opens the library picker and previews the chosen item. Story details include a writable Reporter field, blank fallback `निष्कर्ष न्यूज`, and comma-separated tags. Reporter text is used for the story author/byline. The one narration checkbox enables/disables the Sakhiya listen UI; no manual narration URL/file input is shown in the editor.
- Autosave runs every 25 seconds and on visibility change. A new story may create a draft row on first autosave. Preview is private and simplified; it is not a shareable public preview token.
- Owner/editor may publish; reporters are restricted to drafts by server-side checks. Published story edits and category/trash permissions are role-controlled in POST handlers. Preserve server checks even if changing the UI.
- Revision history restores saved snapshots. Story delete means move to Trash; owner-only permanent purge is separate.

### Other CMS tabs and access

- **Dashboard:** published/draft/scheduled counts, recent work, cumulative top page-load views.
- **Stories:** title search/status, edit/view/revision links and bulk actions; list capped at 200.
- **Categories:** owner/editor can add/edit existing categories; category deletion/global taxonomy tools are not available.
- **Trash:** editor/owner restore; owner can permanently purge.
- **Settings:** owner manages site name/tagline and Facebook page URL.
- **Navigation:** owner selects categories via comma-separated slugs.
- **Advertising:** owner manages six image placements plus the permanent Khabarkit card.
- **Users:** owner adds/edits accounts, roles and active status; passwords are at least 12 characters. The owner cannot deactivate/demote itself through the form.
- **Profile:** logged-in admin can update name/email; password changes require current password and new password length 12+.
- Tags are stored per article in `article_tags`; no global tag create/merge UI.

### Security basics

Session strict mode, HTTP-only/SameSite=Lax cookies, Secure cookies when HTTPS, password hashing, CSRF tokens on state changes and POST logout are implemented. Keep media endpoints authenticated, MIME-sniffed and size-limited. Escape all output; story body must go through `safe_article_html()`. Use prepared statements. UI hiding is not authorization. Do not expose secrets from config.

## 9. Media library, search and WebP behavior

### Library/search

- The large “Select an image” dialog uses `public/admin/media-library.php`. It indexes full/original image entries from `public/uploads` and the legacy upload tree configured in `wordpress-source.php`.
- It hides `-WIDTHxHEIGHT` WebP derivative files where it can associate them with a base image. If no base file exists but variants are present, the index may expose the largest available variant as the representative image. It does not intentionally list every crop/size as a separate image.
- The JSON index is cached in `storage/media-library-index-v2.json` for up to seven days and invalidated when new CMS images are uploaded. It uses an authenticated endpoint and a private five-minute HTTP cache header.
- Search runs against the cached filename list in the browser, lowercases the query, and uses **prefix matching** (`startsWith`): searching `app` matches `apple...`, not `napple...`. Input debounce is 55 ms; the index is fetched once per editor page; grid rendering is in batches of 48; thumbnails are lazy/async. Avoid replacing this with a recursive disk scan per keystroke.
- In the story editor and ad manager, the library dialog can select an existing image or upload one. Ad manager also shows selected image previews and saved creatives.

### Newly uploaded images

1. Browser JS converts selected raster images to WebP using canvas quality **0.90** before upload (`convertToWebp()` in `newsroom.js`). The upload is limited to 20 MB for general media; the direct featured-image path is capped at 8 MB and expects browser-converted WebP. Video limit is 100 MB. Allowed audio/video formats are validated server-side.
2. Server stores the full-resolution WebP in `public/uploads/{random}.webp`.
3. There is no server-side derivative pipeline: the upload stores the full-resolution WebP only.
4. Public card and hero images use that original WebP path directly; there is no half-size variant lookup.
5. Media library can still hide any legacy `-WIDTHxHEIGHT` variants if present in the backup tree, but new uploads never create them.

### Existing WordPress uploads

`media_url()` maps legacy `.jpg/.jpeg/.png/.gif/.avif` suffixes under `/wp-content/uploads/` to the same relative `.webp` URL; `router.php` serves from the configured backup root with traversal checks and Apache has a corresponding rewrite. The owner requested no old-format fallback for converted legacy files. Therefore every referenced path needs the expected WebP file. Images use that mapped original WebP URL directly. Keep PHP router/Apache rewrites synchronized and do not delete originals or media directories without a full reference/availability audit.

## 10. Performance and known limits

- Public non-hero images commonly use `loading="lazy"` and `decoding="async"`; hero images get higher fetch priority. Compressed PHP output is enabled when zlib is available. `media_card_url()` delegates to `media_url()`.
- Article view counts increment by page load, not unique reader. Dashboard views are cumulative, without date ranges, referrer/user reporting or privacy analytics.
- Search/category public pages are capped at 60. Article list at 200, revisions at 100. Admin regular media listing shows up to 160 recent files in `public/uploads`; the editor picker uses its separate full original-image JSON index and lazy batch UI.
- Sakhiya intentionally downloads model assets only after the reader taps; first use can take time. Audio synthesis is client-side and waits to prepare the complete story before playback to reduce jitter; no server-side TTS accelerator is implemented.
- There has been no representative production load test or complete end-to-end authorization/media/browser verification during this update. Do not claim production readiness from visual refinements alone.
- Current host shell did not have `php` on PATH when this handoff was edited, so PHP `-l` could not be run in this session. `git diff --check` was clean for the ad-system edits. Re-run PHP/JS syntax and local DB/browser checks from the project’s XAMPP environment before a release.

## 11. Not implemented / do not imply support

- No deployment, DNS switch, CrazyHost file upload or live database replacement.
- No WordPress theme ZIP in the current delivery; the user set that work aside and requested the custom site instead.
- No automatic Facebook/social publishing or publishing queue.
- No page editor for imported `pages`.
- No global tag taxonomy manager.
- No ad expiry/scheduling, drag reorder, impression/click analytics, billing, campaign dashboard or ad network integration. Ad order is append order and remove is available.
- No Gutenberg-class block editor, robust HTML clipboard sanitizer, drag/drop, complete video iframe embed workflow, workflow approval queue or email notifications.
- No folder taxonomy, cropper, general bulk media deletion or migration batch converter inside the CMS.
- No supported quiz in the current page template; quiz scripts/styles may remain as unused files.
- No separate Sakhiya file upload or server synthesis endpoint; reader is self-hosted browser TTS.

## 12. Git, backup and deployment safety

- The repository is connected to the user’s GitHub remote, but do not push/commit/rebase/force-push just because work is complete. Push only when requested.
- Preserve the current uncommitted working tree. Do not run `git clean`, destructive checkout/reset, or overwrite user changes. Review `git status --short` and `git diff` first.
- Do not expose real configuration, upload private media, or include local backups in Git.
- The original WordPress SQL/media backup is a data source and may still be used at runtime for old images. The user requested backup cleanup in an earlier thread, but any proposed deletion still requires verifying it is unused by app routes, config, DB and ongoing processes; never infer “unused” from a filename alone.
- Do not replace the live site. For local work, use a copied database/filesystem when a destructive data operation is required.

## 13. Suggested onboarding checklist

1. Read this handoff and `README.md`, then inspect `src/app.php`, `schema.sql`, `public/router.php`, `public/index.php`, and the relevant admin action/view.
2. Check `git status --short` before editing; protect all pending work.
3. Determine whether the task targets the local custom portal or the live WordPress site. Default to local only.
4. For media/database work, inspect the DB references and configured upload root without printing secrets. Back up before bulk changes.
5. Keep IDs, categories, article bodies/paragraphs, legacy paths and image mappings unchanged unless explicitly instructed.
6. For tests or syntax checks, use XAMPP PHP explicitly if it is installed (`C:\xampp\php\php.exe -l <file>`), and `node --check <file.js>`. Never run destructive/import checks against the production DB.
7. Report exact files/features changed and what was actually verified. State when a check was unavailable; do not claim deployment or production verification unless it happened.

## 14. Handy local commands

```powershell
# Start the local migrated site
.\bin\run-migrated-site.ps1

# Create the first owner, only if required
$env:NISKARSHA_CONFIG = (Join-Path (Get-Location) 'config.migrated.php')
C:\xampp\php\php.exe bin\create-admin.php

# Syntax checks after edits
C:\xampp\php\php.exe -l public\admin\index.php
C:\xampp\php\php.exe -l public\index.php
node --check public\assets\newsroom.js
node --check public\assets\sakhiya\sakhiya-player.js
```
