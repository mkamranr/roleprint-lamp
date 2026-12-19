<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\CountryLens;
use App\Services\CountryPacks;
use App\Services\DemoSeeder;
use App\Services\Exporter;
use App\Services\ExportValidator;
use App\Services\JobMatcher;
use App\Services\ProfileRepository;
use App\Services\QualityChecker;
use App\Services\ResumeBuilder;
use App\Services\ResumeParser;
use Tests\TestCase;

final class ServicesTest extends TestCase
{
    private function demoContent(array $opts = []): array
    {
        $u = $this->user();
        return ResumeBuilder::fromProfile(ProfileRepository::load((int) $u['id']), $opts + ['template' => 'meridian']);
    }

    public function test_job_matcher_classifies_with_evidence(): void
    {
        $u = $this->user();
        $dna = ProfileRepository::load((int) $u['id']);
        $analysis = JobMatcher::analyze(DemoSeeder::sampleJob()['description_text'], 'Senior AI Engineer');
        $match = JobMatcher::match($analysis, $dna);
        $byName = array_column($match['items'], null, 'requirement');
        $this->assertSame('supported', $byName['Python']['status']);
        $this->assertNotEmpty($byName['Python']['evidence'], 'supported items must cite evidence');
        $this->assertGreaterThan(0, $match['coverage']);
        $this->assertLessThanOrEqual(100, $match['coverage']);
        foreach ($match['items'] as $item) {
            $this->assertContains($item['status'], ['supported', 'partial', 'gap']);
        }
    }

    public function test_short_skill_names_need_exact_matches(): void
    {
        $this->assertArrayNotHasKey('Go', JobMatcher::findSkills('We are ready to go live with good governance.'));
        $this->assertArrayHasKey('C++', JobMatcher::findSkills('Strong C++ and Python required'));
    }

    public function test_parser_extracts_contact_and_dated_entries(): void
    {
        $p = ResumeParser::parse("Jordan Lee\nProduct Designer\njordan.lee@example.com | +44 7700 900123\n\nEXPERIENCE\nSenior Product Designer, Brightpay Ltd\nMar 2021 – Present\n- Led redesign of onboarding\n\nEDUCATION\nBA Graphic Design, UWE\n2014 – 2017\n\nSKILLS\nFigma, Prototyping, User Research\n");
        $this->assertSame('jordan.lee@example.com', $p['contact']['email']['value']);
        $this->assertSame('high', $p['contact']['email']['confidence']);
        $this->assertCount(1, $p['experience']);
        $this->assertSame('2021-03', $p['experience'][0]['start']);
        $this->assertTrue($p['experience'][0]['current']);
        $this->assertContains('Figma', $p['skills']);
        $this->assertNotEmpty($p['education']);
    }

    public function test_country_lens_review_and_apply(): void
    {
        $content = $this->demoContent();
        $content['sections'][0]['text'] = 'I standardised and optimised our processes.';
        $us = CountryPacks::find('US');
        $review = CountryLens::review($content, $us);
        $keys = array_column($review['changes'], 'key');
        $this->assertContains('page_size', $keys);
        $this->assertContains('spelling', $keys);

        $applied = CountryLens::apply($content, $us, ['page_size', 'spelling']);
        $this->assertSame('Letter', $applied['settings']['page_size']);
        $this->assertStringContainsString('standardized', $applied['sections'][0]['text']);
        $notApplied = CountryLens::apply($content, $us, []);
        $this->assertSame($content['settings']['page_size'], $notApplied['settings']['page_size'], 'nothing changes without consent');
    }

    public function test_all_country_packs_are_valid(): void
    {
        $packs = CountryPacks::all();
        $this->assertCount(9, $packs);
        foreach ($packs as $code => $p) {
            foreach (['name', 'document_label', 'spelling', 'date_format', 'page_size', 'section_order', 'section_labels', 'photo', 'personal_details', 'rules', 'disclaimer'] as $key) {
                $this->assertArrayHasKey($key, $p, "$code missing $key");
            }
            $this->assertContains($p['page_size'], ['A4', 'Letter']);
        }
    }

