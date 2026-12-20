<?php

namespace Tests\Feature;

use App\Appraisal\Pipeline;
use App\Appraisal\Reports;
use App\Appraisal\Store;
use App\Models\Borrower;
use App\Models\LoanFile;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Review\Run;
use App\Models\User;
use Dompdf\Dompdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class AppraisalReviewUpgradeTest extends TestCase
{
    use RefreshDatabase;

    private $owner;

    private $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('private');
        Queue::fake();
        $this->owner = User::factory()->create();
        $org = Organization::create(['name' => 'FICTIONAL appraisal upgrade', 'plan_id' => Plan::first()->id]);
        Membership::create(['user_id' => $this->owner->id, 'organization_id' => $org->id, 'role' => 'owner', 'org_wide_access' => true]);
        $borrower = Borrower::create(['organization_id' => $org->id, 'name' => 'FICTIONAL REVIEW ONLY']);
        $this->file = LoanFile::create(['organization_id' => $org->id, 'borrower_id' => $borrower->id, 'created_by' => $this->owner->id, 'name' => 'FICTIONAL appraisal', 'module' => 'appraisal', 'is_demo' => true]);
        $this->actingAs($this->owner);
        config(['bank.fictional_scan_bypass' => true, 'review.vision_approved' => false]);
    }

    private function pdf(array $lines): string
    {
        $d = new Dompdf;
        $html = '<html><body><p>FICTIONAL DOCUMENT ONLY</p>';
        foreach ($lines as $line) {
            $html .= '<p>'.htmlspecialchars($line).'</p>';
        }
        $d->loadHtml($html.'</body></html>');
        $d->render();

        return $d->output();
    }

    public function test_processed_review_exposes_executive_summary_and_modern_pdf(): void
    {
        $lines = [
            'classification | | appraisal', 'form | | 1004', 'form_version | | 2005', 'address | | 1 FICTIONAL Example Street',
            'units | | 1', 'appraised_value | | 330000.00', 'condition | | C3', 'market_rent | | 2100.00',
            'comparable.price | comp-1 | 325000.00', 'comparable.net_adjustment | comp-1 | 3000.00', 'comparable.adjusted_value | comp-1 | 328000.00',
            'comparable.price | comp-2 | 318000.00', 'comparable.net_adjustment | comp-2 | 7000.00', 'comparable.adjusted_value | comp-2 | 325000.00',
            'comparable.price | comp-3 | 335000.00', 'comparable.net_adjustment | comp-3 | -4000.00', 'comparable.adjusted_value | comp-3 | 331000.00',
            'comparables | | FICTIONAL grid', 'reconciliation | | Fictional', 'signature_presence | | marks', 'certification | | present',
            'inspection_date | | 2026-10-01', 'report_date | | 2026-10-02', 'parcel | | FICTIONAL PARCEL A',
        ];
        $version = $this->post('/api/files/'.$this->file->id.'/documents', ['file' => UploadedFile::fake()->createWithContent('FICTIONAL-appraisal.pdf', $this->pdf($lines)), 'fictional_sample' => true], ['Accept' => 'application/json'])->assertCreated()->json('version.id');
        $runId = $this->postJson('/api/files/'.$this->file->id.'/appraisal/runs', ['document_version_ids' => [$version], 'context' => ['loan_occupancy' => 'investment', 'transaction' => 'purchase', 'program' => '', 'units' => 1], 'idempotency_key' => 'exec-review-1'])->assertAccepted()->json('run_id');
        $run = Run::findOrFail($runId);
        app(Pipeline::class)->execute($run);
        $show = $this->getJson('/api/files/'.$this->file->id.'/appraisal?run_id='.$runId)->assertOk()->json();
        $this->assertSame('$330,000.00', $show['executive_review']['value']['appraised']['display']);
        $this->assertSame('$328,000.00', $show['executive_review']['value']['supported']['display']);
        $this->assertSame('$2,100.00', $show['executive_review']['rental']['monthly_rent']['display']);
        $this->assertSame('Not reported', $show['executive_review']['market']['inventory']);
        $this->assertNotEmpty($show['executive_review']['comps']);

        $report = $this->postJson('/api/files/'.$this->file->id.'/appraisal/runs/'.$runId.'/report', ['notes' => 'Issue executive review'])->assertCreated()->json();
        $this->assertSame(2, $report['data']['executive_review']['schema_version']);
        $pdf = $this->get('/api/files/'.$this->file->id.'/appraisal/runs/'.$runId.'/reports/'.$report['id'].'/pdf')->assertOk()->getContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        [$generated] = app(Reports::class)->generate($report['data'], 'pdf');
        $this->assertStringStartsWith('%PDF-', $generated);
        $html = view('appraisal.review', ['report' => $report['data']])->render();
        $this->assertStringContainsString('Non-QM Doc AI', $html);
        $this->assertStringContainsString('Gross rental return', $html);
        $this->assertStringNotContainsString('OverSight Pro', $html);

        $xlsx = $this->get('/api/files/'.$this->file->id.'/appraisal/runs/'.$runId.'/reports/'.$report['id'].'/xlsx')->assertOk()->getContent();
        $path = tempnam(sys_get_temp_dir(), 'apr-xlsx');
        file_put_contents($path, $xlsx);
        $book = IOFactory::load($path);
        $this->assertContains('Executive review', $book->getSheetNames());
        $book->disconnectWorksheets();
        unlink($path);
    }

    public function test_legacy_run_without_new_fields_still_returns_safe_executive_review(): void
    {
        $version = $this->post('/api/files/'.$this->file->id.'/documents', ['file' => UploadedFile::fake()->createWithContent('FICTIONAL-legacy.pdf', $this->pdf(['classification | | appraisal', 'form | | 1004', 'form_version | | 2005', 'address | | 1 FICTIONAL Example Street', 'units | | 1', 'appraised_value | | 330000.00'])), 'fictional_sample' => true], ['Accept' => 'application/json'])->assertCreated()->json('version.id');
        $runId = $this->postJson('/api/files/'.$this->file->id.'/appraisal/runs', ['document_version_ids' => [$version], 'context' => ['loan_occupancy' => 'unknown', 'transaction' => 'unknown', 'program' => '', 'units' => 1], 'idempotency_key' => 'legacy-review-1'])->assertAccepted()->json('run_id');
        app(Pipeline::class)->execute(Run::findOrFail($runId));
        $show = $this->getJson('/api/files/'.$this->file->id.'/appraisal?run_id='.$runId)->assertOk()->json();
        $this->assertSame('$330,000.00', $show['executive_review']['value']['appraised']['display']);
        $this->assertSame('Not reported', $show['executive_review']['rental']['monthly_rent']['display']);
        $this->assertContains($show['executive_review']['assessment'], ['Pass', 'Caution', 'Fail', 'Review Required']);
        $this->assertNotEmpty(Store::facts(Run::findOrFail($runId)));
    }
}
