<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Core\App;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Kernel;
use App\Core\Request;
use App\Services\DocumentText;
use Dompdf\Dompdf;
use Tests\TestCase;

/** Spec §16.1: import tests with valid, malformed, encrypted, oversized and image-only files. */
final class ImportFilesTest extends TestCase
{
    private array $tmp = [];

    protected function tearDown(): void
    {
        foreach ($this->tmp as $f) {
            @unlink($f);
        }
        foreach (Database::select('SELECT stored_filename FROM uploads') as $u) {
            @unlink(storage_path('private/uploads/' . $u['stored_filename']));
        }
    }

    private function file(string $bytes): string
    {
        $f = tempnam(sys_get_temp_dir(), 'rpi');
        file_put_contents($f, $bytes);
        return $this->tmp[] = $f;
    }

    /** @return array{0:int,1:?string} status and the first validation error, if any */
    private function upload(array $user, string $name, string $path, ?int $size = null): array
    {
        $req = new Request('POST', '/import', [], ['_token' => Csrf::token()], ['resume' => ['name' => $name, 'type' => 'application/octet-stream', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => $size ?? filesize($path)]], ['REQUEST_METHOD' => 'POST', 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'roleprint.test']);
        Auth::actingAs($user);
        $router = require dirname(__DIR__, 2) . '/routes/web.php';
        $res = (new Kernel($router))->handle($req);
        Auth::actingAs(null);
        $errors = $_SESSION['_flash_next']['_errors'] ?? [];
        $_SESSION['_flash_next'] = [];
        return [$res->status, $errors['resume'][0] ?? null];
    }

    private function pdf(string $html, ?string $password = null): string
    {
        $d = new Dompdf(['isRemoteEnabled' => false]);
        $d->loadHtml($html);
        $d->render();
        if ($password !== null) {
            $d->getCanvas()->get_cpdf()->setEncryption($password, $password . '-owner');
        }
        return $this->file((string) $d->output());
    }

    public function test_valid_text_pdf_and_docx_are_parsed(): void
    {
        $u = $this->user('a@example.com', false);
        App::setConfig('uploads.imports_per_minute', 50);
        [$s, $err] = $this->upload($u, 'cv.pdf', $this->pdf('<h1>Jordan Lee</h1><p>jordan@example.com</p><h2>Experience</h2><p>Designer, Brightpay</p><p>2021 - Present</p>'));
        $this->assertSame(302, $s);
        $this->assertNull($err);

        $word = new \PhpOffice\PhpWord\PhpWord();
        $sec = $word->addSection();
        foreach (['Jordan Lee', 'jordan@example.com', 'EXPERIENCE', 'Designer, Brightpay', 'Mar 2021 – Present', 'SKILLS', 'Figma, Prototyping'] as $line) {
            $sec->addText($line);
        }
        $docx = $this->file('');
        \PhpOffice\PhpWord\IOFactory::createWriter($word, 'Word2007')->save($docx);
        [$s, $err] = $this->upload($u, 'cv.docx', $docx);
        $this->assertSame(302, $s);
        $this->assertNull($err);
        $this->assertSame(2, (int) Database::value("SELECT COUNT(*) FROM uploads WHERE status = 'parsed'"));
    }

    public function test_oversized_files_are_refused_before_reading(): void
    {
        $u = $this->user('a@example.com', false);
        [$s, $err] = $this->upload($u, 'cv.pdf', $this->file('%PDF-1.4 tiny'), (int) config('uploads.max_bytes') + 1);
        $this->assertSame(302, $s);
        $this->assertStringContainsString('larger than', (string) $err);
        $this->assertSame(0, (int) Database::value('SELECT COUNT(*) FROM uploads'));
    }

    public function test_wrong_type_and_mismatched_content_are_refused(): void
    {
        $u = $this->user('a@example.com', false);
        App::setConfig('uploads.imports_per_minute', 50);
        [, $err] = $this->upload($u, 'cv.exe', $this->file('MZ binary'));
        $this->assertStringContainsString('DOCX, PDF or TXT', (string) $err);
        [, $err] = $this->upload($u, 'cv.docx', $this->pdf('<p>Actually a PDF</p>'));
        $this->assertStringContainsString('does not match', (string) $err);
        [, $err] = $this->upload($u, 'cv.txt', $this->file("binary\0\0\0data"));
        $this->assertNotNull($err);
        $this->assertSame(0, (int) Database::value('SELECT COUNT(*) FROM uploads'));
    }

    public function test_malformed_pdf_fails_cleanly(): void
    {
        $u = $this->user('a@example.com', false);
        [$s, $err] = $this->upload($u, 'cv.pdf', $this->file("%PDF-1.7\n" . str_repeat('garbage ', 500)));
        $this->assertSame(302, $s);
        $this->assertNotNull($err);
        $this->assertSame('failed', Database::value('SELECT status FROM uploads'));
    }

    public function test_encrypted_pdf_is_detected(): void
    {
        $u = $this->user('a@example.com', false);
        [, $err] = $this->upload($u, 'cv.pdf', $this->pdf('<p>Secret resume</p>', 'pw'));
        $this->assertSame(DocumentText::ERR_ENCRYPTED, $err);
    }

    public function test_image_only_pdf_is_reported_as_scanned(): void
    {
        $u = $this->user('a@example.com', false);
        $png = base64_encode((string) file_get_contents(base_path('public/assets/img/mark.png')));
        [, $err] = $this->upload($u, 'scan.pdf', $this->pdf('<img src="data:image/png;base64,' . $png . '" width="400">'));
        $this->assertSame(DocumentText::ERR_SCANNED, $err);
    }

    public function test_broken_docx_fails_cleanly(): void
    {
        $u = $this->user('a@example.com', false);
        [, $err] = $this->upload($u, 'cv.docx', $this->file("PK\x03\x04" . str_repeat("\x00", 200)));
        $this->assertNotNull($err);
    }
}
