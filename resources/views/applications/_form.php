<?php $a = $a ?? []; $val = fn ($k, $d = '') => old($k, $a[$k] ?? $d); ?>
<div class="form-grid">
    <div class="col-4"><?= field('company', 'Company', ['required' => true, 'value' => $val('company')]) ?></div>
    <div class="col-4"><?= field('job_title', 'Job title', ['required' => true, 'value' => $val('job_title')]) ?></div>
    <div class="col-4"><?= field('status', 'Status', ['type' => 'select', 'options' => $statuses, 'value' => $val('status', 'planned')]) ?></div>
    <div class="col-4"><?= field('country_code', 'Country', ['type' => 'select', 'options' => ['' => '—'] + $countries, 'value' => $val('country_code')]) ?></div>
    <div class="col-4"><?= field('applied_at', 'Applied date', ['type' => 'date', 'value' => $val('applied_at')]) ?></div>
    <div class="col-4"><?= field('resume_id', 'Resume used', ['type' => 'select', 'options' => ['' => '—'] + array_column($resumes, 'title', 'id'), 'value' => (string) $val('resume_id')]) ?></div>
    <?php if (!empty($full)): ?>
    <div class="col-12"><?= field('cover_letter', 'Cover letter', ['type' => 'textarea', 'rows' => 8, 'value' => $val('cover_letter'), 'help' => 'Keep your own draft here. Only claims you can support.']) ?></div>
    <div class="col-12"><?= field('notes', 'Notes', ['type' => 'textarea', 'rows' => 4, 'value' => $val('notes'), 'help' => 'Contacts, interview dates, follow-ups.']) ?></div>
    <?php endif ?>
</div>
