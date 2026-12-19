<?php
/** @var string $name @var string $label @var mixed $value @var string $type */
$type ??= 'text';
$id ??= 'f_' . preg_replace('/[^a-z0-9_]/i', '_', $name);
$err = errors($name);
$val = $type === 'password' ? '' : old($name, $value ?? '');
$attrs ??= '';
?>
<div class="field <?= $err ? 'has-error' : '' ?> <?= e($class ?? '') ?>">
<?php if ($type === 'checkbox'): ?>
    <label class="check"><input type="hidden" name="<?= e($name) ?>" value="0"><input type="checkbox" id="<?= e($id) ?>" name="<?= e($name) ?>" value="1" <?= $val ? 'checked' : '' ?> <?= $attrs ?>> <span><?= e($label) ?></span></label>
<?php else: ?>
    <label for="<?= e($id) ?>"><?= e($label) ?><?php if (!empty($required)): ?> <span class="muted" aria-hidden="true">*</span><?php endif ?></label>
    <?php if ($type === 'textarea'): ?>
        <textarea class="textarea" id="<?= e($id) ?>" name="<?= e($name) ?>" rows="<?= (int) ($rows ?? 4) ?>" <?= !empty($required) ? 'required' : '' ?> <?= $err ? 'aria-invalid="true" aria-describedby="' . e($id) . '_err"' : '' ?> <?= $attrs ?>><?= e($val) ?></textarea>
    <?php elseif ($type === 'select'): ?>
        <select class="select" id="<?= e($id) ?>" name="<?= e($name) ?>" <?= !empty($required) ? 'required' : '' ?> <?= $attrs ?>>
            <?php foreach ($options as $k => $opt): ?><option value="<?= e($k) ?>" <?= (string) $k === (string) $val ? 'selected' : '' ?>><?= e($opt) ?></option><?php endforeach ?>
        </select>
    <?php else: ?>
        <input class="input" type="<?= e($type) ?>" id="<?= e($id) ?>" name="<?= e($name) ?>" value="<?= e($val) ?>" <?= !empty($required) ? 'required' : '' ?> <?= !empty($placeholder) ? 'placeholder="' . e($placeholder) . '"' : '' ?> <?= $err ? 'aria-invalid="true" aria-describedby="' . e($id) . '_err"' : '' ?> <?= $attrs ?>>
    <?php endif ?>
<?php endif ?>
<?php if ($err): ?><div class="error" id="<?= e($id) ?>_err"><?= e($err) ?></div><?php elseif (!empty($help)): ?><div class="help"><?= e($help) ?></div><?php endif ?>
</div>
