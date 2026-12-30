# Roleprint operations runbook

This runbook is for whoever runs Roleprint day to day. Initial setup is in `DEPLOYMENT.md`. Everything here can be done from the browser and cPanel; commands for hosts with SSH are given as alternatives.

## Daily and weekly checks (5 minutes)

| When | Where | What to look for |
|---|---|---|
| Weekly | Admin → Backups | An automatic backup from the last day. If none, the cron job is not running (see Diagnostics). |
| Weekly | Admin → Error log | New errors. A few "connection reset" lines are normal; repeated errors are not. |
| Weekly | Admin → Overview | Activation numbers, as a sanity check that sign-ups and exports still happen. |
| Monthly | Admin → Backups | **Download** a backup and keep it off the server. |
| Monthly | Admin → Diagnostics | Every row OK. Click **Test PDF & DOCX generation** and **Send test email**. |
| Quarterly | | **Test a restore** (below). An untested backup is only a hope. |

### Uptime monitoring

Point a free uptime monitor (UptimeRobot, Better Stack or similar) at:

```
https://roleprint.example.com/health
```

- It returns `200 {"status":"ok"}` when PHP and the database work, and `503` otherwise.
- It reveals nothing else.
- A 5-minute check interval is plenty.

## Backups

- **Automatic:** daily, made by the cron job. The newest `BACKUP_KEEP` (default 7) are kept in `storage/backups/`.
- **Manual:** Admin → Backups → **Create backup now**. Always do this before an update or a restore.
- **Off-site:** download a backup at least monthly and after big changes. Store it encrypted: set `BACKUP_PASSWORD` in `.env`, or keep the files in an encrypted location.
- **Contents:** every database table and the uploaded files.
- **Not included:** `.env`. Keep a copy of `.env` with your off-site backups. Without the same `APP_KEY`, saved AI provider keys cannot be decrypted, but everything else restores normally.
- **Recovery targets** with the defaults:
  - you can lose up to 1 day of changes (the recovery point);
  - a restore takes about 15 minutes of work (the recovery time).

  Make backups more often if you need a shorter window. With SSH, run `php bin/console backup:create` from cron as often as you like.

## Restoring a backup

Use this when data was lost or corrupted, or to move to a new server.

1. **Admin → Overview → Turn maintenance mode on.**
2. Admin → Backups: if the backup you need is not listed, add it in one of two ways:
   - upload it in the Restore form, if it is under the host's upload limit; or
   - copy the zip into `roleprint/storage/backups/` with File Manager. It then appears in the list.
3. If the backup is encrypted, make sure `BACKUP_PASSWORD` in `.env` is the password it was made with.
4. In **Restore**, choose the backup, type `RESTORE`, and confirm. Roleprint then:
   - checks the backup;
   - **makes a safety backup of the current data** (named `…-prerestore.zip`);
   - replaces all data and uploaded files;
   - signs everyone out.
5. Sign in again. Check a few accounts and resumes, and export a PDF.
6. Turn maintenance mode off.

To undo a restore, restore the `…-prerestore.zip` backup the same way.

With SSH you can restore from the command line instead:

```
php bin/console backup:restore storage/backups/roleprint-backup-YYYYMMDD-HHMMSS.zip --force
```

### Moving to a new server

1. Install Roleprint fresh on the new host (`DEPLOYMENT.md`, steps 1 to 7).
2. Before you start, put the old `APP_KEY` into the new `.env`. This keeps saved AI keys working.
3. Restore the latest backup on the new server, as above.

Backups restore between MySQL and SQLite, and into newer Roleprint versions.

### Restore test (quarterly)

Run it on a staging copy, such as a second subdomain with its own database, never on the live site:

1. Install the same version on the staging subdomain.
2. Restore last night's backup there.
3. Sign in as a known user and check their profile, resumes and versions. Export a PDF.
4. Write down the date and the result. Delete the staging copy, because it contains real personal data.

## Releasing a new version

Before releasing:

