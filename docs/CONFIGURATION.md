# Configuration

All settings live in `.env` in the `roleprint` folder. The installer writes it for you, and [`.env.example`](../.env.example) lists every option with comments. `.env` is never committed to Git and never included in release bundles.

After editing `.env`, the change takes effect on the next page load. You don't need to restart anything.

## Application

| Setting | Description |
|---|---|
| `APP_URL` | Site address, including `https://` |
| `APP_KEY` | Encryption key. **Never change it after installing**: saved AI keys are encrypted with it. Keep a private copy of `.env`. |
| `APP_ENV`, `APP_DEBUG` | `production` / `false` on a live site. `APP_DEBUG=true` shows error details and is for local development only. |

## Database

| Setting | Description |
|---|---|
| `DB_DRIVER` | `mysql` in production, `sqlite` for local development |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Connection details. On cPanel, use the full prefixed names (`USER_roleprint`). |

## Email

| Setting | Description |
|---|---|
| `MAIL_DRIVER` | `smtp` to send email. `log` writes it to `storage/logs/mail.log` instead. |
| `MAIL_HOST`, `MAIL_PORT`, `MAIL_ENCRYPTION` | Outgoing server. Use port `465` with `ssl`, or `587` with `tls`. |
| `MAIL_USERNAME`, `MAIL_PASSWORD` | Mailbox login |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | Sender shown on outgoing email |

<details>
<summary><strong>Example: a cPanel mailbox</strong></summary>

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
- If mail lands in spam, repair SPF and DKIM in *Email Deliverability*.
- Check it with *Admin → Diagnostics → Send test email*.

</details>

## Accounts and uploads

| Setting | Description |
|---|---|
| `REGISTRATION_OPEN` | `false` stops new sign-ups, for example during a private pilot |
| `REQUIRE_EMAIL_VERIFICATION` | `true` makes new users confirm their email address (needs working email) |
| `UPLOAD_MAX_BYTES` | Largest import file, in bytes (default 5 MB) |
| `UPLOAD_RETENTION_DAYS` | Days before imported files are deleted by the daily cron job |

## Backups, updates and maintenance

| Setting | Description |
|---|---|
| `BACKUP_DAILY` | Make an automatic backup every day with the cron job (default `true`) |
| `BACKUP_KEEP` | Number of automatic backups to keep (default 7) |
| `BACKUP_PASSWORD` | Encrypts backups with AES-256. Without it, a backup can't be restored, so keep it safe. |
| `UPDATES_ENABLED` | One-click updates from *Admin → Updates* (default `true`). See [UPDATING.md](UPDATING.md). |
| `UPDATE_REPO` | GitHub repository that releases come from (default `mkamranr/roleprint-lamp`) |
| `CRON_SECRET` | At least 24 random characters. Enables the web cron URL for hosts without command cron jobs. |
| `AUDIT_RETENTION_DAYS` | Days to keep security and audit log entries (default 365) |

## Legal and help pages

| Setting | Description |
|---|---|
| `OPERATOR_NAME` | Your organisation's legal name |
| `SUPPORT_EMAIL` | Contact address shown to users |
| `LEGAL_JURISDICTION` | For example "the United Arab Emirates" or "England and Wales" |
| `HOSTING_LOCATION` | Where the server is, for example "Germany" |
| `LEGAL_UPDATED` | Date shown on the privacy policy and terms |

## AI assistance (optional)

The provider and API key are set in *Admin → AI*, not in `.env`. These settings limit how AI is used:

| Setting | Description |
|---|---|
| `AI_ENABLED` | Global switch for all AI features |
| `AI_DAILY_LIMIT` | AI requests per user per day with the site's key |
| `AI_DAILY_LIMIT_OWN_KEY` | Daily limit for users who add their own key |
| `AI_ALLOW_USER_KEYS` | Lets users add their own API key in *Settings* |
| `AI_TIMEOUT` | Seconds to wait for the provider. Use 120 or more for reasoning models. |
