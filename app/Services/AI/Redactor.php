<?php

declare(strict_types=1);

namespace App\Services\AI;

/**
 * Removes personal identifiers before anything leaves the server (spec §7.3, §11).
 * Contact details are never included in prompts; this also scrubs any that appear inside free text,
 * and optionally swaps employer names for placeholders that are restored in the response.
 */
final class Redactor
{
    /** @var array<string,string> real => placeholder */
    private array $map = [];

    public function __construct(private readonly array $personal = [])
    {
    }

    public function addOrg(string $org): void
    {
        $org = trim($org);
        if ($org !== '' && !isset($this->map[$org])) {
            $this->map[$org] = 'Employer ' . chr(65 + count($this->map) % 26);
        }
    }

    public function apply(string $text): string
    {
        $text = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email]', $text) ?? $text;
        $text = preg_replace('#\b(?:https?://|www\.)\S+#i', '[link]', $text) ?? $text;
        $text = preg_replace('/(?<![\w.])\+?\d[\d ()\-.]{7,}\d(?![\w.])/', '[phone]', $text) ?? $text;
        foreach ($this->personal as $value) {
            $value = trim((string) $value);
            if (mb_strlen($value) >= 3) {
                $text = str_ireplace($value, '[name]', $text);
            }
        }
        // Longest names first so "Acme Labs" is replaced before "Acme".
        $orgs = array_keys($this->map);
        usort($orgs, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        foreach ($orgs as $org) {
            $text = str_ireplace($org, $this->map[$org], $text);
        }
        return $text;
    }

    public function restore(string $text): string
    {
        foreach ($this->map as $org => $placeholder) {
            $text = str_replace($placeholder, $org, $text);
        }
        return $text;
    }

    /** Puts the user's own name back where the model kept the [name] placeholder (it never saw the real one). */
    public function restoreName(string $text): string
    {
        $name = trim((string) ($this->personal[0] ?? ''));
        return $name !== '' ? str_replace('[name]', $name, $text) : $text;
    }

    public function orgCount(): int
    {
        return count($this->map);
    }
}
