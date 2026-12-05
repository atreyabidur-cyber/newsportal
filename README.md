# Nishkarsha News

Custom PHP and MySQL news portal with a public-facing site and newsroom administration area. The application preserves legacy story IDs and `/archives/{ID}` links.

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

Every published story has a listen button that reads the story aloud in Nepali with **Sakhiya-New v2b** (9.7M-parameter INT8 ONNX voice, 24 kHz).

- **On the reader's device.** Synthesis runs in a Web Worker with a self-hosted `onnxruntime-web` (WASM). No server CPU, no API, no audio files to upload, no third-party CDN.
- **Never blocks the page.** Nothing loads until the button is tapped (the page only adds ~20 KB of JS/CSS). The first sentence streams as soon as it is ready; the rest is synthesised ~16 s ahead and played gaplessly.
- **Low-end phones.** Single-threaded WASM, bounded look-ahead, the worker is freed after 90 s of inactivity, and browsers without WebAssembly SIMD / Web Workers simply do not see the button.
- **One-time download (~14 MB, ~13 MB compressed), then offline.** Engine, model and lexicon are stored in Cache Storage (`sakhiya-v2b-<ver>`). Bump `data-ver` in `public/index.php` to roll out a new model.
- **Steady voice.** Every sentence uses identical voice controls (`PITCH_SHIFT`, `PITCH_SCALE`), the same loudness and a fixed pause hierarchy (all in `sakhiya-worker.js`), so the voice does not drift through a long story. Worker-code fixes reach readers immediately (the worker URL carries a file-mtime `data-rev`) without re-downloading the voice.
- **Phone friendly controls.** Floating player, previous/next paragraph, 4 speeds, tap-to-seek, current paragraph highlighted and followed, lock-screen controls (Media Session).
- **Editors:** the "Sakhiya narration" card in the story editor switches the button on/off per story (on by default).

Files: `public/assets/sakhiya/` (`sakhiya-player.js/.css`, `sakhiya-worker.js`, `engine/`, `model/v2b/`). Web server notes: `.wasm`/`.onnx` MIME types and long cache headers are set in `public/.htaccess`.
