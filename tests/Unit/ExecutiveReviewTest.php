<?php

namespace Tests\Unit;

use App\Appraisal\ExecutiveReview;
use App\Appraisal\PdfReview;
use App\Appraisal\Reports;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\TestCase;

class ExecutiveReviewTest extends TestCase
{
    public function createApplication()
    {
        $app = require __DIR__.'/../../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    private function fact(string $key, ?string $value, ?string $unit = null): array
    {
        return ['data' => ['key' => $key, 'unit' => $unit, 'normalized' => $value, 'raw' => $value, 'page' => 1, 'status' => $value === null ? 'missing' : 'extracted']];
    }

    public function test_supported_value_variance_and_rent_are_derived_only_from_extracted_figures(): void
    {
        $facts = [
            $this->fact('address', '1 FICTIONAL Example Street'),
            $this->fact('appraised_value', '330000.00'),
            $this->fact('condition', 'C3'),
            $this->fact('market_rent', '2100.00'),
            $this->fact('comparable.price', '325000.00', 'comp-1'),
            $this->fact('comparable.net_adjustment', '3000.00', 'comp-1'),
            $this->fact('comparable.gross_adjustment', '8000.00', 'comp-1'),
            $this->fact('comparable.adjusted_value', '328000.00', 'comp-1'),
            $this->fact('comparable.price', '318000.00', 'comp-2'),
            $this->fact('comparable.net_adjustment', '7000.00', 'comp-2'),
            $this->fact('comparable.adjusted_value', '325000.00', 'comp-2'),
            $this->fact('comparable.price', '335000.00', 'comp-3'),
            $this->fact('comparable.net_adjustment', '-4000.00', 'comp-3'),
            $this->fact('comparable.adjusted_value', '331000.00', 'comp-3'),
        ];
        $review = ExecutiveReview::build($facts, [], null, ['loan_occupancy' => 'investment', 'transaction' => 'purchase']);
        $this->assertSame('$330,000.00', $review['value']['appraised']['display']);
        $this->assertSame('$328,000.00', $review['value']['supported']['display']);
        $this->assertSame('$325,000.00', $review['value']['range']['low']['display']);
        $this->assertSame('$331,000.00', $review['value']['range']['high']['display']);
        $this->assertSame('-0.61%', $review['value']['variance_percent']);
        $this->assertSame('$2,100.00', $review['rental']['monthly_rent']['display']);
        $this->assertSame('$25,200.00', $review['rental']['annualized_rent']['display']);
        $this->assertSame('7.64%', $review['rental']['gross_return']['display']);
        $this->assertSame('C3', $review['condition']['rating']);
        $this->assertCount(3, $review['comps']);
        $this->assertSame('Pass', $review['assessment']);
        $this->assertSame('Not reported', $review['market']['percent_remodeled']);
        $this->assertSame('Not reported', $review['market']['inventory']);
    }

    public function test_missing_metrics_are_never_fabricated(): void
    {
        $review = ExecutiveReview::build([$this->fact('address', '1 FICTIONAL Example Street')], [], null, ['loan_occupancy' => 'investment']);
        $this->assertSame('Not reported', $review['value']['appraised']['display']);
        $this->assertSame('Not reported', $review['value']['supported']['display']);
        $this->assertSame('N/A', $review['value']['variance_percent']);
        $this->assertSame('Not reported', $review['rental']['monthly_rent']['display']);
        $this->assertSame('N/A', $review['rental']['gross_return']['display']);
        $this->assertSame('Review Required', $review['assessment']);
        $this->assertSame('Not reported', $review['condition']['rating']);
    }

    public function test_legacy_snapshot_without_executive_review_still_normalizes(): void
    {
        $legacy = [
            'facts' => [$this->fact('appraised_value', '330000.00'), $this->fact('comparables', 'Grid present')],
            'findings' => [],
            'scope' => ['loan_occupancy' => 'primary'],
            'notice' => 'legacy',
        ];
        $review = ExecutiveReview::fromSnapshot($legacy);
        $this->assertSame(2, $review['schema_version']);
        $this->assertSame('$330,000.00', $review['value']['appraised']['display']);
        $this->assertSame('Not reported', $review['rental']['monthly_rent']['display']);
        $normalized = ExecutiveReview::normalize(['assessment' => 'Unknown badge']);
        $this->assertSame('Review Required', $normalized['assessment']);
        $this->assertSame('Not reported', $normalized['value']['appraised']['display']);
    }

    public function test_pdf_html_uses_nonqm_branding_and_never_third_party_names(): void
    {
        $report = [
            'hash' => 'abc12345ffff',
            'report_version' => 1,
            'issued_at' => '2026-12-20 10:00:00 Asia/Dhaka (UTC+06:00)',
            'notice' => 'Not loan approval',
            'processing_status' => 'NeedsReview',
            'property_loan_summary' => ['file' => 'FICTIONAL appraisal', 'loan_number' => 'NQ-1', 'borrower' => 'FICTIONAL'],
            'facts' => [
                $this->fact('address', '1 FICTIONAL Example Street'),
                $this->fact('appraised_value', '330000.00'),
                $this->fact('condition', 'C3'),
                $this->fact('comparable.price', '328000.00', 'comp-1'),
                $this->fact('comparable.adjusted_value', '328000.00', 'comp-1'),
            ],
            'findings' => [],
            'scope' => [],
        ];
        $html = view('appraisal.review', ['report' => $report])->render();
        $this->assertStringContainsString('Non-QM Doc AI', $html);
        $this->assertStringContainsString('NON-QM APPRAISAL REVIEW', $html);
        $this->assertStringContainsString('$330,000.00', $html);
        $this->assertStringContainsString('Supported As-Is', $html);
        $this->assertStringNotContainsString('RicherValues', $html);
        $this->assertStringNotContainsString('OverSight', $html);
        [$pdf] = app(Reports::class)->generate($report, 'pdf');
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertGreaterThan(5000, strlen($pdf));
        $this->assertSame('Non-QM Doc AI', PdfReview::prepare($report)['brand']);
    }
}
