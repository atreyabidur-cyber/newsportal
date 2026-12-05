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
