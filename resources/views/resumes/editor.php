<?php $rid = (int) $resume['id']; ?>
<div class="editor" data-editor>
    <h1 class="sr-only">Editing <?= e($resume['title']) ?></h1>
    <script type="application/json" id="editor-data"><?= json_out([
        'resumeId' => $rid,
        'revision' => (int) $resume['revision'],
        'content' => $content,
        'templates' => array_map(fn ($t) => ['name' => $t['name'], 'ats' => $t['ats_level'], 'accent' => $t['default_accent'], 'font' => $t['default_font'], 'style' => $t['style']], $templates),
        'writing' => $writing,
        'ai' => ($aiStatus = \App\Services\AI\AIService::status(\App\Core\Auth::id()))['available'] ? ['available' => true, 'redact' => false, 'urls' => ['preview' => url('ai/preview'), 'run' => url('ai/run'), 'accepted' => url('ai/accepted')]] : ['available' => false],
        'urls' => [
            'autosave' => url("resumes/$rid/autosave"),
            'render' => url("resumes/$rid/render"),
            'rename' => url("resumes/$rid/rename"),
            'snapshot' => url("resumes/$rid/snapshot"),
            'state' => url("resumes/$rid/state"),
        ],
    ]) ?></script>

    <header class="editor-bar">
        <a class="icon-btn" href="<?= url('resumes') ?>" aria-label="Back to My Resumes"><?= icon('arrow-left', 18) ?></a>
        <label class="sr-only" for="resume-title">Resume name</label>
        <input class="title-input" id="resume-title" value="<?= e($resume['title']) ?>" maxlength="160" data-rename>
        <span class="save-status saved" data-save-status role="status" aria-live="polite"><?= icon('check-circle', 14) ?> <span>Saved</span></span>
        <?php if ($country): ?><a class="badge badge-info" href="<?= url("resumes/$rid/country") ?>" title="Country Lens"><?= \App\Services\CountryPacks::flag($country['code']) ?> <?= e($country['name']) ?></a><?php else: ?><a class="badge" href="<?= url("resumes/$rid/country") ?>"><?= icon('globe', 12) ?> Set market</a><?php endif ?>
        <?php if (!empty($jobMatch)): $jc = (int) $jobMatch['coverage']; ?><a class="badge <?= $jc >= 70 ? 'badge-success' : ($jc >= 45 ? 'badge-warning' : 'badge-danger') ?>" href="<?= url("job-match/{$jobMatch['report_id']}") ?>" data-job-coverage title="How much of the job description this version covers (visible content only). Updates as you edit.">Job match <strong data-job-coverage-value><?= $jc ?>%</strong></a><?php endif ?>
        <span class="spacer"></span>
        <button class="icon-btn" type="button" data-undo aria-label="Undo" title="Undo (Ctrl+Z)" disabled><?= icon('undo', 18) ?></button>
        <button class="icon-btn" type="button" data-redo aria-label="Redo" title="Redo (Ctrl+Shift+Z)" disabled><?= icon('redo', 18) ?></button>
        <button class="btn btn-secondary btn-sm" type="button" data-snapshot title="Save an immutable version"><?= icon('history', 15) ?> Save version</button>
        <a class="btn btn-secondary btn-sm" href="<?= url("resumes/$rid/quality") ?>"><?= icon('flask', 15) ?> Quality Lab</a>
        <details class="menu">
            <summary class="btn btn-primary btn-sm"><?= icon('download', 15) ?> Export <?= icon('chevron-down', 14) ?></summary>
            <div class="dropdown">
                <a href="<?= url("resumes/$rid/export/pdf") ?>" data-export><?= icon('file', 15) ?><span>PDF<span class="desc">Text-based, matches the preview</span></span></a>
                <a href="<?= url("resumes/$rid/export/docx") ?>" data-export><?= icon('file', 15) ?><span>Word (DOCX)<span class="desc">Editable, same design as the PDF; best when employers request Word</span></span></a>
                <a href="<?= url("resumes/$rid/export/txt") ?>" data-export><?= icon('text', 15) ?><span>Plain text<span class="desc">For pasting into application forms</span></span></a>
                <a href="<?= url("resumes/$rid/export/pdf", ['ats' => 1]) ?>" data-export data-ats-alt hidden><?= icon('shield', 15) ?><span>PDF — ATS alternative<span class="desc">Same content in a single-column layout</span></span></a>
                <div class="sep"></div>
                <a href="<?= url("resumes/$rid/export/json") ?>"><?= icon('download', 15) ?><span>Version data (JSON)</span></a>
            </div>
        </details>
        <details class="menu">
            <summary class="icon-btn" aria-label="More actions"><?= icon('more', 18) ?></summary>
            <div class="dropdown">
                <a href="<?= url("resumes/$rid/versions") ?>"><?= icon('history', 15) ?> Version history (<?= (int) $versionCount ?>)</a>
                <a href="<?= url("resumes/$rid/compare") ?>"><?= icon('compare', 15) ?> Compare versions</a>
                <a href="<?= url("resumes/$rid/country") ?>"><?= icon('globe', 15) ?> Country Lens</a>
                <a href="<?= url("resumes/$rid/preview") ?>" target="_blank" rel="noopener"><?= icon('eye', 15) ?> Open preview in new tab</a>
                <div class="sep"></div>
                <form method="post" action="<?= url("resumes/$rid/refresh") ?>"><?= csrf_field() ?><input type="hidden" name="mode" value="add"><button type="submit"><?= icon('refresh', 15) ?><span>Add new profile entries<span class="desc">Pulls in roles, skills etc. added since</span></span></button></form>
                <form method="post" action="<?= url("resumes/$rid/refresh") ?>" data-confirm="Replace this version's entries with the current Career Profile wording? Your current state is saved in version history first."><?= csrf_field() ?><input type="hidden" name="mode" value="replace"><button type="submit"><?= icon('refresh', 15) ?><span>Refresh all from profile<span class="desc">Overwrites wording in this version</span></span></button></form>
                <form method="post" action="<?= url("resumes/$rid/duplicate") ?>"><?= csrf_field() ?><button type="submit"><?= icon('copy', 15) ?> Duplicate</button></form>
            </div>
        </details>
    </header>
    <div class="conflict-bar" data-conflict role="alert"><?= icon('alert', 18) ?><span>This resume was changed in another tab or device.</span><button class="btn btn-secondary btn-sm" type="button" data-conflict-load>Load latest</button><button class="btn btn-ghost btn-sm" type="button" data-conflict-keep>Keep my version</button></div>

    <div class="editor-tabs" role="tablist" aria-label="Editor panels">
        <button type="button" role="tab" data-tab="left" aria-selected="false">Sections</button>
        <button type="button" role="tab" data-tab="right" aria-selected="true">Edit</button>
        <button type="button" role="tab" data-tab="center" aria-selected="false">Preview</button>
    </div>

    <div class="editor-body">
        <nav class="editor-pane editor-left" data-pane="left" aria-label="Resume sections">
            <p class="panel-title">Sections</p>
            <ul class="sec-list" data-section-list></ul>
            <p class="small muted" style="padding:0 6px">Drag, or use the arrows, to reorder. The eye hides a section in this version only.</p>
            <p class="panel-title mt-3">Document</p>
            <ul class="sec-list" data-fixed-list></ul>
        </nav>

        <section class="editor-pane editor-center" data-pane="center" aria-label="Live preview">
            <div class="preview-tools">
                <?= icon('eye', 15) ?> Live preview — same renderer as the PDF
                <span class="spacer"></span>
                <label class="sr-only" for="zoom">Zoom</label>
                <select class="select" id="zoom" data-zoom style="height:30px;width:auto;font-size:.8rem"><option value="fit" selected>Fit width</option><option value="0.75">75%</option><option value="0.9">90%</option><option value="1">100%</option><option value="1.15">115%</option></select>
            </div>
            <iframe class="preview-frame" title="Resume preview" data-preview sandbox="allow-same-origin"></iframe>
        </section>

        <aside class="editor-pane editor-right tab-active" data-pane="right" aria-label="Section settings">
            <div data-panel-root></div>
        </aside>
    </div>
</div>
