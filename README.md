<p align="center">
  <img src="docs/images/logo.png" alt="Roleprint" width="280">
</p>

<h3 align="center">Career profile and resume studio for ordinary PHP shared hosting</h3>

<p align="center">
  Enter your career history once, then build tailored, ATS-friendly resumes for every role and country.
</p>

<p align="center">
  <a href="https://github.com/mkamranr/roleprint-lamp/actions/workflows/ci.yml"><img src="https://github.com/mkamranr/roleprint-lamp/actions/workflows/ci.yml/badge.svg?branch=main" alt="CI"></a>
  <a href="https://github.com/mkamranr/roleprint-lamp/actions/workflows/release.yml"><img src="https://github.com/mkamranr/roleprint-lamp/actions/workflows/release.yml/badge.svg" alt="Release build"></a>
  <a href="https://github.com/mkamranr/roleprint-lamp/releases/latest"><img src="https://img.shields.io/github/v/release/mkamranr/roleprint-lamp?label=release&color=blue" alt="Latest release"></a>
  <a href="LICENSE"><img src="https://img.shields.io/github/license/mkamranr/roleprint-lamp?color=green" alt="License"></a>
  <br>
  <img src="https://img.shields.io/badge/PHP-8.2%20%7C%208.3%20%7C%208.4-777BB4?logo=php&logoColor=white" alt="PHP 8.2 | 8.3 | 8.4">
  <img src="https://img.shields.io/badge/MySQL%20%2F%20MariaDB-supported-4479A1?logo=mysql&logoColor=white" alt="MySQL / MariaDB">
  <img src="https://img.shields.io/badge/cPanel-ready-FF6C2C?logo=cpanel&logoColor=white" alt="cPanel ready">
  <a href="https://github.com/mkamranr/roleprint-lamp/commits/main"><img src="https://img.shields.io/github/last-commit/mkamranr/roleprint-lamp" alt="Last commit"></a>
</p>

<p align="center">
  <a href="#quick-start">Quick start</a> ·
  <a href="#features">Features</a> ·
  <a href="DEPLOYMENT.md">Deployment guide</a> ·
  <a href="RUNBOOK.md">Runbook</a> ·
  <a href="https://github.com/mkamranr/roleprint-lamp/releases/latest">Download</a>
</p>

---

![Roleprint dashboard](docs/images/dashboard.webp)

## Why Roleprint

- **Runs anywhere PHP runs.** No Node, Redis, queues, workers or SSH. Upload, run the web installer, done.
- **One profile, many resumes.** Your career history (your *Career DNA*) lives in one place; every resume is a tailored view of it.
- **Honest by design.** Job matching and tailoring only reorder and highlight what you already have. Nothing is invented.
- **Private by default.** Self-hosted, full data export, permanent account deletion, and resume content is never logged.
- **Updates itself, safely.** New releases appear in the Admin Console and install with one click: backup first, verified download, automatic rollback if anything fails.

## Contents

