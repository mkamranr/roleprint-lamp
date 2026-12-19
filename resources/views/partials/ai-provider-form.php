<?php /** @var array $s provider view, @var bool $trusted, @var bool $global */ ?>
<div class="form-grid">
    <div class="col-6"><?= field('provider', 'Provider', ['type' => 'select', 'options' => \App\Services\AI\ProviderSettings::PROVIDERS, 'value' => $s['provider'], 'attrs' => 'data-ai-provider']) ?></div>
    <div class="col-6"><?= field('model', 'Model', ['value' => $s['model'], 'help' => 'For Anthropic, leave as ' . \App\Services\AI\AnthropicProvider::DEFAULT_MODEL . ' unless you need another Claude model.']) ?></div>
    <div class="col-6" <?= !$trusted ? 'data-ai-only="openai-compatible"' : '' ?>><?= field('base_url', 'Base URL', ['value' => $s['base_url'], 'placeholder' => 'https://api.openai.com/v1', 'help' => $trusted ? 'Optional for Anthropic. For OpenAI-compatible endpoints, the URL that ends before /chat/completions.' : 'Must be a public HTTPS endpoint that implements /chat/completions.']) ?></div>
    <div class="col-6"><?= field('api_key', 'API key', ['type' => 'password', 'attrs' => 'autocomplete="off"', 'help' => $s['key_mask'] ? 'Saved: ' . $s['key_mask'] . '. Leave blank to keep it.' : 'Stored encrypted. It is never shown again or sent to your browser.']) ?></div>
    <div class="col-4"><?= field('timeout', 'Timeout (seconds)', ['type' => 'number', 'value' => (string) ($s['opts']['timeout'] ?? config('ai.timeout')), 'attrs' => 'min="5" max="120"']) ?></div>
    <div class="col-4" data-ai-only="openai-compatible"><?= field('temperature', 'Temperature (optional)', ['type' => 'number', 'value' => (string) ($s['opts']['temperature'] ?? ''), 'attrs' => 'min="0" max="2" step="0.1"']) ?></div>
    <?php if (!empty($global)): ?><div class="col-4"><?= field('daily_limit', 'Requests per user per day', ['type' => 'number', 'value' => (string) ($s['opts']['daily_limit'] ?? config('ai.daily_limit_hosted')), 'attrs' => 'min="0" max="10000"']) ?></div><?php endif ?>
</div>
