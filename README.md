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
</p>

<p align="center">
  <a href="#quick-start">Quick start</a> ·
  <a href="#features">Features</a> ·
  <a href="#documentation">Documentation</a> ·
  <a href="https://github.com/mkamranr/roleprint-lamp/releases/latest">Download</a>
</p>

---

![Roleprint dashboard](docs/images/dashboard.webp)

## Why Roleprint

- **Runs anywhere PHP runs.** No Node, Redis, queues, workers or SSH. Upload the files, run the web installer, and you're done.
- **One profile, many resumes.** Your career history lives in one place, and every resume is a tailored view of it.
- **Honest by design.** Job matching and tailoring only reorder and highlight what you already have. Nothing is invented.
- **Private by default.** Self-hosted, with full data export and permanent account deletion. Resume content is never logged.
- **Updates itself, safely.** New releases install from the Admin Console with one click: backup first, verified download, automatic rollback.

## Features

| Area | What you get |
|---|---|
| **Career Profile** | Experience with achievement bullets, education, projects, skills with evidence, certifications, languages and more, with a completeness score |
| **Resume editor** | Live preview from the same renderer as the PDF, autosave, undo/redo, section ordering, colours, fonts and spacing |
| **16 templates** | 11 single-column ATS-oriented designs and 5 visual layouts, each with an ATS-friendly alternative |
| **Job Match Studio** | Explainable matching against a job ad, with evidence from your profile. Fill gaps with your own experience and see how much of the job each tailored resume covers. |
| **Country Lens** | Conventions for 19 countries across North America, Europe, the Gulf, India and Australia. Every suggestion comes with its reason. |
| **Quality Lab** | Checks contact details, dates, gaps, weak phrasing and layout risks, and confirms exports can be read by an ATS |
| **Import and export** | Import DOCX, PDF or TXT. Export PDF, DOCX, plain text or JSON. |
| **Application tracker** | A drag-and-drop board recording which resume version went where |
| **AI assistance** *(optional)* | Anthropic or any OpenAI-compatible provider. Suggests wording and drafts achievements, cover letters and interview questions. Users see exactly what is sent, contact details are never sent, and invented facts are discarded. |
| **Administration** | Web installer, one-click updates, backups and restore, maintenance mode, diagnostics, user management and audit log |

| Resume editor with live preview | Template gallery |
|---|---|
| ![Resume editor](docs/images/editor.webp) | ![Templates](docs/images/templates.webp) |

## Requirements

| Component | Requirement |
|---|---|
| PHP | 8.2 or newer (8.3 recommended) |
| Database | MySQL 5.7+ or MariaDB 10.3+ (SQLite for local development) |
| PHP extensions | `pdo_mysql`, `mbstring`, `fileinfo`, `openssl`, `zip`, `dom`, `xml`, `xmlwriter`, `simplexml`, `iconv`, `curl`, and `gd` (recommended) |
| Web server | Apache or LiteSpeed with `.htaccess` (standard on cPanel), or Nginx with a PHP front controller |

Production libraries are bundled in `vendor/`, so the server needs **no Composer and no SSH**.

## Quick start

Installing on cPanel takes about 20 minutes:

1. Download `roleprint-<version>.zip` from the [latest release](https://github.com/mkamranr/roleprint-lamp/releases/latest), upload it to your home folder (not `public_html`) and extract it.
2. Create a subdomain whose document root is **`roleprint/public`**, and turn on HTTPS.
3. Create a MySQL database and user.
4. Open the site and follow the web installer.
5. Add the daily cron job for backups, cleanup and update checks.

The **[deployment guide](DEPLOYMENT.md)** walks through every step and ends with a go-live checklist.

To run Roleprint on your own computer instead, see the [development guide](docs/DEVELOPMENT.md).

## Updating

When a new release is out, administrators see a notice in the app. Open **Admin → Updates** and click **Update now**. Roleprint backs up your data, installs the release with a progress bar, and puts the previous version back by itself if anything fails.

Manual and Git-based updates are covered in the [updating guide](docs/UPDATING.md).

## Documentation

| Guide | Covers |
|---|---|
| [Deployment](DEPLOYMENT.md) | Installing on cPanel shared hosting, step by step, and troubleshooting |
| [Updating](docs/UPDATING.md) | One-click updates, manual updates and rolling back |
| [Configuration](docs/CONFIGURATION.md) | Every `.env` setting, with an SMTP example |
| [Runbook](RUNBOOK.md) | Backups, restore, releases, rollback and incident handling |
| [Development](docs/DEVELOPMENT.md) | Local setup, tests, console commands, project structure and building releases |
| [Architecture plan](docs/PLAN.md) | Design decisions and feature scope |

The app also has its own Help page, privacy policy and terms.

## License

Roleprint is licensed under the [Apache License 2.0](LICENSE).

Bundled libraries in `vendor/` keep their own licenses (MIT, Apache-2.0 and LGPL); see each package folder. The Inter and Source Serif 4 fonts in `public/assets/fonts/` are under the SIL Open Font License.
