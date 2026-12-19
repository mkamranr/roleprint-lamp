<article class="mk-section legal prose">
<?php include __DIR__ . '/../partials/legal-setup.php'; ?>
<h1>Privacy policy</h1>
<p class="muted">Last updated <?= e($updated) ?></p>

<p><?= e(app_name()) ?> helps you build a career profile and turn it into resumes, cover letters and job applications. Career information is personal, so this page explains in plain language what is stored, why, who can see it and how you stay in control.</p>

<nav class="legal-toc" aria-label="On this page"><ol>
<li><a href="#who">Who is responsible</a></li><li><a href="#what">What we store</a></li><li><a href="#why">Why we use it</a></li>
<li><a href="#share">Who it is shared with</a></li><li><a href="#ai">AI features</a></li><li><a href="#cookies">Cookies</a></li>
<li><a href="#retention">How long we keep it</a></li><li><a href="#security">Security</a></li><li><a href="#rights">Your rights and controls</a></li>
<li><a href="#children">Children</a></li><li><a href="#changes">Changes</a></li><li><a href="#contact">Contact</a></li>
</ol></nav>

<h2 id="who">1. Who is responsible</h2>
<p><?= e(ucfirst($operator)) ?> runs this service and is responsible for your personal data (the "controller"). You can reach us at <?= $contact ?>.</p>

<h2 id="what">2. What we store</h2>
<ul>
<li><b>Account details</b>: your name, email address and a one-way hash of your password (we never see or store the password itself), plus when you signed up and last signed in.</li>
<li><b>Career information you enter or import</b>: work history, achievements, education, skills, projects, certifications, languages, awards, volunteering, publications, your summary and contact details you choose to put on a resume.</li>
<li><b>Documents you create</b>: resumes and their saved versions, job descriptions you paste, match reports, applications, notes and cover letters.</li>
<li><b>Files you upload</b> to import an existing resume.</li>
<li><b>Settings and preferences</b>, such as your target country, language and spelling.</li>
<li><b>Security records</b>: a log of security-relevant actions (for example sign-ins, password changes and exports) with a scrambled, one-way code derived from your IP address rather than the address itself.</li>
</ul>
<p>We do <b>not</b> ask for your date of birth, photo, marital status, nationality, religion or similar sensitive details, and we never try to work them out from your resume. If you add such details yourself (for example because a particular country expects them), they are treated like the rest of your content.</p>

<h2 id="why">3. Why we use it</h2>
<ul>
<li>To provide the service you asked for: storing your profile, building and exporting your documents, and running the checks and matches you request.</li>
<li>To keep accounts secure: preventing abuse, limiting repeated sign-in attempts and investigating problems.</li>
<li>To send service emails you need, such as email verification and password reset. We do not send marketing email.</li>
<li>To understand, in aggregate, whether the service works (for example how many new accounts created a resume). These figures are counts of accounts; resume content is never used for this.</li>
</ul>
<p>We use your information because it is necessary to provide the service you signed up for, and, for security records, because we have a legitimate interest in keeping the service safe. Where the law requires consent (for example before sending your content to an AI provider), we ask for it first.</p>
<p>We do <b>not</b> sell your data, show advertising, or use your content to train AI models.</p>

<h2 id="share">4. Who it is shared with</h2>
<p>Your profile and documents are private to your account. Other users cannot see them, and administrators of the service can see account details (name, email, status) and activity counts, but the admin console does not display resume content.</p>
<p>We use a small number of service providers who process data on our behalf:</p>
<ul>
<li><b>Web hosting</b>, where the application, database and uploaded files are stored<?= $hostingLocation !== '' ? ' (in ' . e($hostingLocation) . ')' : '' ?>.</li>
<li><b>Email delivery</b>, to send verification and password-reset emails (your email address and the message only).</li>
<li><b>An AI provider</b>, only if you turn AI features on and confirm each request (see below).</li>
</ul>
<p>We may disclose information if the law requires it, and we will tell you where we are allowed to. Fonts and scripts are served from our own server, so visiting the site does not send data to third-party font, analytics or advertising services.</p>

<h2 id="ai">5. AI features</h2>
<p>AI features are optional and off unless you turn them on in Settings. When you ask for a suggestion:</p>
<ul>
<li>you are shown exactly what will be sent and must confirm before anything leaves our server;</li>
<li>your email address, phone number, links and full name are removed first, and you can also hide employer names;</li>
<li>the request goes to the provider shown in the dialog (for example Anthropic), which processes it under its own terms to return a suggestion;</li>
<li>we keep only a usage record (date, feature, provider, model, size and outcome), not the text sent or received.</li>
</ul>
<p>If you add your own provider API key, it is stored encrypted and is never shown again after saving.</p>

<h2 id="cookies">6. Cookies</h2>
<p>We use one cookie, which keeps you signed in and protects forms from forgery. It is strictly necessary for the service to work, so we do not ask for permission to set it. It expires when you sign out or after a period of inactivity. We do not use analytics, advertising or tracking cookies.</p>

<h2 id="retention">7. How long we keep it</h2>
<div class="table-wrap"><table class="table"><thead><tr><th scope="col">Data</th><th scope="col">Kept</th></tr></thead><tbody>
<tr><td>Profile, resumes, versions, applications</td><td>Until you delete them or your account</td></tr>
<tr><td>Uploaded resume files</td><td><?= (int) config('uploads.retention_days') ?> days after upload, or earlier if you delete them</td></tr>
<tr><td>Exported PDF/Word files</td><td>Created on request and not stored on the server</td></tr>
<tr><td>Password-reset and verification links</td><td>Until used or expired (hours to a few days)</td></tr>
<tr><td>Security log entries</td><td><?= (int) config('app.audit_retention_days', 365) ?> days; your identity is removed from them when you delete your account</td></tr>
<tr><td>Server backups</td><td>Up to <?= max(1, (int) config('app.backup_keep', 7)) ?> days on a rolling basis, so deleted data disappears from backups within that time</td></tr>
</tbody></table></div>

<h2 id="security">8. Security</h2>
<p>We use encrypted connections (HTTPS), hashed passwords, protection against common web attacks, limits on repeated attempts, strict checks so each account can only reach its own records, and encryption for stored AI provider keys. Uploaded files are stored outside the public website and are never served directly. No system is perfectly secure; if a breach affects your data, we will notify you and the authorities as the law requires.</p>

<h2 id="rights">9. Your rights and controls</h2>
<p>Depending on where you live, you may have the right to access, correct, export or delete your personal data, to object to or restrict some uses, and to complain to a data protection authority. Most of this you can do yourself at any time:</p>
<ul>
<li><b>See and correct</b>: everything you entered is editable in your profile and documents.</li>
<li><b>Export</b>: Settings → Your data → <i>Export my data</i> gives you a complete copy in a machine-readable (JSON) file. Exporting is always free.</li>
<li><b>Delete</b>: you can delete individual uploads and documents, or your whole account from Settings. Account deletion is immediate and permanent.</li>
<li><b>Withdraw AI consent</b>: turn AI off in Settings at any time.</li>
</ul>
<p>For anything else, contact us at <?= $contact ?>. We will respond within one month.</p>

<h2 id="children">10. Children</h2>
<p>The service is not intended for children under 16, and we do not knowingly collect their data.</p>

<h2 id="changes">11. Changes to this policy</h2>
<p>If we make material changes, we will update the date above and let you know by email or in the app before the change takes effect.</p>

<h2 id="contact">12. Contact</h2>
<p><?= e(ucfirst($operator)) ?> · <?= $contact ?>. See also our <a href="<?= url('terms') ?>">terms of use</a>.</p>
</article>