1. Run `vendor/bin/phpunit` locally. All tests must pass.
2. Run `composer audit`. It should report no advisories.
3. Bump the version number in the `VERSION` file and push to `main`.
4. Publish a GitHub release tagged `v<version>`. The Release workflow builds `roleprint-<version>.zip` and its checksum and attaches them (details in [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md#releases)).

To deploy it, open **Admin → Updates** on the server and click **Update now**. It backs up, installs and updates the database by itself. Manual steps are in [docs/UPDATING.md](docs/UPDATING.md). Afterwards, run the smoke test.

Smoke test, about 3 minutes:
- sign in;
- open a resume and type in the editor ("Saved" appears);
- export a PDF;
- run a job match;
- confirm Admin → Diagnostics is all OK.

## Rolling back

**If you updated from Admin → Updates:** click **Undo update** on that page (available for 7 days). If the update changed the database, the backup made just before it is restored as well, so changes users made since the update are lost.

If an update was interrupted (for example the server stopped half-way):
- the previous files are in `storage/updates/<version>/old/`;
- `storage/updates/<version>/journal.json` lists which top-level folders and files were swapped;
- move those entries from the `old` folder back into `roleprint/`, restore the "Before update" backup if the database had been updated, delete `storage/updates/state.json` and turn maintenance mode off.

**If you updated by hand and the update did not include a database update:**
1. Rename the folders back: `roleprint` → `roleprint-bad` and `roleprint-old` → `roleprint`.
2. Turn maintenance mode off.

**If you updated by hand and a database update ran:**
1. Turn maintenance mode on.
2. Rename the folders back, as above.
3. Restore the backup you made before the update (Admin → Backups).

Newer database changes may not work with older code, which is why the restore is needed.

Then investigate in Admin → Error log before trying again.

## Incidents

### Site down or showing errors
1. Check `/health`:
   - `503` means the database is unreachable. Check cPanel MySQL and the host's status page.
   - `200` means the app itself is failing. Check Admin → Error log, or `storage/logs/php-error.log` in File Manager if you can't sign in.
2. If you need time to fix it, turn on maintenance mode. Users then see a friendly "back shortly" page instead of errors.
3. To see a full error message while debugging:
   - set `APP_DEBUG=true` in `.env`, reproduce the error, then set it back to `false` immediately;
   - never leave debug mode on.

### Suspected account compromise
1. Admin → Users: **suspend** the account. This signs it out everywhere.
2. Review Admin → Audit log for that account's recent actions.
3. Contact the user through a known channel and ask them to reset their password. Then reactivate the account.

### Suspected data breach
1. Turn on maintenance mode. Preserve the logs: download `storage/logs/` and a backup.
2. Change the database password (cPanel → MySQL Databases) and update `DB_PASSWORD` in `.env`.
3. Change any AI provider keys at the provider, then re-enter them in Admin → AI.
4. Change the SMTP password.
5. **Legal duties.** Most data-protection laws require notifying the regulator within a short deadline (often 72 hours) and affected users when there is a real risk to them. Follow your privacy policy and get legal advice.
6. Do **not** change `APP_KEY` unless you believe it leaked. If you do, everyone must re-enter saved AI keys.

### Lost administrator access
- **With SSH:** run `php bin/console user:admin you@example.com` to grant the administrator role to an existing account.
- **Without SSH:** in phpMyAdmin, set `role` to `admin` in the `users` table for that account.

## What gets logged

- **Error log (`storage/logs/php-error.log`):**
  - PHP errors only, never resume content or API keys;
  - rotated at 5 MB by the daily job.
- **Audit log (Admin → Audit log):**
  - security-relevant actions, without content;
  - IP addresses are stored only as a keyed hash;
  - kept for `AUDIT_RETENTION_DAYS` (default 365).
- **Mail log (`storage/logs/mail.log`):**
  - only when `MAIL_DRIVER=log`;
  - it contains the email bodies, including reset links, so use SMTP in production and delete this file.
