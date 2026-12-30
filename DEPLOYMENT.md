# Deploying Roleprint on shared hosting (cPanel, subdomain)

These steps put Roleprint on a subdomain such as `roleprint.example.com`. You need no SSH and no Composer. Everything is done in cPanel and the browser. Allow about 20 minutes.

Throughout, `USER` means your cPanel username and `example.com` means your domain.

**First deployment at a glance:** set PHP (step 1) → upload and extract (2) → create the subdomain (3) → HTTPS (4) → database (5) → installer (6) → sign in and check (7) → email (8) → daily cron (9) → your details on the legal pages (9b) → go-live checklist. AI (10) is optional and can be done later.

## What you need

- A host with **PHP 8.2 or newer** and **MySQL or MariaDB**. Any cPanel host from the last few years qualifies.
- The file `roleprint-0.7.2.zip` (about 15 MB), or the GitHub repository (see step 2).

## 1. Set the PHP version and extensions

In cPanel, open **Select PHP Version** (on some hosts it is called **MultiPHP Manager**).

1. Choose **PHP 8.2** or **8.3**.
2. Make sure these extensions are ticked: `pdo_mysql`, `mbstring`, `fileinfo`, `openssl`, `zip`, `xml`, `dom`, `gd` and `curl`. Most are on by default.
3. Under **Options** (sometimes called PHP INI Editor), set:
   - `upload_max_filesize` = `8M` and `post_max_size` = `10M`. These let users import resumes of up to 5 MB.
   - `memory_limit` = `256M`. PDF export needs this.
   - `max_execution_time` = `60`.

## 2. Upload and extract

1. Open **File Manager** and go to your home folder (`/home/USER`). Do **not** use `public_html`.
2. Click **Upload** and upload `roleprint-0.7.2.zip`.
3. Right-click the zip, choose **Extract**, and extract into `/home/USER`. This creates `/home/USER/roleprint`.
4. Delete the zip.

**Installing from the GitHub repository instead of the release zip:**
- **Download ZIP**: on the repository page choose **Code → Download ZIP**. Upload and extract it as above, then **rename** the extracted folder (for example `roleprint-main`) to `roleprint`.
- **Git clone**: in cPanel open **Git™ Version Control → Create**, paste the repository's clone URL and set the path to `/home/USER/roleprint`. For a private repository, cPanel shows how to add an SSH deploy key.

Either way you get exactly the same files as the release zip, including `vendor/`, so no Composer is needed.

> If File Manager hides dot-files, turn on **Settings → Show Hidden Files**. The `.htaccess` files must be present.

## 3. Create the subdomain

Open **Domains** (or **Subdomains** on older cPanel).

1. Create the subdomain, for example `roleprint.example.com`.
2. **Uncheck** "Share document root" if that option is shown.
3. Set the **Document Root** to `roleprint/public`. This is the important part: only the `public` folder becomes reachable from the web. The code, `.env` and user uploads stay private.

> If your host forces a different document root, such as `public_html/roleprint`, see "Fallback layout" at the end.

## 4. Turn on HTTPS

Open **SSL/TLS Status** and click **Run AutoSSL** for the new subdomain. A new subdomain can take a few minutes to be issued a certificate. Wait until the subdomain shows a green padlock before you continue.

## 5. Create the database

Open **MySQL® Databases**.

1. **Create New Database**, for example `roleprint`. cPanel names it `USER_roleprint`.
2. **Add New User**, for example `rpuser`, with a strong generated password. cPanel names it `USER_rpuser`. Copy the password somewhere safe.
3. Under **Add User To Database**, pick that user and that database, then tick **ALL PRIVILEGES**.

## 6. Run the installer

1. Visit `https://roleprint.example.com`. It redirects to the installer and checks your server. If anything shows ❌, fix it (usually in step 1) and reload.
2. In **File Manager**, open `/home/USER/roleprint/storage/install-code.txt`. Copy the 12-character code. It proves you own the hosting account, so nobody else can run the installer.
3. Fill in the installer form:
   - **Setup code**: the code you just copied.
   - **Site address**: `https://roleprint.example.com`
   - **Database**: host `localhost`, port `3306`, and the full names from step 5 (`USER_roleprint`, `USER_rpuser`) and the password.
   - **Administrator**: your name, email and a password of at least 10 characters.
4. Click **Install Roleprint**.

The installer does the following:
- writes `.env`;
- generates the encryption key (`APP_KEY`) and a cron secret;
- creates all database tables;
- creates your administrator account;
- locks itself.

Visiting `/install.php` again returns "Already installed". For extra tidiness you can delete `roleprint/public/install.php`.

## 7. First sign-in and checks

