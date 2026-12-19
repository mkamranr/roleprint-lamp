<?php

declare(strict_types=1);

namespace App\Core;

final class Response
{
    public function __construct(
        public string $body = '',
        public int $status = 200,
        public array $headers = [],
        public ?string $file = null,
    ) {
    }

    public static function html(string $html, int $status = 200): self
    {
        return new self($html, $status, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    public static function json(mixed $data, int $status = 200): self
    {
        return new self(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $status, ['Content-Type' => 'application/json']);
    }

    public static function redirect(string $to, int $status = 302): self
    {
        $target = preg_match('#^https?://#', $to) ? $to : url($to);
        return new self('', $status, ['Location' => $target]);
    }

    public static function download(string $content, string $filename, string $mime): self
    {
        $safe = preg_replace('/[^A-Za-z0-9._ -]/', '', $filename) ?: 'download';
        return new self($content, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'attachment; filename="' . $safe . '"',
            'Content-Length' => (string) strlen($content),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Streams a file from disk (used for large downloads such as backups). */
    public static function file(string $path, string $filename, string $mime): self
    {
        $safe = preg_replace('/[^A-Za-z0-9._ -]/', '', $filename) ?: 'download';
        return new self('', 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'attachment; filename="' . $safe . '"',
            'Content-Length' => (string) filesize($path),
            'Cache-Control' => 'private, no-store',
        ], $path);
    }

    public function withInput(array $input): self
    {
        unset($input['password'], $input['password_confirmation'], $input['current_password'], $input['_token']);
        Session::flash('_old_input', $input);
        return $this;
    }

    public function withErrors(array $errors): self
    {
        Session::flash('_errors', $errors);
        return $this;
    }

    public function with(string $key, string $message): self
    {
        Session::flash($key, $message);
        return $this;
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        if ($this->file !== null) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            readfile($this->file);
            return;
        }
        echo $this->body;
    }
}
