<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Rule-string validator: ['email' => 'required|email|max:190'].
 * Supported: required, nullable, email, url, min:n, max:n, in:a,b, date, month, confirmed, int, bool.
 */
final class Validator
{
    public static function validate(array $data, array $rules, array $labels = []): array
    {
        $errors = [];
        $clean = [];
        foreach ($rules as $field => $ruleString) {
            $value = $data[$field] ?? null;
            if (is_string($value)) {
                $value = trim($value);
            }
            $label = $labels[$field] ?? ucfirst(str_replace('_', ' ', $field));
            $ruleList = explode('|', $ruleString);
            $empty = $value === null || $value === '' || $value === [];

            if ($empty) {
                if (in_array('required', $ruleList, true)) {
                    $errors[$field][] = "$label is required.";
                }
                $clean[$field] = in_array('bool', $ruleList, true) ? 0 : null;
                continue;
            }

            foreach ($ruleList as $rule) {
                [$name, $arg] = array_pad(explode(':', $rule, 2), 2, null);
                $error = match ($name) {
                    'email' => filter_var($value, FILTER_VALIDATE_EMAIL) ? null : "$label must be a valid email address.",
                    'url' => self::isUrl((string) $value) ? null : "$label must be a valid URL starting with http:// or https://.",
                    'min' => mb_strlen((string) $value) >= (int) $arg ? null : "$label must be at least $arg characters.",
                    'max' => mb_strlen((string) $value) <= (int) $arg ? null : "$label may not be longer than $arg characters.",
                    'in' => in_array((string) $value, explode(',', (string) $arg), true) ? null : "$label has an invalid value.",
                    'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value) && strtotime((string) $value) ? null : "$label must be a valid date.",
                    'month' => preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $value) ? null : "$label must be a month (YYYY-MM).",
                    'confirmed' => ($data[$field . '_confirmation'] ?? null) === $value ? null : "$label confirmation does not match.",
                    'int' => filter_var($value, FILTER_VALIDATE_INT) !== false ? null : "$label must be a whole number.",
                    default => null,
                };
                if ($error) {
                    $errors[$field][] = $error;
                    break;
                }
            }
            if (in_array('bool', $ruleList, true)) {
                $value = in_array($value, [1, '1', true, 'on', 'true'], true) ? 1 : 0;
            } elseif (in_array('int', $ruleList, true)) {
                $value = (int) $value;
            }
            $clean[$field] = $value;
        }
        if ($errors) {
            throw new ValidationException($errors);
        }
        return $clean;
    }

    private static function isUrl(string $value): bool
    {
        return (bool) filter_var($value, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $value);
    }
}