- [Features](#features)
- [Screenshots](#screenshots)
- [Requirements](#requirements)
- [Quick start](#quick-start)
- [Local development](#local-development)
- [Updating to the latest version](#updating-to-the-latest-version)
- [Configuration](#configuration)
- [Operations](#operations)
- [Troubleshooting](#troubleshooting)
- [Project structure](#project-structure)
- [Releases](#releases)
- [Documentation](#documentation)
- [License](#license)

## Features

| Area | What you get |
|---|---|
| **Career Profile** | Experience with achievement bullets, education, projects, skills with evidence links, certifications, languages, awards, volunteering and publications, plus a completeness score. |
| **Resume editor** | Live preview from the same renderer as the PDF, autosave with conflict detection, undo/redo, section ordering and visibility, accent colour, font and spacing controls. |
| **16 templates** | 11 single-column ATS-oriented designs and 5 visual layouts, each with an ATS-friendly alternative. |
| **Versions** | Automatic snapshots on every significant change, with compare, restore and origin tracking. |
| **Job Match Studio** | Explainable, rule-based matching. Each requirement is marked *supported*, *partial* or *gap*, with evidence from your profile. For gaps, *Do you have this experience?* lets you add what you've done, to your profile or to one tailored resume only. A tailored resume shows how much of the job it matches, and the figure updates as you edit. |
| **Country Lens** | Guidance for the US, UK, Canada, Australia, India; the Gulf (UAE, Saudi Arabia, Qatar, Kuwait, Bahrain, Oman); and Europe (Germany, Netherlands, France, Ireland, Spain, Italy, Switzerland, Sweden). Every suggestion has a reason, and you choose what to apply. |
| **Quality Lab** | Checks contact details, headings, dates, gaps, weak phrasing, unverifiable claims and layout risk, and can re-read an export to confirm it parses. |
| **Import** | DOCX, text-based PDF and TXT, with a confidence level per field. Nothing is saved until you confirm. |
| **Export** | PDF, DOCX, plain text and JSON. |
| **Application tracker** | Kanban board recording which resume version went where. Drag a card to change its stage; moving it to *Applied* asks for the date. |
| **AI assistance** *(optional)* | Anthropic or any OpenAI-compatible endpoint. Suggests wording, drafts cover letters and interview questions, and writes job-match achievements from your own profile in the style of that role's existing bullets. Users preview exactly what is sent, contact details are never sent, invented facts are discarded, and daily quotas plus a global switch keep it under control. |
| **Administration** | One-time web installer, [one-click updates](#updating-to-the-latest-version), one-click backup and restore, maintenance mode, error-log viewer, health endpoint, host diagnostics, user admin and audit log. |

## Screenshots

| Resume editor with live preview | Template gallery |
|---|---|
| ![Resume editor](docs/images/editor.webp) | ![Templates](docs/images/templates.webp) |

<p align="center"><img src="docs/images/summit-atlas.webp" alt="Summit and Atlas templates"></p>

## Requirements

| Component | Requirement |
|---|---|
| PHP | 8.2 or newer (8.3 recommended) |
| Database | MySQL 5.7+ or MariaDB 10.3+ (SQLite for local development) |
| PHP extensions | `pdo_mysql`, `mbstring`, `fileinfo`, `openssl`, `zip`, `dom`, `xml`, `xmlwriter`, `simplexml`, `iconv`, `gd` (recommended), `curl` (for AI and one-click updates) |
| PHP settings | `memory_limit=256M`, `upload_max_filesize=8M`, `post_max_size=10M`, `max_execution_time=60` |
| Web server | Apache or LiteSpeed with `.htaccess` (standard on cPanel); Nginx with a normal PHP front-controller setup |
| Disk | About 120 MB, plus space for uploads and backups |

Production PHP libraries are already bundled in `vendor/`, so the server needs **no Composer and no SSH**.

## Quick start

Deploying to cPanel shared hosting takes about 20 minutes. The summary is below; **[DEPLOYMENT.md](DEPLOYMENT.md)** has the full walkthrough.

> In the examples, `USER` is your cPanel username and `roleprint.example.com` is your subdomain.

1. **Configure PHP.** In *Select PHP Version*, choose a numbered PHP 8.2 or 8.3, enable the extensions above and apply the PHP settings.
2. **Upload.** Download `roleprint-<version>.zip` from the [latest release](https://github.com/mkamranr/roleprint-lamp/releases/latest), upload it to `/home/USER` (**not** `public_html`) and extract it to get `/home/USER/roleprint`. Enable *Show Hidden Files* so the `.htaccess` files are visible.
3. **Create the subdomain** with its document root set to **`roleprint/public`**. Only `public/` is web-accessible, which keeps code, `.env` and uploads private.
4. **Enable HTTPS** with *SSL/TLS Status → Run AutoSSL*.
5. **Create a MySQL database and user**, and grant the user *ALL PRIVILEGES* on the database.
6. **Run the installer.** Open your site, fix anything the checks flag, paste the setup code from `storage/install-code.txt`, enter the database and admin details, and click *Install Roleprint*.
7. **Verify.** In *Admin Console → Diagnostics*, run *Test PDF & DOCX generation*. Confirm that `https://roleprint.example.com/.env` returns *Not found*.
8. **Configure email** in `.env` (see [Configuration](#configuration)) and use *Diagnostics → Send test email*.
9. **Add the daily cron job** (*Cron Jobs → Once Per Day*). It makes the daily backup, cleans up expired files and checks for new releases:
   ```bash
   /usr/local/bin/php /home/USER/roleprint/cron/run.php >/dev/null 2>&1
   ```
10. **Go live.** Set `OPERATOR_NAME`, `SUPPORT_EMAIL`, `LEGAL_JURISDICTION` and `HOSTING_LOCATION`, keep a private copy of `.env`, and work through the [go-live checklist](DEPLOYMENT.md#go-live-checklist).

## Local development

You need PHP 8.2+ with the extensions above and [Composer](https://getcomposer.org/).

```bash
git clone https://github.com/mkamranr/roleprint-lamp.git
cd roleprint-lamp
cp .env.example .env
```

Edit `.env` and set:

```dotenv
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000
DB_DRIVER=sqlite
DB_DATABASE=storage/roleprint.sqlite
```

Then create the key, database and a demo administrator, and start the server:

```bash
php bin/console key:generate
php bin/console migrate
php bin/console seed:demo
php bin/console user:admin demo@roleprint.test
php -S 127.0.0.1:8000 -t public public/index.php
```

Open <http://127.0.0.1:8000> and sign in as `demo@roleprint.test` / `demo-password-123`.

### Running the tests

```bash
composer install
vendor/bin/phpunit
```

The same suite runs in [GitHub Actions](https://github.com/mkamranr/roleprint-lamp/actions/workflows/ci.yml) on PHP 8.2, 8.3 and 8.4 for every push and pull request.

### Console commands

| Command | Purpose |
|---|---|
| `php bin/console migrate` | Create or update database tables |
| `php bin/console key:generate` | Write a new `APP_KEY` to `.env` (before installing only) |
| `php bin/console seed:demo` | Create the demo user with a sample profile |
| `php bin/console user:admin EMAIL` | Grant administrator rights to a user |
| `php bin/console cleanup` | Run the daily cleanup and backup manually |
| `php bin/console backup:create` | Write a backup to `storage/backups` |
| `php bin/console backup:restore FILE --force` | Replace all data with a backup (a safety backup is taken first) |

## Configuration

All settings live in `.env`. The installer generates it, and [`.env.example`](.env.example) documents every option. The most common ones:

| Setting | Description |
|---|---|
| `APP_URL` | Site address, including `https://` |
| `APP_KEY` | Encryption key. **Never change it after installing**, because saved AI keys depend on it. |
| `MAIL_*` | Outgoing email. `MAIL_DRIVER=log` writes mail to `storage/logs/mail.log` instead of sending it. |
| `REGISTRATION_OPEN` | `false` disables new sign-ups (useful for private pilots) |
| `REQUIRE_EMAIL_VERIFICATION` | `true` requires new users to confirm their email address |
| `UPLOAD_MAX_BYTES` | Maximum import file size in bytes (default 5 MB) |
| `BACKUP_KEEP`, `BACKUP_PASSWORD` | Number of daily backups to keep, and an optional encryption password |
| `OPERATOR_NAME`, `SUPPORT_EMAIL`, `LEGAL_JURISDICTION`, `HOSTING_LOCATION` | Details shown on the legal and help pages |
| `AI_ENABLED`, `AI_DAILY_LIMIT` | Global AI switch and per-user daily request limit |
| `UPDATES_ENABLED`, `UPDATE_REPO` | One-click updates (on by default) and the GitHub repository releases come from |

<details>
<summary><strong>Example SMTP configuration (cPanel mailbox)</strong></summary>

```dotenv
MAIL_DRIVER=smtp
MAIL_HOST=roleprint.example.com
MAIL_PORT=465
MAIL_ENCRYPTION=ssl
MAIL_USERNAME=info@roleprint.example.com
MAIL_PASSWORD="your-mailbox-password"
MAIL_FROM_ADDRESS=info@roleprint.example.com
MAIL_FROM_NAME=Roleprint
```

- Use the outgoing server shown on cPanel's *Connect Devices* page.
- Port `587` needs `MAIL_ENCRYPTION=tls`.
- If mail lands in spam, repair SPF and DKIM in *Email Deliverability*.

</details>

`.env` is never committed and never included in release bundles.

## Updating to the latest version

An update replaces only the application code. Your settings, database, uploads and backups are kept, and database updates only add what the new version needs; they never drop or reset existing data.

### One-click update (recommended)

Roleprint checks GitHub for new releases every day (via the cron job) and whenever you open *Admin → Updates*. When a newer version is available, administrators see a notice at the top of every page.

1. Open **Admin → Updates** and read the release notes.
2. Click **Update now** and keep the page open. A progress bar shows each step, and the page reloads with the result when it finishes, usually within a minute.

Behind the scenes, Roleprint:

1. **backs up** the database and uploaded files (listed as *Before update* in *Admin → Backups*);
2. **downloads** the release from GitHub and verifies it against the published SHA-256 checksum;
3. **replaces the program files**, with the site in maintenance mode for only a few seconds. `.env` and everything in `storage/` are never touched;
4. **updates the database** and turns maintenance mode off again.

Each step runs as its own short request, so updates don't hit hosting time limits. If something goes wrong:

- a failure before the files are replaced leaves the site exactly as it was;
- a failure afterwards puts the previous version back automatically, and restores the pre-update backup if the database had already changed;
- for 7 days after an update, **Undo update** on the same page returns to the previous version.

**Requirements:** PHP must be able to write to the `roleprint` folder (the normal cPanel setup), the `zip` and `curl` extensions must be enabled, and the server must be able to reach `github.com` over HTTPS. The Updates page checks all of this and explains anything that's missing. One-click updates aren't used for Git installs or the fallback layout; update those as described below. To turn the feature off, set `UPDATES_ENABLED=false`.

### Manual update (release zip)

Use this if one-click updates aren't available on your host. These items hold your data and must be carried across:

| Keep | What it holds |
| --- | --- |
| `.env` | Settings, database credentials and `APP_KEY` (saved AI keys can't be decrypted without the same key) |
| `storage/installed.lock` | Marks the site as installed, so the installer stays locked |
| `storage/private/` | Uploaded files |
| `storage/backups/` | Your backups |
| `storage/roleprint.sqlite` | The database, **only** if you use SQLite (`DB_DRIVER=sqlite`). With MySQL the data stays in the database and isn't touched by the file swap. |

1. **Back up.** In *Admin → Backups*, click *Create backup now* and **download** it. Keep a copy of `.env` too, since backups don't include it.
2. **Turn on maintenance mode** in *Admin → Overview*.
3. **Extract the new version next to the old one.** Download `roleprint-<version>.zip` from the [latest release](https://github.com/mkamranr/roleprint-lamp/releases/latest), upload it to `/home/USER`, and extract it into `/home/USER/update`. This gives you `/home/USER/update/roleprint`. Don't extract over the live folder.
4. **Copy your data across.** Copy each item in the table above from `/home/USER/roleprint` into `/home/USER/update/roleprint`. Enable *Show Hidden Files* to see `.env`.
5. **Swap the folders.** Rename `/home/USER/roleprint` to `roleprint-old`, then move `/home/USER/update/roleprint` to `/home/USER/roleprint`. The subdomain still points at `roleprint/public`, so nothing else changes.
6. **Open the site.** The first page load makes a backup and applies any database changes automatically. (*Admin → Diagnostics → Run database update* remains available if you prefer to run it yourself.)
7. **Check it.** Run *Test PDF & DOCX generation* in *Diagnostics*, open a resume and export a PDF.
8. **Turn off maintenance mode.** Once you're happy, delete `roleprint-old` and the empty `update` folder.

To undo a manual update, rename the folders back. If the database was updated, also restore the backup from step 1. See [RUNBOOK.md → Rolling back](RUNBOOK.md#rolling-back).

### With SSH or a git checkout

```bash
cd /home/USER/roleprint
php bin/console backup:create          # safety backup in storage/backups
cp .env ~/roleprint.env.bak            # backups don't include .env
git pull                                # or: git fetch --tags && git checkout vX.Y.Z
php bin/console migrate                 # applies only new migrations
```

`git pull` leaves `.env`, the SQLite database, uploads and backups alone because git ignores them. Production dependencies are committed in `vendor/`, so you don't need to run Composer. To roll back, check out the previous tag and, if `migrate` applied anything, restore the backup with `php bin/console backup:restore FILE --force`.

## Operations

- **Backups.** *Admin Console → Backups* creates, downloads and restores backups, and the cron job takes one daily. Keep important backups off the server.
- **Updates.** *Admin → Updates → Update now* installs new releases with a backup and automatic rollback. Manual steps: [Updating to the latest version](#updating-to-the-latest-version) and [DEPLOYMENT.md → Updating](DEPLOYMENT.md#updating-to-a-new-version).
- **Hotfixes.** Upload only the changed files over the existing ones. Any database changes are applied automatically on the next page load.
- **Incidents, restore and rollback.** See [RUNBOOK.md](RUNBOOK.md).

## Troubleshooting

| Symptom | Fix |
|---|---|
| Installer flags `mbstring`, `zip`, `dom` or similar | Enable them in *Select PHP Version → Extensions*. "Native" PHP can't be changed, so pick a numbered version. |
| URL contains `/public/`, or a file listing appears | The subdomain document root isn't `roleprint/public`. |
| 500 error right after uploading | PHP is older than 8.2. |
| "Could not connect to the database" | Use the full prefixed names (`USER_…`) and grant the user ALL PRIVILEGES. |
| Folder is named `roleprint-main` after a GitHub download | Rename it to `roleprint`, or point the document root at its `public` folder. |
| PDF export fails or is blank | Raise `memory_limit` to 256M. |
| *Admin → Updates* says the server can't update itself | Follow the reason shown: usually folder permissions (folders `755`, files `644`, owned by your cPanel user) or a missing `zip`/`curl` extension. Otherwise use the [manual update](#manual-update-release-zip). |
| *Admin → Updates* can't reach GitHub | The host must allow outbound HTTPS to `github.com`. Check again later, or update manually. |
| Emails don't arrive | Check `MAIL_DRIVER=smtp`, the port/encryption pair (465 + `ssl` or 587 + `tls`) and *Admin Console → Error log*. |
| Anything else | Check `storage/logs/php-error.log` and [DEPLOYMENT.md → Troubleshooting](DEPLOYMENT.md#troubleshooting). |

## Project structure

```text
app/
├── Core/        Router, kernel, request/response, database, session, auth, CSRF, validation, mailer
├── Modules/     Feature controllers (Auth, Profile, Resume, JobMatch, Import, CountryRules, Admin, …)
└── Services/    Resume builder and renderer, exporter, job matcher, parser, quality checker, AI, backups
bin/             Console and release script
config/          Configuration read from .env
cron/            Daily maintenance entry point
database/        Migrations (MySQL and SQLite)
docs/            Architecture plan, design reference and images
public/          Web root: front controller, installer and assets
resources/       Views, resume templates, country packs, skills and writing data
routes/          URL routes
storage/         Sessions, logs, cache, private uploads and backups (never web-accessible)
tests/           PHPUnit unit and feature tests
vendor/          Bundled production dependencies
```

## Releases

Every [GitHub release](https://github.com/mkamranr/roleprint-lamp/releases) includes a ready-to-upload bundle, `roleprint-<version>.zip`, and a `SHA256SUMS.txt` file. The bundle is built and tested by the [Release workflow](.github/workflows/release.yml).

To build a bundle yourself (requires Composer):

```bash
bin/make-release.sh
```

This writes `dist/roleprint-<version>.zip` with the full source and production dependencies. It never contains `.env`, databases, sessions, logs, uploads or backups.

## Documentation

| Document | Covers |
|---|---|
| [DEPLOYMENT.md](DEPLOYMENT.md) | Step-by-step cPanel deployment, upgrades and troubleshooting |
| [RUNBOOK.md](RUNBOOK.md) | Backups, restore, releases, rollback and incident handling |
| [docs/PLAN.md](docs/PLAN.md) | Architecture decisions and feature scope |

The app itself also has a Help page, a privacy policy and terms.

## License

Roleprint is licensed under the [Apache License 2.0](LICENSE).

Bundled libraries in `vendor/` keep their own licenses (MIT, Apache-2.0 and LGPL); see each package folder. The Inter and Source Serif 4 fonts in `public/assets/fonts/` are under the SIL Open Font License.
