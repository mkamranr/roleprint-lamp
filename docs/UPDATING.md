# Updating Roleprint

An update replaces only the application code. Your settings, database, uploads and backups are kept, and database updates only add what the new version needs. They never drop or reset existing data.

There are three ways to update:

| Method | When to use it |
|---|---|
| [One-click update](#one-click-update-recommended) | The normal way, from the Admin Console |
| [Manual update](#manual-update-release-zip) | When one-click updates aren't available on your host |
| [SSH or Git](#with-ssh-or-a-git-checkout) | When the site was installed with Git, or you prefer the command line |

## One-click update (recommended)

Roleprint checks GitHub for new releases every day (through the [daily cron job](../DEPLOYMENT.md#9-daily-cron-job-recommended)) and whenever you open **Admin → Updates**. When a newer version is available, administrators see a notice at the top of every page.

1. Open **Admin → Updates** and read the release notes.
2. Click **Update now** and keep the page open. A progress bar shows each step, and when it finishes the page reloads with the result, usually within a minute.

### What happens

1. **Backup.** The database and uploaded files are backed up. The backup is listed as *Before update* in *Admin → Backups*.
2. **Download.** The release is downloaded from GitHub and checked against its published SHA-256 checksum.
3. **Replace.** The program files are replaced. The site is in maintenance mode for a few seconds, and `.env` and everything in `storage/` are never touched.
4. **Database.** The database is updated, and maintenance mode is turned off again.

Each step runs as its own short request, so updates don't hit hosting time limits.

### If something goes wrong

- If a step fails **before** the files are replaced, the site is left exactly as it was. Click **Update now** to try again.
- If it fails **after**, the previous version is put back automatically. If the database had already changed, the pre-update backup is restored too.
- For **7 days** after an update, **Undo update** on the same page returns to the previous version.

### Requirements

- PHP can write to the `roleprint` folder. This is the normal cPanel setup.
- The `zip` and `curl` PHP extensions are enabled.
- The server can reach `github.com` over HTTPS.

The Updates page checks all of these and explains anything that's missing. One-click updates aren't used for Git installs or for the [fallback layout](../DEPLOYMENT.md#fallback-layout-only-if-the-document-root-cannot-be-roleprintpublic). To turn the feature off, set `UPDATES_ENABLED=false` in `.env`.

## Manual update (release zip)

These items hold your data and must be carried across to the new version:

| Keep | What it holds |
|---|---|
| `.env` | Settings, database credentials and `APP_KEY`. Saved AI keys can't be decrypted without the same key. |
| `storage/installed.lock` | Marks the site as installed, so the installer stays locked |
| `storage/private/` | Uploaded files |
| `storage/backups/` | Your backups |
| `storage/roleprint.sqlite` | The database, **only** if you use SQLite (`DB_DRIVER=sqlite`). With MySQL the data stays in the database. |

In the steps below, `USER` is your cPanel username.

1. **Back up.** In *Admin → Backups*, click *Create backup now* and **download** it. Keep a copy of `.env` too, because backups don't include it.
2. **Turn on maintenance mode** in *Admin → Overview*.
3. **Extract the new version next to the old one.**
   - Download `roleprint-<version>.zip` from the [latest release](https://github.com/mkamranr/roleprint-lamp/releases/latest) and upload it to `/home/USER`.
   - Extract it into `/home/USER/update`, which gives you `/home/USER/update/roleprint`.
   - Don't extract over the live folder.
4. **Copy your data across.** Copy each item in the table above from `/home/USER/roleprint` into `/home/USER/update/roleprint`. Turn on *Show Hidden Files* to see `.env`.
5. **Swap the folders.** Rename `/home/USER/roleprint` to `roleprint-old`, then move `/home/USER/update/roleprint` to `/home/USER/roleprint`. The subdomain still points at `roleprint/public`.
6. **Open the site.** The first page load makes a backup and applies any database changes. *Admin → Diagnostics → Run database update* is still there if you'd rather run it yourself.
7. **Check it.** In *Diagnostics*, run *Test PDF & DOCX generation*. Then open a resume and export a PDF.
8. **Finish.** Turn off maintenance mode, then delete `roleprint-old` and the empty `update` folder.

To undo a manual update, rename the folders back. If the database was updated, also restore the backup from step 1. See [RUNBOOK.md → Rolling back](../RUNBOOK.md#rolling-back).

## With SSH or a Git checkout

```bash
cd /home/USER/roleprint
php bin/console backup:create          # safety backup in storage/backups
cp .env ~/roleprint.env.bak            # backups don't include .env
git pull                                # or: git fetch --tags && git checkout vX.Y.Z
php bin/console migrate                 # applies only new migrations
```

- `git pull` leaves `.env`, the SQLite database, uploads and backups alone, because Git ignores them.
- Production dependencies are committed in `vendor/`, so you don't need Composer.
- In cPanel without SSH, use **Git Version Control → Pull**. The database update then runs on the next page load.

To roll back, check out the previous tag. If `migrate` applied anything, also restore the backup with `php bin/console backup:restore FILE --force`.