1. Sign in with the administrator email and password. You land on a short welcome (onboarding) page; you can fill in your own profile or skip it.
2. Open **Admin → Diagnostics** and click **Test PDF & DOCX generation**. It should say "Generated PDF … and DOCX …", and every row (database, writable folders) should say OK.
3. Check the private files are not reachable: `https://roleprint.example.com/.env` and `https://roleprint.example.com/storage/install-code.txt` must both show "Not found".

## 8. Email (recommended)

Until email is set up, password-reset and verification emails are only written to `storage/logs/mail.log`.

1. In cPanel, open **Email Accounts** and create `no-reply@example.com`.
2. Open **Connect Devices** and note the SMTP host and port.
3. Edit `/home/USER/roleprint/.env` in File Manager and set:

```
MAIL_DRIVER=smtp
MAIL_HOST=mail.example.com
MAIL_PORT=465
MAIL_ENCRYPTION=ssl
MAIL_USERNAME=no-reply@example.com
MAIL_PASSWORD=the-mailbox-password
MAIL_FROM_ADDRESS=no-reply@example.com
```

Port 587 with `MAIL_ENCRYPTION=tls` also works on most hosts.

Once email works, you can set `REQUIRE_EMAIL_VERIFICATION=true` if you want new users to confirm their address.

## 9. Daily cron job (recommended)

The daily job does three things:
- makes the **automatic daily backup**;
- deletes expired uploads and old tokens;
- rotates the error log.

The app works without it, but you then have no automatic backups.

In cPanel, open **Cron Jobs**, choose **Once Per Day** and use this command:

```
/usr/local/bin/php /home/USER/roleprint/cron/run.php >/dev/null 2>&1
```

Your host may use a different PHP path. cPanel's Cron Jobs page often shows the right one. **Admin → Diagnostics** shows the exact command for your server, and **Last cron run** confirms it worked the next day.

If your host only allows web cron jobs (fetching a URL), use the URL shown under Admin → Diagnostics instead. It contains your `CRON_SECRET`, so don't share it.

## 9b. Your details on the legal pages

The privacy policy, terms and help pages read a few settings from `.env`. Until you fill them in, administrators see a reminder at the top of those pages (users don't).

```
OPERATOR_NAME="Your organisation's legal name"
SUPPORT_EMAIL=support@example.com
LEGAL_JURISDICTION="the United Arab Emirates"
HOSTING_LOCATION="the United Arab Emirates"
```

The pages are a careful plain-language starting point that matches what the app really does. **Have them reviewed by someone qualified in the law where you operate before public launch.**

## 10. AI suggestions (optional)

1. Go to **Admin → AI**.
2. Choose a provider and paste an API key. Keys are stored encrypted.
3. Choose **Reasoning / thinking**. Leave it on **Automatic** unless you have a reason to change it. For reasoning models (Claude, OpenAI o-series and GPT-5, DeepSeek-R1, Qwen…), set **Timeout** to 120 seconds or more.
4. Tick both boxes and click **Save & test connection**. The result shows whether the model answered, how long it took, whether it used reasoning, and any settings it had to adjust.

Each user then turns AI on under **Settings → AI assistance**. Until they do, AI pages (such as Job Match Studio) show a note explaining why the AI suggestions are not available. The host must allow outbound HTTPS. Anthropic needs `api.anthropic.com`, which most hosts allow.

## Go-live checklist

Before you share the address with real users:

- [ ] The subdomain shows a padlock (HTTPS) and `.env` is not reachable (step 7).
- [ ] **Admin → Diagnostics**: PDF & DOCX test passes; **Send test email** arrives in your inbox (step 8).
- [ ] The cron job is set, and the next day **Last cron run** shows a time and **Admin → Backups** lists an automatic backup (step 9).
- [ ] `OPERATOR_NAME`, `SUPPORT_EMAIL`, `LEGAL_JURISDICTION` and `HOSTING_LOCATION` are filled in, and the privacy policy and terms have been reviewed (step 9b).
- [ ] You have downloaded a copy of `.env` and kept it somewhere safe and private (it holds `APP_KEY`).
- [ ] Decide on sign-ups: leave `REGISTRATION_OPEN=true` for a public site, or set it to `false` for a private pilot (see below).
- [ ] Optional: delete `roleprint/public/install.php` (it is already locked).

## Settings you may want to change in `.env`

| Setting | Meaning |
|---|---|
| `REGISTRATION_OPEN=false` | Stop new sign-ups, for example during a private pilot |
| `REQUIRE_EMAIL_VERIFICATION=true` | New users must confirm their email (needs SMTP) |
| `UPLOAD_MAX_BYTES` | Largest import file in bytes (default 5 MB) |
| `AI_ENABLED=false` | Turn AI off everywhere |

Do **not** change `APP_KEY` after installing. Saved AI keys are encrypted with it and would have to be entered again.

## Backups

**Admin → Backups** handles backups without SSH:
- a backup is made automatically every day by the cron job (step 9), and the newest 7 are kept (`BACKUP_KEEP`);
- **Create backup now** makes one on demand, for example before an update;
- **Download** each important backup and keep copies off the server, such as on your computer or cloud storage. A backup that only lives on the same server is lost with the server.
- To encrypt backups, set `BACKUP_PASSWORD` in `.env` before making them. They are then AES-256 encrypted zips. **Keep that password safe**: without it a backup cannot be restored.

A backup holds the database and uploaded files. It does not hold `.env`, so keep a separate copy of `.env`: it holds `APP_KEY`, which saved AI keys depend on.

Your host's own cPanel backups are a good second layer. To restore, see `RUNBOOK.md`.

## Updating to a new version

### From the Admin Console (recommended)

The daily cron job checks GitHub for a new release. When there is one, administrators see "Roleprint X.Y.Z is available" at the top of every page.

1. Open **Admin → Updates**, read what's new and click **Update now**. Keep the page open; it takes about a minute.
2. The app then:
   - makes a backup ("Before update" in Admin → Backups);
   - downloads the release and checks its checksum;
   - turns on maintenance mode;
   - replaces the program files;
   - runs the database update;
   - turns maintenance mode off.

   `.env`, uploads, backups and the database are never replaced.
3. If anything fails, the previous version is put back automatically, and the data too if the database had already changed. For 7 days you can also click **Undo update** on the same page.

This needs PHP to be able to write to the `roleprint` folder (the normal cPanel setup), the `zip` and `curl` extensions, and outbound HTTPS to github.com. The Updates page says what is missing if any of these isn't true. It is not available for the fallback layout or for copies installed with Git (use **Pull** in cPanel's Git Version Control instead). To turn it off, set `UPDATES_ENABLED=false` in `.env`.

