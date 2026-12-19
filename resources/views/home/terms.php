<article class="mk-section legal prose">
<?php include __DIR__ . '/../partials/legal-setup.php'; ?>
<h1>Terms of use</h1>
<p class="muted">Last updated <?= e($updated) ?></p>

<p>These terms are an agreement between you and <?= e($operator) ?> for your use of <?= e(app_name()) ?> (the "service"). By creating an account you accept them. Please also read the <a href="<?= url('privacy') ?>">privacy policy</a>, which explains how your data is handled.</p>

<h2>1. The service</h2>
<p><?= e(app_name()) ?> is a tool for organising your career history and producing resumes, cover letters and job applications. It gives suggestions and checks; you decide what to use and you are responsible for the documents you send to employers.</p>
<p>The service is currently offered free of charge as early access. Features may change while it develops. If paid plans are introduced, we will tell you in advance and you will never be charged without agreeing to it. Exporting your own data and deleting your account will always be free.</p>

<h2>2. Your account</h2>
<ul>
<li>You must be at least 16 years old and give a real email address.</li>
<li>Keep your password private. You are responsible for activity on your account; tell us promptly at <?= $contact ?> if you think someone else has used it.</li>
<li>One person per account. Accounts may not be sold or transferred.</li>
</ul>

<h2>3. Your content</h2>
<p>You own everything you enter or upload. You give us permission to store, process and display it only as needed to provide the service to you (for example to show previews, create exports and run the checks you ask for). This permission ends when you delete the content or your account, apart from the short time it may remain in backups.</p>
<p>You confirm you have the right to upload what you add. Do not upload other people's personal data (for example a friend's resume) without their permission.</p>

<h2>4. Honest use</h2>
<p>The service is designed to present real experience well, never to invent it. You agree not to use it to:</p>
<ul>
<li>create false qualifications, employers, job titles, dates or achievements, or impersonate someone;</li>
<li>break the law or the rights of others, or send spam;</li>
<li>attack, overload, scrape or try to gain unauthorised access to the service or other accounts;</li>
<li>get around usage limits, for example on AI features.</li>
</ul>
<p>We may suspend or close accounts that break these rules, and will tell you why unless the law or security prevents it.</p>

<h2>5. No guarantees about outcomes</h2>
<ul>
<li>No tool can guarantee an interview or a job. Match scores and quality checks are guidance based on the text you provide.</li>
<li>"ATS readability" checks test common, well-documented formatting issues. Applicant tracking systems differ and change, so we do not promise how any particular system or employer will read your document.</li>
<li>Country guidance describes common conventions. It is general information, not legal, immigration or employment advice, and local practice varies by employer and industry.</li>
<li>AI suggestions can be wrong. They are clearly marked, and you choose whether to accept each one. Always check that a suggestion is true before you use it.</li>
</ul>

<h2>6. Availability and changes</h2>
<p>We aim to keep the service available and your data safe, including regular backups, but we cannot promise uninterrupted access. We may need maintenance windows, and we may change or discontinue features. If we decide to close the service, we will give at least 30 days' notice so you can export your data.</p>

<h2>7. Ending your use</h2>
<p>You can stop using the service and delete your account at any time from Settings. We may end these terms if you seriously or repeatedly break them.</p>

<h2>8. Liability</h2>
<p>The service is provided "as is". To the extent the law allows, we are not liable for indirect or consequential losses, such as a missed job opportunity, or for losses caused by content you chose to send. Nothing in these terms limits liability that cannot be limited by law, or your statutory rights as a consumer.</p>

<h2>9. Changes to these terms</h2>
<p>If we make material changes, we will update the date above and let you know by email or in the app before the changes take effect. If you do not agree, you can delete your account before then.</p>

<h2>10. Law and contact</h2>
<p><?= $jurisdiction !== '' ? 'These terms are governed by the laws of ' . e($jurisdiction) . '.' : 'These terms are governed by the laws of the place where the operator is established.' ?> Questions: <?= $contact ?>.</p>
</article>