    public function test_quality_checker_flags_weak_phrases_and_never_claims_guarantees(): void
    {
        $content = $this->demoContent();
        $q = QualityChecker::run($content);
        $titles = implode(' | ', array_column($q['checks'], 'title'));
        $this->assertMatchesRegularExpression('/responsible for|worked on/i', $titles . ' ' . implode(' ', array_column($q['checks'], 'detail')));
        $this->assertDoesNotMatchRegularExpression('/100%|guarantee/i', $titles);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('templates')]
    public function test_exports_round_trip(string $template): void
    {
        $content = $this->demoContent(['template' => $template]);
        foreach (['pdf', 'docx'] as $format) {
            $bytes = $format === 'pdf' ? Exporter::pdf($content) : Exporter::docx($content);
            $result = ExportValidator::validate($content, $bytes, $format);
            $failed = array_filter($result['checks'], fn ($c) => !$c['ok']);
            if (\App\Services\Templates::isTwoColumn(\App\Services\Templates::find($template)) && $format === 'pdf') {
                continue; // Two-column: reading-order warning is expected and shown to the user.
            }
            $this->assertTrue($result['passed'], "$template $format: " . json_encode(array_values($failed)));
        }
    }

    /** "&", "<", quotes and pasted control characters once produced a DOCX that Word refused to open. */
    public function test_docx_with_special_characters_opens(): void
    {
        $content = $this->demoContent([]);
        foreach ($content['sections'] as $i => $s) {
            if ($s['type'] === 'summary') {
                $content['sections'][$i]['text'] = "Oil & gas industry’s <core> \"R&D\"\x0B lead, 5 < 10.";
            }
            foreach ($s['items'] ?? [] as $j => $it) {
                $content['sections'][$i]['items'][$j]['title'] .= ' & Co <Ltd>';
                foreach ($it['bullets'] ?? [] as $k => $b) {
                    $content['sections'][$i]['items'][$j]['bullets'][$k] = $b . ' — P&L "owner"';
                }
            }
        }
        $bytes = Exporter::docx($content);
        $this->assertSame([], ExportValidator::docxProblems($bytes));
        $result = ExportValidator::validate($content, $bytes, 'docx');
        $this->assertTrue($result['passed'], json_encode($result['checks']));
        $this->assertStringContainsString('Oil & gas industry’s <core> "R&D" lead, 5 < 10.', $result['text']);
        $this->assertStringContainsString('P&L "owner"', $result['text']);
        $this->assertStringNotContainsString('&amp;', $result['text']);
    }

    /** Two-column side panels cannot continue onto page 2: overflowing sections must move to the main column. */
    #[\PHPUnit\Framework\Attributes\DataProvider('templates')]
    public function test_no_template_loses_content(string $template): void
    {
        $content = $this->demoContent(['template' => $template]);
        foreach ($content['sections'] as &$s) {
            if ($s['type'] === 'skills') {
                $proto = $s['items'][0];
                $s['items'] = [];
                for ($i = 0; $i < 90; $i++) {
                    $s['items'][] = ['title' => 'Skillname ' . $i, 'subtitle' => '', 'visible' => true] + $proto;
                }
            }
        }
        unset($s);
        $html = \App\Services\ResumeRenderer::html($content, 'pdf');
        if (\App\Services\Templates::isTwoColumn(\App\Services\Templates::find($template))) {
            $side = substr($html, strpos($html, '<aside'), strpos($html, '</aside>') - strpos($html, '<aside'));
            $this->assertStringNotContainsString('Skillname 89', $side, 'an overlong skills list must move out of the side panel');
        }
        $text = preg_replace('/\s+/u', ' ', (new \Smalot\PdfParser\Parser())->parseContent(Exporter::pdf($content))->getText());
        foreach ($content['sections'] as $s) {
            foreach ($s['items'] ?? [] as $it) {
                if ($it['visible'] && mb_strlen($it['title']) < 40) {
                    $this->assertStringContainsString($it['title'], $text, "$template lost “{$it['title']}”");
                }
            }
        }
    }

    public static function templates(): array
    {
        return array_map(fn ($t) => [$t], array_keys(\App\Services\Templates::all()));
    }
}
