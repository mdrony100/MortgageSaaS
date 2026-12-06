<?php

namespace Tests\Unit;

use App\Bank\Reports\Export;
use App\Bank\Reports\PdfReport;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\TestCase;

/**
 * Layout/content checks for the PDF income report. Fixtures are fictional SAMPLE data frozen from a real issued report.
 */
class PdfReportTest extends TestCase
{
    /** No database is touched: the report is rendered from a frozen fixture, so the PostgreSQL guard in Tests\TestCase is not needed. */
    public function createApplication()
    {
        $app = require __DIR__.'/../../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    private function report(string $name): array
    {
        return json_decode(file_get_contents(base_path('tests/Fixtures/report-'.$name.'-sample.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_money_formatting_adds_separators_and_keeps_cents(): void
    {
        $this->assertSame('$1,662.50', PdfReport::fmtDollars('1662.50'));
        $this->assertSame('-$699.63', PdfReport::fmt(-69963));
        $this->assertSame('$0.00', PdfReport::fmt(0));
        $this->assertSame('$1,234,567.89', PdfReport::fmt(123456789));
    }

    public function test_internal_report_renders_to_a_real_pdf_and_html_keeps_every_underwriting_field(): void
    {
        $r = $this->report('internal');
        $pdf = app(Export::class)->pdf($r);
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertGreaterThan(20000, strlen($pdf));

        $html = view('bank.internal', ['report' => $r])->render();
        $s = $r['snapshot'];
        foreach ([$r['borrower'], $r['loan_number'], $r['file_name'], $r['snapshot_hash'], $s['rule_name'], 'PRELIMINARY', '$1,662.50', '$19,950.00', '$36,914.99', $s['account_reviews'][0]['masked_account'], $s['account_reviews'][0]['institution'], $s['policy']['approval_reference'], $r['notice'], $s['inputs'][0]['sha256']] as $needle) {
            $this->assertStringContainsString(e($needle), $html, 'Missing: '.$needle);
        }
        foreach (array_merge($s['included'], $s['excluded']) as $t) {
            $this->assertStringContainsString('Tx '.$t['transaction_id'].' ·', $html);
            $this->assertStringContainsString(e($t['original_description']), $html);
        }
        foreach ($r['findings'] as $f) {
            $this->assertStringContainsString(e($f['data']['observation']), $html);
            $this->assertStringContainsString('Flag #'.$f['id'], $html);
        }
        foreach ($r['review_history'] as $h) {
            $this->assertStringContainsString('#'.$h['id'], $html);
        }
        $this->assertStringContainsString('ACCEPTED', $html);
        $this->assertStringContainsString('DISMISSED', $html);
        $this->assertSame(2, substr_count($html, 'Non-QM Doc AI'));
        $this->assertStringContainsString('BANK STATEMENT INCOME REVIEW', $html);
        $this->assertStringNotContainsString('>Non-QM Doc</', $html);
    }

    public function test_reviewer_decisions_use_plain_words(): void
    {
        $v = PdfReport::prepare($this->report('internal'));
        $this->assertSame(['Dismissed', 'Accepted'], array_column($v['findings'], 'decision'));
        $this->assertSame(['blue', 'amber'], array_column($v['findings'], 'tone'));
    }

    public function test_withheld_income_is_never_shown_as_a_number(): void
    {
        $r = $this->report('internal');
        $r['snapshot']['monthly_display'] = null;
        $r['snapshot']['status'] = 'withheld';
        $v = PdfReport::prepare($r);
        $this->assertSame('Withheld', $v['income']);
        $this->assertStringStartsWith('%PDF-', app(Export::class)->pdf($r));
    }

    public function test_broker_report_never_contains_internal_material(): void
    {
        $r = $this->report('broker');
        $html = view('bank.broker', ['report' => $r])->render();
        $this->assertStringContainsString('$1,662.50', $html);
        $this->assertStringContainsString('Non-QM Doc AI', $html);
        foreach (['Flags and reviewer decisions', 'Reviewer activity log', 'NSF', 'Specialist', 'SHA-256'] as $internal) {
            $this->assertStringNotContainsString($internal, $html);
        }
        $this->assertStringStartsWith('%PDF-', app(Export::class)->pdf($r));
    }

    public function test_non_latin_text_switches_to_a_unicode_font(): void
    {
        $r = $this->report('internal');
        $this->assertSame('Helvetica', PdfReport::prepare($r)['font']);
        $r['borrower'] = 'Жанна Example';
        $this->assertSame('DejaVu Sans', PdfReport::prepare($r)['font']);
    }
}
