<article class="<?= \App\Core\Auth::check() ? '' : 'mk-section ' ?>legal prose">
<h1>Help</h1>
<p class="lead muted">How to get the most out of <?= e(app_name()) ?>. Can't find an answer? Contact <?= $contact ?>.</p>

<nav class="legal-toc" aria-label="Help topics"><ol>
<li><a href="#start">Getting started</a></li><li><a href="#profile">Your Career Profile</a></li><li><a href="#import">Importing a resume</a></li>
<li><a href="#editor">Editing resumes and versions</a></li><li><a href="#export">Templates and exporting</a></li><li><a href="#match">Job Match Studio</a></li>
<li><a href="#country">Country Lens</a></li><li><a href="#quality">Quality Lab</a></li><li><a href="#applications">Tracking applications</a></li>
<li><a href="#ai">AI suggestions (optional)</a></li><li><a href="#data">Your data and privacy</a></li><li><a href="#faq">Troubleshooting</a></li>
</ol></nav>

<h2 id="start">Getting started</h2>
<p>The idea is simple: describe your career <b>once</b>, in your Career Profile, then create as many resumes from it as you need, each tailored to a job or a country, without retyping anything.</p>
<ol>
<li>Fill in your <b>Career Profile</b> (or <b>import</b> an existing resume to fill it for you).</li>
<li>Go to <b>Resumes → New resume</b> and pick a template. The resume is built from your profile.</li>
<li>Paste a job ad into <b>Job Match</b> to see how well you fit and create a tailored version.</li>
<li>Run the <b>Quality Lab</b>, then <b>export</b> as PDF or Word.</li>
</ol>

<h2 id="profile">Your Career Profile</h2>
<p>The profile holds everything: experience, education, skills, projects, certifications, languages, awards, volunteering and publications. Resumes pick from it, so the profile can be longer and more detailed than any one resume.</p>
<ul>
<li><b>Achievements beat duties.</b> "Cut invoice processing time from 5 days to 2 by automating approvals" is stronger than "Responsible for invoices". The <b>Achievement builder</b> asks a few questions (what you did, how, and the result) and assembles a bullet from your own words.</li>
<li><b>Link skills to evidence.</b> Job Match only counts a skill as proven when something in your history shows it.</li>
<li>The completeness meter on the profile page shows which sections still need attention.</li>
</ul>

<h3>Do I need to fill in everything?</h3>
<p>No. Start with your recent roles and key skills; you can add the rest later. Only include personal details that are relevant to where you are applying.</p>

<h2 id="import">Importing a resume</h2>
<p>Upload a Word (.docx), PDF or plain-text file of up to <?= e((string) round(config('uploads.max_bytes') / 1048576, 1)) ?> MB. The importer splits it into sections and shows each item with a <b>confidence level</b>. Nothing is added to your profile until you review and confirm it.</p>
<ul>
<li>Check low-confidence items carefully, especially dates and job titles.</li>
<li>Scanned PDFs (images of text) cannot be read; you will be told if that is the case. Export a text-based PDF or Word file from the original document instead.</li>
<li>Uploaded files are deleted automatically after <?= (int) config('uploads.retention_days') ?> days, or straight away if you delete them.</li>
</ul>

<h2 id="editor">Editing resumes and versions</h2>
<ul>
<li>Changes save automatically, and the preview on the right shows exactly what the export will look like.</li>
<li>Show, hide and reorder sections, and edit wording for this resume only; your profile stays unchanged.</li>
<li><b>Save version</b> takes a snapshot. Tailoring, country adaptation, imports and restores also create versions automatically, so you can always see what changed and go back. Restoring an old version never deletes newer ones.</li>
<li>If the same resume is open in two tabs, you are warned before one overwrites the other.</li>
</ul>

<h2 id="export">Templates and exporting</h2>
<p>There are sixteen templates. Eleven are single-column and built for online application systems (ATS): Meridian, Executive, Modern Classic, Technical, Graduate, Compact, Banner, Prime, Horizon, Summit and Atlas. Five are more visual and best when a person reads your resume directly: Editorial, Aurora, Ledger, Creative and Contrast. For those, the export menu also offers an ATS-friendly version. You can switch at any time without losing content, and adjust the accent colour, font and spacing.</p>
<ul>
<li><b>PDF</b> is best for sending to people. The text is real text, not an image, so it can be searched and read by software.</li>
<li><b>Word (.docx)</b> is best when a recruiter or portal asks for an editable file. It uses the same template design as the PDF, with the fonts embedded. Google Docs ignores embedded fonts and substitutes its own, so open it in Word or LibreOffice to see the exact design.</li>
<li><b>Plain text</b> is useful for pasting into online application forms.</li>
<li>Before each export, the text is checked to make sure nothing went missing.</li>
</ul>
<p>For online application systems, single-column templates such as Meridian, Modern Classic, Technical or Compact are the safest choice.</p>

