<div class="page-head"><div><h1>Import a resume</h1><p class="lead">Upload an existing resume. We'll extract what we can, show our confidence, and you confirm everything before it's saved.</p></div></div>
<div class="grid grid-main">
    <div class="card">
        <form method="post" action="<?= url('import') ?>" enctype="multipart/form-data" data-dropzone>
            <?= csrf_field() ?>
            <label for="resume" class="<?= errors('resume') ? 'has-error' : '' ?>" style="display:block;border:2px dashed var(--border-strong);border-radius:14px;padding:44px 20px;text-align:center;cursor:pointer;background:var(--surface-2)">
                <span class="tile-icon violet" style="width:56px;height:56px;border-radius:16px;margin:0 auto 12px"><?= icon('cloud-upload', 28) ?></span>
                <strong style="display:block;font-size:1.05rem">Choose a file or drag it here</strong>
                <span class="small muted">DOCX, text-based PDF or TXT · up to <?= e($maxMb) ?> MB · max <?= (int) config('uploads.max_pdf_pages') ?> PDF pages</span>
                <span class="small" data-file-name style="display:block;margin-top:8px;font-weight:600"></span>
            </label>
            <input class="sr-only" type="file" id="resume" name="resume" accept=".docx,.pdf,.txt,application/pdf,text/plain,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required>
            <?php if (errors('resume')): ?><div class="alert alert-error mt-2" role="alert"><?= icon('alert-circle') ?><div><?= e(errors('resume')) ?></div></div><?php endif ?>
            <div class="form-actions mt-2"><button class="btn btn-primary btn-lg" type="submit"><?= icon('upload', 17) ?> Upload &amp; extract</button></div>
        </form>
    </div>
    <aside class="stack">
        <div class="card tinted"><h2 class="h-card row" style="gap:8px"><?= icon('shield', 18) ?> Safe &amp; private</h2>
            <ul class="small text-2 mt-1" style="padding-left:18px">
                <li>Files are checked for type, signature and size; macros and embedded objects are never opened.</li>
                <li>The original is stored privately for <?= (int) $retention ?> days so you can re-check, then deleted automatically. You can delete it now at any time.</li>
                <li>Scanned image-only PDFs can't be read yet (no OCR) — we'll tell you if that's the case.</li>
                <li>Password-protected files are rejected.</li>
            </ul></div>
        <div class="card"><div class="card-head"><h2>Previous uploads</h2></div>
            <?php if (!$uploads): ?><p class="small muted mb-0">None.</p><?php else: ?><ul class="list">
                <?php foreach ($uploads as $u): ?><li class="list-item"><div class="grow"><span class="title"><?= e($u['original_filename']) ?></span><span class="sub"><?= e(ucfirst($u['status'])) ?> · <?= round($u['size_bytes'] / 1024) ?> KB · <?= e(time_ago($u['created_at'])) ?></span></div>
                    <?php if ($u['status'] === 'parsed' || $u['status'] === 'imported'): ?><a class="btn btn-ghost btn-sm" href="<?= url("import/{$u['id']}/review") ?>">Review</a><?php endif ?>
                    <form method="post" action="<?= url("import/{$u['id']}/delete") ?>" data-confirm="Delete the original file and its extracted data?"><?= csrf_field() ?><button class="btn btn-ghost btn-sm btn-icon" aria-label="Delete upload"><?= icon('trash', 15) ?></button></form></li>
                <?php endforeach ?></ul><?php endif ?>
        </div>
    </aside>
</div>
