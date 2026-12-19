<section class="mk-hero">
    <div>
        <span class="eyebrow"><?= icon('sparkles', 15) ?> Career profile + resume studio</span>
        <h1>One career profile.<br><span class="accent">Every application, tailored honestly.</span></h1>
        <p class="sub">Keep your complete career history once. Create targeted resumes for each role and country, see exactly which requirements your experience supports — and export clean DOCX and PDF files.</p>
        <div class="row wrap">
            <?php if ($signedIn): ?>
                <a class="btn btn-primary btn-lg" href="<?= url('dashboard') ?>">Open your dashboard <?= icon('arrow-right', 18) ?></a>
            <?php else: ?>
                <a class="btn btn-primary btn-lg" href="<?= url('register') ?>">Start free <?= icon('arrow-right', 18) ?></a>
                <?php if (config('app.demo_mode')): ?><form method="post" action="<?= url('demo') ?>"><?= csrf_field() ?><button class="btn btn-secondary btn-lg" type="submit">Try the demo</button></form><?php endif ?>
            <?php endif ?>
        </div>
        <p class="small muted mt-2"><?= icon('shield', 14) ?> Works without AI · Never invents experience · Delete your data any time</p>
    </div>
    <img class="shot" src="<?= asset('img/logo-full.webp') ?>" alt="<?= e(app_name()) ?> logo" style="padding:30px 40px">
</section>

<section class="mk-section" id="features">
    <h2>Built around evidence, not keyword stuffing</h2>
    <p class="lead">Career DNA → Job Match → Country Lens → Quality Lab → Application Pack</p>
    <div class="flow"><span>Career DNA</span><?= icon('arrow-right', 16) ?><span>Job Match</span><?= icon('arrow-right', 16) ?><span>Country Lens</span><?= icon('arrow-right', 16) ?><span>Quality Lab</span><?= icon('arrow-right', 16) ?><span>Application Pack</span></div>
    <div class="grid grid-3">
        <?php foreach ([
            ['fingerprint', '', 'Career DNA', 'A structured master profile — roles, achievements, projects, skills and evidence — maintained once and reused everywhere.'],
            ['history', 'violet', 'Traceable versions', 'Every resume knows where it came from: profile, import, job tailoring, country adaptation or manual edits. Revert without losing history.'],
            ['target', 'green', 'Explainable Job Match', 'Paste a job description to see supported matches, partial matches and real gaps — each linked to the profile entry that proves it.'],
            ['globe', 'orange', 'Country Lens', 'Market-aware guidance for section order, terminology, dates, spelling and personal details — with the reasoning shown.'],
            ['flask', '', 'Quality & ATS readability lab', 'Plain-text extraction preview, heading and date checks, layout-risk warnings and export validation. No false promises.'],
            ['shield', 'violet', 'Privacy first', 'Manual mode by default. Optional AI only with consent and redaction. Your data is never used for training.'],
        ] as [$ic, $tone, $h, $p]): ?>
            <div class="card feature"><div class="tile-icon <?= $tone ?>"><?= icon($ic, 22) ?></div><h3><?= e($h) ?></h3><p><?= e($p) ?></p></div>
        <?php endforeach ?>
    </div>
</section>

<section class="mk-section" id="templates" style="background:var(--bg);max-width:none">
    <div style="max-width:1136px;margin:0 auto">
        <h2 style="text-align:center">Templates with honest labels</h2>
        <p class="lead">Eleven ATS-oriented single-column designs, plus expressive two-column layouts for direct sharing — each with a clear parsing-risk label and an ATS alternative.</p>
        <div class="grid grid-4">
            <?php foreach ($templates as $slug => $t): ?>
                <div class="card"><div class="row between"><h3><?= e($t['name']) ?></h3><span class="badge <?= $t['ats_level'] === 'strong' ? 'badge-success' : ($t['ats_level'] === 'moderate' ? 'badge-warning' : 'badge-danger') ?>"><?= $t['ats_level'] === 'strong' ? 'ATS-oriented' : ucfirst($t['ats_level']) . ' ATS' ?></span></div><p class="small muted mt-1 mb-0"><?= e($t['style']) ?> · <?= e($t['use']) ?></p></div>
            <?php endforeach ?>
        </div>
    </div>
</section>

<section class="mk-section" id="privacy">
    <div class="grid grid-2" style="align-items:center">
        <div>
            <h2 style="font-size:1.8rem">AI is optional. Honesty isn't.</h2>
            <p class="text-2 mt-2">Everything — editing, templates, matching, country guidance, quality checks and exports — works without any AI provider. When AI assistance is enabled, you see what will be sent, can redact contact details first, and approve every suggestion.</p>
            <ul class="checklist mt-2">
                <li><span class="done"><?= icon('check', 16) ?></span> Never invents employers, degrees, dates, skills or metrics</li>
                <li><span class="done"><?= icon('check', 16) ?></span> Partial matches are never upgraded to claims of expertise</li>
                <li><span class="done"><?= icon('check', 16) ?></span> No “100% ATS approved” or “guaranteed interview” claims</li>
                <li><span class="done"><?= icon('check', 16) ?></span> Export or permanently delete your data at any time, free</li>
            </ul>
        </div>
        <div class="card tinted">
            <h3>Country packs at launch</h3>
            <div class="chips mt-2"><?php foreach ($countries as $c): ?><span class="chip neutral"><?= \App\Services\CountryPacks::flag($c['code']) ?> <?= e($c['name']) ?></span><?php endforeach ?></div>
            <p class="small muted mt-2 mb-0">Guidance only — employer, sector and application instructions always take precedence.</p>
        </div>
    </div>
</section>

<section class="mk-section faq" id="faq" style="max-width:820px">
    <h2>Questions</h2>
    <details><summary>Will my resume pass every ATS?</summary><p>No tool can guarantee that — systems differ by vendor and employer configuration. We optimise for machine-readable structure and human readability, show you a plain-text extraction preview, and flag layout risks.</p></details>
    <details><summary>Can I import my existing resume?</summary><p>Yes: DOCX, text-based PDF and TXT. You review every extracted field (with confidence indicators) before anything is saved. Scanned image-only PDFs are detected and explained — OCR isn't supported yet.</p></details>
    <details><summary>What is a “coverage” score?</summary><p>It's a transparent indicator of how many identified job requirements are supported by evidence in your profile, with the weighting shown. It does not predict hiring success.</p></details>
    <details><summary>Is my data used to train AI?</summary><p>No. Resume content is never used for model training. AI features are off unless you or your administrator enable them, and they require your consent each time content is sent.</p></details>
</section>

<section class="mk-section"><div class="band"><div><h2>Your career. Your story. Your next move.</h2><p>Set up your Career DNA in minutes — import an old resume or start fresh.</p></div><a class="btn btn-lg" style="background:#fff;color:var(--navy)" href="<?= url($signedIn ? 'dashboard' : 'register') ?>">Get started <?= icon('arrow-right', 18) ?></a></div></section>
