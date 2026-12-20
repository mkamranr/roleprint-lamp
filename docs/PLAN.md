# Roleprint — Build Plan

Roleprint is the product name taken from the supplied logo ("Your career. Your story. Your next move.").
It implements the *CareerForge Product & Technical Specification v1.0*. The product name is configurable (`APP_NAME`).

## Architecture decisions

| Decision | Choice | Why |
|---|---|---|
| Shape | Modular PHP monolith, no framework | Spec §8.1/8.2: widest shared-hosting compatibility, no custom mega-framework |
| PHP | 8.2+ | Spec §8.2 |
| Database | MySQL 8 / MariaDB in production, SQLite for local dev & tests | Same PDO code; migrations use a portable SQL subset with dialect tokens |
| Runtime deps | Composer libraries only, `vendor/` shipped in the release bundle | Spec §18.2 — no Composer needed on the host |
| PDF | Dompdf, rendered from the **same HTML template** as the live preview | Preview stays faithful to export; text-based PDF, never a screenshot |
| DOCX | Own WordprocessingML writer (`app/Services/Docx`), from the same content model and template design as the PDF; Inter / Source Serif 4 embedded (OFL) | Spec §11.4: same model, separate renderers |
| PDF import | smalot/pdfparser | Pure PHP |
| Mail | PHPMailer (SMTP) or `log` driver for development | |
| Frontend | Server-rendered views + one vanilla JS file, no build step | No Node at runtime; CSP-friendly (no inline scripts) |
| Background work | `jobs` table + protected cron script; everything core runs inline | Spec §8.5 |

## Content model

* **Career DNA** = normalised tables (`career_profiles`, `experiences`, `experience_bullets`, `education`, `skills`, `projects`, `certifications`, `languages`, `awards`, `volunteering`, `publications`).
* **Resume** = a working draft (`resumes.content_json`, optimistic-locked by `resumes.revision`) plus immutable **snapshots** in `resume_versions`.
  Snapshots are created on: create-from-profile, import, tailor, country adaptation, duplicate, manual "Save version", revert.
  Reverting creates a new snapshot — history is never destroyed.
* The draft JSON (schema v1): `contact`, ordered `sections[]` (each with `type`, `label`, `visible`, `items[]`/`text`), and `settings` (template, accent, font, density, date format, spelling).

## Delivery phases (mapped to spec §15)

| Phase | Scope | Status in this build |
|---|---|---|
| 0 | Host validation | Admin → Diagnostics (extensions, writable dirs, DB, cron, live PDF/DOCX test). Needs running on the real host. |
| 1 | Skeleton, routing, env, migrations, auth, verification, reset, settings, deletion, responsive shell, audit | **Built & smoke-tested** |
| 2 | Career DNA profile (all sections, reorder, completeness, JSON export/import, achievement builder) | **Built & smoke-tested** |
| 3 | Resume editor, live preview, autosave with conflict detection, versions/compare/restore, 16 templates (added in 0.4.0: Banner, Prime, Horizon — single-column, ATS-oriented; Aurora, Ledger, Contrast — visual, two-column, each with an ATS alternative; added in 0.5.0: Summit and Atlas — single-column, ATS-oriented, with three-column course and language grids), PDF/DOCX/TXT/JSON export, export validation | **Built & tested**. Creative (sidebar) template: the tinted strip is painted on every PDF page, and sidebar sections that would not fit beside page 1 move to the main column, so nothing is cut off. |
| 4 | Import DOCX/PDF/TXT, section parser, confidence review, scanned-PDF detection | **Built** — heuristic parser v1; needs tuning against a corpus of real resumes. No OCR. |
| 5 | Job Match Studio (rule-based, evidence-cited), tailored versions, Country Lens (9 packs), application tracker | **Built & tested**. Country packs are **draft** and need expert review. |
| 6 | Quality Lab, plain-text preview, version comparison, cover letter field | **Built (core checks)**; cover letter is a plain text field per application, no generator. |
| 7 | Optional AI (adapter interface, encrypted keys, consent/redaction, quotas) | **Built & tested with mocked providers** — Anthropic adapter (official PHP SDK, `claude-opus-5-5`, structured JSON output, server-side refusal fallbacks) and OpenAI-compatible adapter; actions: bullet wording, summary, cover letter, interview questions, **job-match tailoring (AI-04)** and **country adaptation (AI-05)**. AI-04/05 suggest rewordings of the user's existing bullets/summary plus honest advice on gaps or local conventions; rewrites must name an existing text, are fact-checked, and are applied only to the ones the user ticks, when they submit the tailor / Country Lens form (with a version and audit entry). Not yet exercised against a live API key. |
| 8 | Hardening, a11y review, backups runbook, legal pages | **Built & tested.**<br>• **Backups:** portable JSON-in-zip format, optional AES-256 encryption, automatic daily backups with retention, restore from the admin page or CLI with an automatic safety backup. The round trip is covered by tests, and a restore from SQLite into MySQL was run by hand.<br>• **Operations:** maintenance mode, error-log viewer, test email, web cron URL, an admin button to apply database updates, and an activation funnel built from existing records (no tracking).<br>• **Security:** session idle timeout, plus import tests for malformed, encrypted, oversized and image-only files.<br>• **Accessibility:** axe-core (WCAG 2.1 AA plus best practices) reports zero issues on about 40 pages at desktop and phone sizes; every keyboard stop shows visible focus; nothing extends past the screen at 320 px.<br>• **Documents:** privacy policy, terms and help pages. The legal pages still need review by counsel.<br>• **Runbook:** `RUNBOOK.md`.<br>• **Not done:** billing (not built). Cross-browser testing covered Chromium only; Firefox and Safari still need a manual pass. |

