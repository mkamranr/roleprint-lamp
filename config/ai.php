<?php

return [
    // Global kill switch. Even when true, AI is only available once a provider is configured and the user opts in.
    'enabled' => (bool) env('AI_ENABLED', true),
    // Requests per user per day on the operator's (global) provider, and on a user's own key.
    'daily_limit_hosted' => (int) env('AI_DAILY_LIMIT', 20),
    'daily_limit_own_key' => (int) env('AI_DAILY_LIMIT_OWN_KEY', 200),
    'per_minute' => 6,
    'timeout' => (int) env('AI_TIMEOUT', 60),
    'max_output_tokens' => 2000,
    // Users may add their own provider key in Settings.
    'allow_user_keys' => (bool) env('AI_ALLOW_USER_KEYS', true),
];