After any update, including a manual one, the first page load applies database changes by itself, after making a backup. You no longer need to remember **Run database update**; it stays in Diagnostics just in case.

### By hand

1. In **Admin → Backups**, click **Create backup now** and download it. In **Admin → Overview**, turn on **maintenance mode**.
2. Upload the new zip to your home folder. Extract it into a new folder, `/home/USER/update`, by typing that path in the Extract dialog. You now have `/home/USER/update/roleprint`.
3. Copy these from `/home/USER/roleprint` into `/home/USER/update/roleprint`:
   - `.env`
   - `storage/installed.lock`
   - the whole `storage/private` folder
   - the whole `storage/backups` folder
4. Rename `/home/USER/roleprint` to `roleprint-old`. Then move `/home/USER/update/roleprint` to `/home/USER/roleprint`. The subdomain keeps pointing at `roleprint/public`.
5. Sign in, open **Admin → Diagnostics** and click **Run database update** if it is offered. If it is not offered, the new version has no database changes.
6. Turn maintenance mode off (Admin → Overview).
7. When everything works, delete `roleprint-old` and the empty `update` folder.

If something goes wrong, see "Rolling back" in `RUNBOOK.md`.

## Troubleshooting

| Symptom | Fix |
|---|---|
| "500 Internal Server Error" right after extracting | PHP version below 8.2. Repeat step 1. |
| Page shows a file listing, or the site shows `app/` and `vendor/` | The document root is not `roleprint/public`. Repeat step 3. |
| Installer: "Could not connect to the database" | Use the full prefixed names (`USER_...`) and check the user was added to the database with ALL PRIVILEGES. |
| Installer: "storage/ folder is writable" ❌ | In File Manager set `roleprint/storage` and its subfolders to permission `755`. |
| PDF export fails or is blank | Raise `memory_limit` to 256M; check Admin → Diagnostics. |
| Imports of larger PDFs or Word files fail | Raise `upload_max_filesize` and `post_max_size` (step 1). |
| Site still shows the installer after an update | `storage/installed.lock` or `.env` was not copied over (update step 3). |
| Errors you can't explain | Look at `roleprint/storage/logs/php-error.log`. |

## Fallback layout (only if the document root cannot be `roleprint/public`)

If the host forces the subdomain's document root to a folder like `public_html/roleprint`, extract the **contents** of the `roleprint` folder straight into that folder. The `.htaccess` file at the top sends every request to `public/`. It also blocks `app/`, `vendor/`, `storage/`, `.env` and the other private folders. Then continue from step 4.

This works, but the recommended layout in step 3 is safer, because the private files are then outside the web folder entirely.