Automated tests: `vendor/bin/phpunit` — 112 tests (incl. the user's own skill names and aliases in job ads, AI-found requirements checked against the ad, refresh keeping resume-only answers) (incl. resume-only job-match answers that never touch the profile) (incl. removing profile items singly and in bulk, deleting match reports) (incl. job-match yes/no answers: profile evidence, ownership, languages, re-check) (incl. every template checked for lost content and ATS text extraction) (incl. AI tailoring and country suggestions: fact-checking, ownership, apply-on-submit; Creative sidebar overflow) (incl. backup/restore round trip and encrypted backups, maintenance mode, web cron secret, idle session timeout, import of malformed/encrypted/oversized/image-only files) (incl. AI adapters with mocked HTTP, consent flow, quotas, kill switch, fact-checking of suggestions, key encryption, SSRF guard), covering ownership isolation, CSRF, admin gating, rate limiting, autosave conflicts, tailoring never adding unevidenced skills, import-confirm flow, account deletion, data export, parser, matcher, Country Lens and PDF/DOCX round-trip validation for every template.

## Measured performance (Phase 8)

These were measured on the PHP built-in server, which handles one request at a time, so real hosting should be no slower. The test profile was deliberately large: 25 roles, 200 bullets, 80 skills, 30 projects, 20 certifications and 41 versions.

| Action | Median time |
|---|---|
| Dashboard, profile, editor and version pages | Under 10 ms |
| Quality Lab | 20 ms |
| Autosave | 4 ms |
| 30-page PDF export | About 0.5 s, peak memory 34 MB |
| DOCX export | 16 ms |
| Full data export (8.6 MB of JSON) | 61 ms |

Measure again on the chosen host (spec §17).

## Next steps (recommended order)

1. Fill in `OPERATOR_NAME`, `SUPPORT_EMAIL`, `LEGAL_JURISDICTION` and `HOSTING_LOCATION`, and have the privacy policy and terms reviewed by counsel for your jurisdiction.
2. Have each country pack reviewed against current local career guidance, then set `status: reviewed` and `reviewed_at`.
3. Run Phase 0 on the real host:
   - upload the release bundle;
   - open Admin → Diagnostics, export a PDF and DOCX, and send a test email;
   - set up the daily cron job and confirm a backup appears the next day;
   - run a restore test on a staging subdomain.
4. AI: run a live smoke test with a real key (Admin → AI) and review prompt quality on real profiles.
5. Manual cross-browser pass in Firefox, Safari (macOS and iOS) and Edge, plus a screen-reader pass of the editor with NVDA or VoiceOver.
6. Billing and plans (spec §14), when needed.
