<p align="center">
  <img src="docs/images/logo.png" alt="Roleprint — Your career. Your story. Your next move." width="300">
</p>

<p align="center">
  <strong>Career profile and resume studio for ordinary PHP shared hosting.</strong><br>
  Enter your career history once, then build tailored, ATS-friendly resumes for every role and country.
</p>

<p align="center">
  PHP 8.2+ · MySQL / MariaDB · No Node, Redis, queues or SSH needed · Version 0.5.0
</p>

---

![Roleprint dashboard](docs/images/dashboard.webp)

## Contents

- [What it does](#what-it-does)
- [Screenshots](#screenshots)
- [Requirements](#requirements)
- [Deploy to shared hosting (cPanel)](#deploy-to-shared-hosting-cpanel)
- [Run it on your computer](#run-it-on-your-computer)
- [Configuration](#configuration)
- [Updating, backups and operations](#updating-backups-and-operations)
- [Troubleshooting](#troubleshooting)
- [Project layout](#project-layout)
- [Building a release zip](#building-a-release-zip)
- [Documentation](#documentation)

## What it does

You enter your career history once (your **Career DNA**). Then you create as many tailored resume versions as you need. Each version keeps a full history, can be adapted for different countries, can be matched against job descriptions, and exports to PDF and Word files that applicant tracking systems (ATS) can read.

- **Career Profile**: experience with achievement bullets, education, projects, skills with evidence links, certifications, languages, awards, volunteering and publications. Shows how complete your profile is and what is missing.
- **Resume editor**:
  - live preview drawn by the same renderer as the PDF;
  - autosave with conflict detection, plus undo and redo;
  - section ordering and visibility;
  - accent colour, font and spacing controls.
- **16 templates**: 11 single-column ATS-oriented designs and 5 visual layouts. Every visual layout offers an ATS-friendly alternative for online forms.
- **Versions**: a snapshot is kept for every significant change. You can compare and restore versions, and each one records where it came from.
- **Job Match Studio**: rule-based and explainable. Each job requirement is marked *supported*, *partial* or *gap*, with the evidence from your profile. Tailoring only reorders and highlights what you already have; it never invents skills.
- **Country Lens**: guidance for the US, UK, Canada, UAE, Germany, Netherlands, Australia, India and Saudi Arabia. Every suggested change comes with a reason, and you choose which to apply.
- **Quality Lab**: checks contact details, headings, dates, gaps, weak phrasing, unverifiable claims and layout risk. It can re-read an exported file to confirm that an ATS can parse it.
- **Import**: reads DOCX, text-based PDF and TXT resumes. Each extracted field shows a confidence level, and nothing is saved until you confirm it.
- **Exports**: PDF, DOCX, plain text and JSON.
- **Application tracker**: a kanban board that records which resume version you sent where.
- **Optional AI assistance**: works with Anthropic (Claude) or any OpenAI-compatible endpoint.
  - **What it can do:** suggest wording for bullets and summaries, draft cover letters, list likely interview questions, and suggest tailoring and country-specific wording.
  - **What is sent:** users see exactly what will be sent before it goes, and contact details are never sent.
  - **Safeguards:** suggestions that add facts not in the profile are discarded. There are daily quotas and a global off switch.
- **Operations**:
  - a one-time web installer, one-click backups and restore, and maintenance mode;
  - an error-log viewer, a health endpoint and host diagnostics;
  - user administration and an audit log.
- **Privacy**: full data export and permanent account deletion. Uploads are deleted automatically after 30 days, and resume content is never written to logs.

## Screenshots

| Resume editor with live preview | Template gallery |
|---|---|
| ![Resume editor](docs/images/editor.webp) | ![Templates](docs/images/templates.webp) |

New in 0.5.0, the **Summit** and **Atlas** templates:

![Summit and Atlas templates](docs/images/summit-atlas.webp)

## Requirements

| | Needed |
|---|---|
| PHP | **8.2 or newer** (8.3 recommended) |
| Database | **MySQL 5.7+ or MariaDB 10.3+**. SQLite works for local development. |
| PHP extensions | `pdo_mysql`, `mbstring`, `fileinfo`, `openssl`, `zip`, `dom`, `xml`, `xmlwriter`, `simplexml`, `iconv`, `gd` (recommended), `curl` (needed for AI) |
| PHP settings | `memory_limit` 256M, `upload_max_filesize` 8M, `post_max_size` 10M, `max_execution_time` 60 |
| Web server | Apache or LiteSpeed with `.htaccess` (standard on cPanel). Nginx works with a normal PHP front-controller setup. |
| Disk | About 120 MB for the app, plus room for uploads and backups |

All PHP libraries are already included in `vendor/`, so you **do not need Composer or SSH** on the server.

## Deploy to shared hosting (cPanel)

These are the short steps. The full guide with screenshots-level detail and troubleshooting is **[DEPLOYMENT.md](DEPLOYMENT.md)**. Allow about 20 minutes. Below, `USER` is your cPanel username and `roleprint.example.com` is your subdomain.

### 1. Set PHP

In cPanel, open **Select PHP Version** (or **MultiPHP Manager**):

1. Choose **PHP 8.2 or 8.3**. If your host offers a "native" version, pick a numbered one instead, because extensions can only be changed on those.
2. Under **Extensions**, tick every extension in the table above.
3. Under **Options**, set the four PHP settings from the table.

### 2. Upload the files

- **From the release zip:** in **File Manager**, open your home folder `/home/USER` (**not** `public_html`). Upload `roleprint-0.5.0.zip`, right-click it and choose **Extract**. You now have `/home/USER/roleprint`.
- **From GitHub:** use **Code → Download ZIP**, upload and extract it the same way. Then **rename** the extracted folder (for example `roleprint-main`) to `roleprint`.
- **With Git:** use cPanel's **Git™ Version Control** to clone the repository into `/home/USER/roleprint`.

Turn on **Settings → Show Hidden Files** in File Manager. The `.htaccess` files must be there.

### 3. Create the subdomain

Open **Domains** and create `roleprint.example.com`:

1. Untick "Share document root".
2. Set the **document root to `roleprint/public`**. This is the most important step: only `public/` is reachable from the web, so your code, `.env` and uploads stay private.

If you see `/public/` in your site's address later, the document root is wrong.

### 4. Turn on HTTPS

Open **SSL/TLS Status** and click **Run AutoSSL**. Wait for the padlock before you continue.

### 5. Create the database

Open **MySQL® Databases**:

1. Create a database, for example `USER_roleprint`.
2. Create a user with a strong password, for example `USER_rpuser`.
3. Add the user to the database with **ALL PRIVILEGES**.

### 6. Run the installer

1. Visit `https://roleprint.example.com`. You are sent to the installer, which checks your server. Fix anything marked ❌ (usually step 1) and reload.
2. Open `/home/USER/roleprint/storage/install-code.txt` in File Manager and copy the setup code. It proves you own the hosting account.
3. Fill in the form: the setup code, your site address, the database details from step 5, and your administrator name, email and password. Then click **Install Roleprint**.

The installer writes `.env` with fresh secret keys, creates the tables and your admin account, and then locks itself.

### 7. Check it works

1. Sign in, then open **Admin Console → Diagnostics** and click **Test PDF & DOCX generation**. Every row should say OK.
2. Open `https://roleprint.example.com/.env` in your browser. It must show **Not found**.

### 8. Set up email

Create a mailbox in cPanel **Email Accounts**. Then edit `roleprint/.env` and set:

```
MAIL_DRIVER=smtp
MAIL_HOST=roleprint.example.com
MAIL_PORT=465
MAIL_ENCRYPTION=ssl
MAIL_USERNAME=info@roleprint.example.com
MAIL_PASSWORD="your-mailbox-password"
MAIL_FROM_ADDRESS=info@roleprint.example.com
MAIL_FROM_NAME=Roleprint
```

- Use the "Outgoing Server" that cPanel's **Connect Devices** page shows, with its SSL/TLS port.
- Port 587 needs `MAIL_ENCRYPTION=tls` instead of `ssl`.
- Test it with **Admin Console → Diagnostics → Send test email**.
- If emails land in spam, open cPanel **Email Deliverability** and repair SPF and DKIM.

### 9. Add the daily cron job

In cPanel **Cron Jobs**, choose **Once Per Day** and use:

```
/usr/local/bin/php /home/USER/roleprint/cron/run.php >/dev/null 2>&1
```

It makes the daily backup and cleans up expired files. **Admin Console → Diagnostics** shows the exact command for your server.

### 10. Before you go live

- Fill in `OPERATOR_NAME`, `SUPPORT_EMAIL`, `LEGAL_JURISDICTION` and `HOSTING_LOCATION` in `.env`. These appear on the privacy, terms and help pages. Have those pages reviewed for where you operate.
- **Download a copy of `.env`** and keep it somewhere safe and private. It holds `APP_KEY`.
- Optional: set up AI in **Admin Console → AI** (choose a provider, paste an API key, save).

The full checklist is in [DEPLOYMENT.md → Go-live checklist](DEPLOYMENT.md#go-live-checklist).

## Run it on your computer

You need PHP 8.2+ with the extensions above, plus [Composer](https://getcomposer.org/) to add the test tools.

```bash
cp .env.example .env
```

In `.env`, set `DB_DRIVER=sqlite`, `DB_DATABASE=storage/roleprint.sqlite`, `APP_URL=http://127.0.0.1:8000`, `APP_ENV=local` and `APP_DEBUG=true`. Then create the key, the database and a demo account:

```bash
php bin/console key:generate
```

```bash
php bin/console migrate
```

```bash
php bin/console seed:demo
```

```bash
php bin/console user:admin demo@roleprint.test
```

```bash
php -S 127.0.0.1:8000 -t public public/index.php
```

Open http://127.0.0.1:8000 and sign in with `demo@roleprint.test` / `demo-password-123`. The last console command makes the demo account an administrator.

To run the tests, first add the development packages:

```bash
composer install
```

```bash
vendor/bin/phpunit
```

Other console commands:

| Command | What it does |
|---|---|
| `php bin/console migrate` | Create or update database tables |
| `php bin/console key:generate` | Write a new `APP_KEY` to `.env` (only before installing) |
| `php bin/console seed:demo` | Create the demo user with a sample profile |
| `php bin/console user:admin EMAIL` | Make a user an administrator |
| `php bin/console cleanup` | Run the daily cleanup and backup by hand |
| `php bin/console backup:create` | Write a backup to `storage/backups` |
| `php bin/console backup:restore FILE --force` | Replace all data with a backup (a safety backup is made first) |

## Configuration

All settings live in `.env`. The installer creates it; [`.env.example`](.env.example) lists every option with comments. The ones you are most likely to change:

| Setting | Meaning |
|---|---|
| `APP_URL` | Your site address, with `https://` |
| `APP_KEY` | Encryption key. **Never change it after installing**: saved AI keys depend on it. |
| `MAIL_*` | Outgoing email (see step 8). `MAIL_DRIVER=log` only writes emails to `storage/logs/mail.log`. |
| `REGISTRATION_OPEN` | `false` stops new sign-ups, for example during a private pilot |
| `REQUIRE_EMAIL_VERIFICATION` | `true` makes new users confirm their email (needs working email) |
| `UPLOAD_MAX_BYTES` | Largest import file in bytes (default 5 MB) |
| `BACKUP_KEEP`, `BACKUP_PASSWORD` | How many daily backups to keep; a password to encrypt them |
| `OPERATOR_NAME`, `SUPPORT_EMAIL`, `LEGAL_JURISDICTION`, `HOSTING_LOCATION` | Your details on the legal and help pages |
| `AI_ENABLED`, `AI_DAILY_LIMIT` | Global AI switch and the daily request limit per user |

`.env` is never committed to Git and never included in release zips.

## Updating, backups and operations

- **Backups**: **Admin Console → Backups** creates, downloads and restores backups. The cron job makes one every day. Download important backups and keep them off the server.
- **Updating to a new version**:
  1. Make a backup and turn on maintenance mode.
  2. Extract the new version beside the old one.
  3. Copy `.env`, `storage/installed.lock`, `storage/private` and `storage/backups` across.
  4. Swap the folders, then click **Run database update** in **Admin Console → Diagnostics**.

  The detailed steps are in [DEPLOYMENT.md → Updating](DEPLOYMENT.md#updating-to-a-new-version).
- **Small fixes**: a hotfix can be applied by uploading only the changed files over the old ones.
- **Day-to-day operations**: [RUNBOOK.md](RUNBOOK.md) covers restore, rollback, incidents and the restore test.

## Troubleshooting

| Problem | Fix |
|---|---|
| Installer shows ❌ for `mbstring`, `zip`, `dom` and similar | Turn the extensions on in **Select PHP Version → Extensions**. On "native" PHP they cannot be changed, so pick a numbered version. |
| The address contains `/public/`, or you see a file listing | The subdomain's document root is not `roleprint/public` (step 3). |
| "500 Internal Server Error" straight after uploading | PHP is older than 8.2 (step 1). |
| "Could not connect to the database" | Use the full prefixed names (`USER_...`) and add the user to the database with ALL PRIVILEGES. |
| Folder name is `roleprint-main` after a GitHub download | Rename it to `roleprint`, or point the document root at that folder's `public`. |
| PDF export fails or is blank | Raise `memory_limit` to 256M. |
| Emails do not arrive | Check `MAIL_DRIVER=smtp`, the port/encryption pair (465 + `ssl` or 587 + `tls`), and **Admin Console → Error log**. |
| Anything else | See `storage/logs/php-error.log` or **Admin Console → Error log**, then [DEPLOYMENT.md → Troubleshooting](DEPLOYMENT.md#troubleshooting). |

## Project layout

```
app/Core          framework: router, kernel, request/response, database, session, auth, CSRF, validation, mailer
app/Modules       controllers by feature (Auth, Profile, Resume, JobMatch, Import, CountryRules, Admin, …)
app/Services      domain logic: resume builder and renderer, exporter, job matcher, parser, quality checker, AI, backups
bin/              console and the release script
config/           configuration read from .env
cron/             daily maintenance script
database/         migrations (MySQL and SQLite)
docs/             plan, design reference and README images
public/           web root: front controller, installer, CSS, JS, fonts, images
resources/        views, resume templates (HTML + CSS), country packs, skills and writing data
routes/           URL routes
storage/          sessions, logs, cache, private uploads, backups (never reachable from the web)
tests/            PHPUnit tests
vendor/           PHP libraries (production only), so the server needs no Composer
```

## Building a release zip

```bash
bin/make-release.sh
```

This writes `dist/roleprint-<version>.zip`. The zip contains the full source, tests and docs, plus production libraries in `vendor/`. It never contains `.env`, databases, sessions, logs, uploads or backups. Building it requires Composer.

## Documentation

- [DEPLOYMENT.md](DEPLOYMENT.md): full step-by-step cPanel deployment, updating and troubleshooting
- [RUNBOOK.md](RUNBOOK.md): backups, restore, releases, rollback and incidents
- [docs/PLAN.md](docs/PLAN.md): architecture decisions and what is built
- In the app: the **Help** page, plus the privacy policy and terms

## License

Roleprint is released under the license in the [LICENSE](LICENSE) file at the root of this repository. Read it before you use, copy, modify or distribute the code.

The libraries in vendor/ keep their own licenses (MIT, Apache-2.0 and LGPL), which you'll find inside each package's folder. The Inter and Source Serif 4 fonts in public/assets/fonts/ are under the SIL Open Font License.
