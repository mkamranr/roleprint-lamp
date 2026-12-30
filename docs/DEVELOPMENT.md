# Development

How to run Roleprint on your own computer, run the tests and build a release bundle.

## Local setup

You need PHP 8.2 or newer with the [required extensions](../README.md#requirements), and [Composer](https://getcomposer.org/).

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

Create the key, the database and a demo administrator, then start the server:

```bash
php bin/console key:generate
php bin/console migrate
php bin/console seed:demo
php bin/console user:admin demo@roleprint.test
php -S 127.0.0.1:8000 -t public public/index.php
```

Open <http://127.0.0.1:8000> and sign in as `demo@roleprint.test` with the password `demo-password-123`.

## Tests

```bash
composer install
vendor/bin/phpunit
```

The suite uses an in-memory SQLite database and never calls external services. The same tests run in [GitHub Actions](https://github.com/mkamranr/roleprint-lamp/actions/workflows/ci.yml) on PHP 8.2, 8.3 and 8.4 for every push to `main` and every pull request.

## Console commands

| Command | Purpose |
|---|---|
| `php bin/console migrate` | Create or update the database tables |
| `php bin/console key:generate` | Write a new `APP_KEY` to `.env` (only before installing) |
| `php bin/console seed:demo` | Create the demo user with a sample profile |
| `php bin/console user:admin EMAIL` | Give a user administrator rights |
| `php bin/console cleanup` | Run the daily cleanup and backup now |
| `php bin/console backup:create` | Write a backup to `storage/backups` |
| `php bin/console backup:restore FILE --force` | Replace all data with a backup (a safety backup is made first) |

## Project structure

```text
app/
├── Core/        Router, kernel, request/response, database, session, auth, CSRF, validation, mailer
├── Modules/     Feature controllers (Auth, Profile, Resume, JobMatch, Import, CountryRules, Admin, …)
└── Services/    Resume builder and renderer, exporter, job matcher, parser, quality checker, AI, backups, updater
bin/             Console and release script
config/          Configuration read from .env
cron/            Daily maintenance entry point
database/        Migrations (MySQL and SQLite)
docs/            Guides, architecture plan, design reference and images
public/          Web root: front controller, installer and assets
resources/       Views, resume templates, country packs, skills and writing data
routes/          URL routes
storage/         Sessions, logs, cache, private uploads and backups (never web-accessible)
tests/           PHPUnit unit and feature tests
vendor/          Bundled production dependencies
```

The architecture decisions and feature scope are in [PLAN.md](PLAN.md).

## Releases

Each [GitHub release](https://github.com/mkamranr/roleprint-lamp/releases) has a ready-to-upload bundle, `roleprint-<version>.zip`, and a `SHA256SUMS.txt` file. The [Release workflow](../.github/workflows/release.yml) builds and tests the bundle when a release is published. One-click updates download this bundle and check it against the checksum.

To publish a release:

1. Set the new version in `VERSION` and push to `main`.
2. Create a GitHub release with the tag `v<version>` (for example `v0.7.4`). The workflow checks that the tag matches `VERSION`.

To build a bundle yourself (needs Composer):

```bash
bin/make-release.sh
```

This writes `dist/roleprint-<version>.zip` with the full source and production dependencies. It never contains `.env`, databases, sessions, logs, uploads, backups or update files.
