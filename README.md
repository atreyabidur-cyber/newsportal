# Nishkarsha News

Custom PHP and MySQL news portal with a public-facing site and newsroom administration area. The application preserves legacy story IDs and `/archives/{ID}` links.

For current technical architecture, data-preservation rules, admin/media behavior, Sakhiya narration, advertisement placements, known gaps and safe onboarding, read [`AI_PROJECT_HANDOFF.md`](AI_PROJECT_HANDOFF.md) before making changes.

## Requirements

- PHP with PDO MySQL enabled
- MySQL or MariaDB
- A web server with `public/` as its document root

## Local setup

1. Create a MySQL database and import `schema.sql`.
2. Copy `config.example.php` to `config.php` and set the local database connection and base URL.
3. Serve the `public/` directory with your PHP web server.
4. Create an administrator using `bin/create-admin.php` from the project root.

Keep real configuration, database exports, uploaded media, and local backup files out of Git. The `.gitignore` excludes these by default.

## Project structure

- `public/` — public site, admin interface, and static assets
- `src/` — shared application code
- `bin/` — local setup and migration utilities
- `schema.sql` — application database schema
- `seed-categories.sql` — category seed data

## Sakhiya news reader ("यो समाचार सुन्नुहोस्")

Published stories have a listen button by default; editors can disable it for an individual story. It reads Nepali with the self-hosted **Sakhiya-New v2b** INT8 ONNX voice (24 kHz).

- **On the reader's device.** Synthesis runs in a Web Worker with a self-hosted `onnxruntime-web` (WASM). No server CPU, no API, no audio files to upload, no third-party CDN.
- **Never blocks the page.** The reader UI is loaded on enabled article pages, but model/engine downloads begin only after the visitor taps the listen button. It synthesizes the article sentence by sentence into buffers, then begins playback after the full story is ready. This adds initial wait time but avoids mid-playback voice changes/jitter; once started the sentences play continuously with pauses.
- **Low-end phones.** Single-threaded WASM, bounded look-ahead, the worker is freed after 90 s of inactivity, and browsers without WebAssembly SIMD / Web Workers simply do not see the button.
- **One-time download (~14 MB, ~13 MB compressed), then offline.** Engine, model and lexicon are stored in Cache Storage (`sakhiya-v2b-<ver>`). Bump `data-ver` in `public/index.php` to roll out a new model.
- **Steady voice.** Every sentence uses identical voice controls (`PITCH_SHIFT`, `PITCH_SCALE`), the same loudness and a fixed pause hierarchy (all in `sakhiya-worker.js`), so the voice does not drift through a long story. Worker-code fixes reach readers immediately (the worker URL carries a file-mtime `data-rev`) without re-downloading the voice.
- **Phone friendly controls.** Floating player, previous/next reading position, four speeds, progress, current paragraph highlighting, and lock-screen controls where the browser supports Media Session.
- **Editors:** the "Sakhiya narration" card in the story editor switches the button on/off per story (on by default).

Files: `public/assets/sakhiya/` (`sakhiya-player.js/.css`, `sakhiya-worker.js`, `engine/`, `model/v2b/`). The player reads article headline and story blocks, skips the first paragraph's Nepali dateline (such as `दमक/`), and reads DOM text rather than literal HTML tags. Web server notes: `.wasm`/`.onnx` MIME types and long cache headers are set in `public/.htaccess`.

## Advertisement placements

The owner-only Advertising tab (`/admin/?tab=ads`) manages six responsive image placements with inline thumbnails, media-library picker/upload, optional HTTPS click-through, alt text and remove action. The listed sizes are suggestions only: every image is fitted to its slot automatically, whatever its source size. Ads may be stacked in each slot; they display in the order added. No expiry or campaign fields are used. Khabarkit remains a separate permanent promo card with editable destination/headline/description.

| Public position | Suggested artwork |
| --- | ---: |
| Homepage below breaking ticker | 1200 × 90 px |
| Homepage between top stories | 1200 × 90 px |
| Homepage between category groups | 1200 × 150 px |
| Article sidebar below `थप समाचार` | 300 × 400 px |
| Article sidebar below Facebook | 300 × 400 px |
| Article page below category explorer | 1200 × 450 px |