<h2 id="match">Job Match Studio</h2>
<p>Paste the full text of a job ad. Job Match lists the skills and requirements it found, shows which ones your profile <b>matches</b> (in your Skills list or shown in a role, project, certification or education, with the evidence), which are only partly there (mentioned in your summary, or related experience), and which are missing. A report is re-checked against your profile every time you open it. Every point links back to your own content, so you can see why.</p>
<p><b>Create tailored version</b> reorders and emphasises what's relevant in a new resume version. It never adds skills or experience you don't have; for gaps, it suggests what to add to your profile <i>if it's true</i>.</p>
<p><b>Do you have this experience?</b> lists the skills the ad asks for that your profile doesn't show yet, as yes/no questions. Answer <b>yes</b> only if it's true, then pick the role or project where you used it and, if you like, write one line about what you did. Then choose where your answers go. <b>Save to my profile</b> adds the skill, the tool on that role or project, and your line as an achievement to your master profile. <b>Use in tailored resume only</b> keeps them with this job match and adds them only to the tailored resume you create from it (tick <b>Add my answers to this resume only</b>); your profile is not changed. They stay in that resume even after <b>Refresh from profile</b>. Spoken languages go to your Languages section. Coverage is recalculated straight away, and tailoring and AI suggestions can then use the new evidence. A <b>no</b> adds nothing; it is remembered for this job and the AI won't ask about it again. Use <b>Add something else</b> for anything the ad mentions that isn't listed (for example, to answer one of the AI's questions), and <b>Re-check match</b> to compare the ad with your profile again after editing it.</p>
<p>To delete a report, use <b>Delete report</b> at the top of it, or the bin icon in <b>Recent analyses</b>. Tailored resumes and applications made from it are kept.</p>
<p>Job Match recognises about 550 common skills, plus <b>your own</b>: every skill in your profile, the tools on your roles and projects, and any <b>Also known as</b> names you give a skill (for example <i>GenAI</i> for Generative AI). If an ad uses a name you don't see matched, add it as an Also known as name on the skill. Reports are checked again every time you open them.</p>
<p>With AI on, <b>Suggest tailoring</b> also lists <b>requirements the automatic check missed</b>, each with the words quoted from the ad (anything it can't quote from the ad is dropped). Tick the ones to add; they appear with an <b>AI</b> tag and in the questions. Open a requirement to remove it again.</p>
<p>The score is a guide to how much of the ad your resume covers, not a prediction of whether you'll be hired.</p>

<h2 id="country">Country Lens</h2>
<p>Resume conventions differ: length, photos, personal details, date formats, spelling and section names. Country Lens covers <?= e(implode(', ', array_column(\App\Services\CountryPacks::all(), 'name'))) ?>. Choose a country to see its guidance and adapt a resume, which creates a new version you can review.</p>
<p>This is general guidance on common practice, not legal or immigration advice, and employers vary. Guidance marked "draft" has not yet been checked by a local expert.</p>

<h2 id="quality">Quality Lab</h2>
<p>Open a resume and choose <b>Quality Lab</b>. It checks for common problems: missing contact details, weak or duty-only bullets, inconsistent dates, very long bullets, spelling style, length for your target country, and formatting that application software often reads badly. Each finding explains why it matters and how to fix it.</p>
<p>Passing every check doesn't guarantee any particular result. Software used by employers varies, so treat the Lab as a careful second pair of eyes, not a promise.</p>

<h2 id="applications">Tracking applications</h2>
<p>Keep each application with the job ad, the resume version you sent, a cover letter, contacts, notes and dates. Move it through <i>Planned → Applied → Interview → Offer</i> (or <i>Rejected</i>/<i>Archived</i>) on the board. Because the exact resume version is linked, you can always see what an employer received.</p>

<h2 id="ai">AI suggestions (optional)</h2>
<p>If your site administrator has enabled it, you can turn on AI in <b>Settings → AI assistance</b> (until then, AI buttons such as <b>Suggest tailoring</b> are replaced by a note saying what is missing). It can suggest clearer wording for a bullet or summary, draft a cover letter from your profile and a job ad, or list likely interview questions. In <b>Job Match Studio</b> it can suggest how to reword your existing achievements for a job, and give honest advice on requirements you haven't shown; in <b>Country Lens</b> it can suggest wording that suits the target country. You tick the suggestions you want, and they are applied only when you create the tailored resume or apply the country changes.</p>
<ul>
<li>You always see what will be sent first, and confirm. Contact details are removed, and you can hide employer names.</li>
<li>Suggestions that add figures or skills not found in your profile are thrown away automatically. Still read each suggestion: it's your name on the resume.</li>
<li>Accepting a suggestion saves a new version, so you can undo it.</li>
<li>There is a daily limit. You can add your own provider key in Settings for a higher limit.</li>
</ul>
<p>Everything else in <?= e(app_name()) ?> works fully without AI.</p>

<h2 id="data">Your data and privacy</h2>
<ul>
<li><b>Export everything</b>: Settings → Your data → <i>Export my data</i> downloads all your information as a JSON file.</li>
<li><b>Delete your account</b>: at the bottom of Settings. It is immediate and permanent.</li>
<li><b>Sign out everywhere</b>: Settings → Password &amp; sessions.</li>
</ul>
<p>Read the full <a href="<?= url('privacy') ?>">privacy policy</a> and <a href="<?= url('terms') ?>">terms of use</a>.</p>

<h2 id="faq">Troubleshooting</h2>
<h3>I didn't get the verification or password-reset email</h3>
<p>Check your spam folder and wait a few minutes. You can request a new email; the old link stops working. If nothing arrives, contact <?= $contact ?>.</p>
<h3>"This resume was changed in another tab or device"</h3>
<p>The same resume was edited somewhere else since you opened it. Choose <b>Load latest</b> to continue from the newest copy, or <b>Keep my version</b> to save what you see over it. Changes from the other copy are kept only if they were saved as a version.</p>
<h3>My PDF has more pages than expected</h3>
<p>In the editor's design panel, set density to <b>Compact</b>, hide older or less relevant items, or shorten long bullets. Quality Lab tells you the usual length for your target country.</p>
<h3>The import missed or mixed up some sections</h3>
<p>Unusual layouts (tables, text boxes, columns) are hard to read reliably. Correct the items on the review screen before confirming, or add them directly in your profile.</p>
<h3>I see "Down for maintenance"</h3>
<p>The site is being updated. Your saved work is safe; try again in a few minutes.</p>
</article>
