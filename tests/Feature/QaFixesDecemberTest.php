<?php

namespace Tests\Feature;

use App\Bank\CurrencyInference;
use App\Bank\LargeDeposits;
use App\Bank\Ledger;
use App\Bank\Pipeline;
use App\Bank\ReviewState;
use App\Bank\RuleProfile;
use App\Bank\StatementExtractor;
use App\Jobs\ProcessBankRun;
use App\Jobs\SendPlatformEmail;
use App\Models\AuditEvent;
use App\Models\Bank\Run;
use App\Models\Borrower;
use App\Models\LoanFile;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BankFixtures as F;
use Tests\Support\FixtureExtractor;
use Tests\TestCase;

require_once __DIR__.'/../Support/BankFixtures.php';

/** Regression tests for the six customer QA issues fixed on 2026-12-05 (fictional data only). */
class QaFixesDecemberTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Organization $org;

    private LoanFile $file;

    private FixtureExtractor $extractor;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        Queue::fake();
        $this->seed();
        $this->owner = User::factory()->create();
        $this->org = Organization::create(['name' => 'FICTIONAL QA fixes', 'plan_id' => Plan::first()->id, 'preferences' => ['timezone' => 'America/New_York', 'currency' => 'USD']]);
        Membership::create(['user_id' => $this->owner->id, 'organization_id' => $this->org->id, 'role' => 'owner', 'org_wide_access' => true]);
        $b = Borrower::create(['organization_id' => $this->org->id, 'name' => 'Fictional Borrower']);
        $this->file = LoanFile::create(['organization_id' => $this->org->id, 'borrower_id' => $b->id, 'created_by' => $this->owner->id, 'name' => 'SAMPLE QA fixes', 'is_demo' => true, 'module' => 'bank']);
        $this->actingAs($this->owner);
        config(['bank.fictional_scan_bypass' => true, 'bank.integrity.provider' => 'disabled']);
        $this->extractor = new FixtureExtractor;
        $this->app->instance(StatementExtractor::class, $this->extractor);
    }

    private function root(): string
    {
        return '/api/files/'.$this->file->id.'/bank';
    }

    private function upload(array $s): int
    {
        $this->travel(7)->seconds();
        $id = $this->post('/api/files/'.$this->file->id.'/documents', ['file' => UploadedFile::fake()->createWithContent('FICTIONAL-'.$s['period_start'].'.pdf', F::pdf($s)), 'fictional_sample' => true], ['Accept' => 'application/json'])->assertCreated()->json('version.id');
        $this->extractor->byVersion[$id] = $s;

        return $id;
    }

    private function process(array $statements, string $workflow = 'personal'): Run
    {
        $rule = $this->postJson($this->root().'/rules', ['name' => 'TEST ONLY policy', 'status' => 'example', 'policy' => RuleProfile::example($workflow)])->assertCreated()->json('id');
        $versions = array_map(fn ($s) => $this->upload($s), $statements);
        $id = $this->postJson($this->root().'/runs', ['idempotency_key' => 'qa-'.count($versions).$workflow, 'document_version_ids' => $versions, 'workflow' => $workflow, 'months' => 12, 'end_month' => '2025-12', 'rule_id' => $rule])->assertAccepted()->json('run_id');
        (new ProcessBankRun($id))->handle(app(Pipeline::class));

        return Run::findOrFail($id);
    }

    private function codes(Run $r): array
    {
        return array_map(fn ($f) => $f['data']['code'] ?? null, Ledger::rows('bank_findings', $r));
    }

    public function test_one_click_bank_dismiss_and_accept_need_no_note(): void
    {
        $r = $this->process([F::statement()]);
        $finding = Ledger::rows('bank_findings', $r)[0];
        $this->postJson($this->root().'/runs/'.$r->id.'/findings/'.$finding['id'], ['status' => 'rejected', 'reason_code' => 'source_verified', 'notes' => ''])->assertCreated();
        $review = Ledger::rows('bank_finding_reviews', $r)[0]['data'];
        $this->assertSame('One-click reviewer decision: dismissed (no note added)', $review['notes']);
        $this->postJson($this->root().'/runs/'.$r->id.'/findings/'.$finding['id'], ['status' => 'reviewed', 'reason_code' => 'source_verified'])->assertCreated();
        $this->assertSame('reviewed', collect(ReviewState::findings($r))->firstWhere('id', $finding['id'])['status']);
    }

    public function test_blank_currency_defaults_to_workspace_usd_but_foreign_statements_stay_flagged(): void
    {
        $usd = F::statement();
        $usd['currency'] = null;
        $r = $this->process([$usd]);
        $statement = Ledger::rows('bank_statements', $r)[0]['data'];
        $this->assertSame('USD', $statement['currency']);
        $this->assertNotEmpty($statement['currency_basis']);
        $this->assertNotContains('unsupported_currency', $this->codes($r));

        $this->assertSame('USD', CurrencyInference::infer(['currency' => null, 'transactions' => []], 'Opening balance $1,250.37', $this->org->id)['currency']);
        $this->assertNull(CurrencyInference::infer(['currency' => null, 'transactions' => []], 'Solde 1 250,37 €', $this->org->id)['currency']);
        $this->assertNull(CurrencyInference::infer(['currency' => null, 'institution' => 'FICTIONAL Maple Bank of Canada', 'transactions' => []], 'Balance $1,250.37', $this->org->id)['currency']);
        $this->assertNull(CurrencyInference::infer(['currency' => null, 'transactions' => []], 'Toronto ON M5V 2T6 balance $10.00', $this->org->id)['currency']);
        $this->assertSame('USD', CurrencyInference::infer(['currency' => null, 'transactions' => []], 'Santa Fe, New Mexico 87501 $10.00', $this->org->id)['currency']);
        $this->assertSame('EUR', CurrencyInference::infer(['currency' => 'eur', 'transactions' => []], '', $this->org->id)['currency']);
    }

    public function test_accepting_the_currency_flag_confirms_usd_for_a_blank_currency(): void
    {
        $foreign = F::statement();
        $foreign['currency'] = null;
        $foreign['institution'] = 'FICTIONAL Harbour Bank Canada';
        $r = $this->process([$foreign]);
        $this->assertContains('unsupported_currency', $this->codes($r));
        $flag = collect(Ledger::rows('bank_findings', $r))->first(fn ($f) => ($f['data']['code'] ?? null) === 'unsupported_currency');
        $this->postJson($this->root().'/runs/'.$r->id.'/findings/'.$flag['id'], ['status' => 'reviewed', 'reason_code' => 'source_verified'])->assertCreated()->assertJsonPath('message', 'Currency confirmed as USD; recalculate income to update the figures');
        $this->assertSame('USD', ReviewState::statements($r)[0]['data']['currency']);
        $this->assertNull(ReviewState::statements($r)[0]['original_values']['currency']);
    }

    public function test_large_irregular_deposits_are_flagged_and_regular_ones_are_not(): void
    {
        $s = F::statement('2025-01', '2222', 'personal', [
            F::tx('2025-01-02', 'PAYROLL DIRECT DEP', '2850.00', null, '3850.00', 1, 'payroll_income'),
            F::tx('2025-01-09', 'PAYROLL DIRECT DEP', '2850.00', null, '6700.00', 2, 'payroll_income'),
            F::tx('2025-01-16', 'PAYROLL DIRECT DEP', '2850.00', null, '9550.00', 3, 'payroll_income'),
            F::tx('2025-01-20', 'MOBILE CHECK DEPOSIT', '12500.00', null, '22050.00', 4, 'other_deposit'),
            F::tx('2025-01-23', 'PAYROLL DIRECT DEP', '2850.00', null, '24900.00', 5, 'payroll_income'),
        ]);
        $s['opening_balance'] = '1000.00';
        $s['closing_balance'] = '24900.00';
        $s['reported_credits'] = '23900.00';
        $s['reported_debits'] = '0.00';
        $r = $this->process([$s]);
        $large = collect(Ledger::rows('bank_findings', $r))->filter(fn ($f) => ($f['data']['code'] ?? null) === 'large_deposit')->values();
        $this->assertCount(1, $large);
        $this->assertSame(1250000, $large[0]['data']['deposit']['credit_minor']);
        $this->assertStringContainsString('12,500.00', $large[0]['data']['observation']);

        // The standard fixture's recurring monthly deposits are not irregular.
        $statements = [['id' => 1, 'data' => F::statement() + ['account_key' => 'a', 'document_version_id' => 1]]];
        $tx = [];
        foreach (F::statement()['transactions'] as $i => $t) {
            $tx[] = ['id' => $i + 1, 'statement_id' => 1, 'account_key' => 'a', 'posting_date' => $t['posting_date'], 'credit_minor' => (int) round(((float) $t['credit']) * 100), 'data' => $t + ['initial_category' => $t['category_suggestion']]];
        }
        $this->assertSame([], LargeDeposits::find($statements, $tx));
    }

    public function test_audit_timestamps_serialize_as_utc_iso(): void
    {
        Audit::record('qa.timezone_check', $this->org->id, null, [], 'internal');
        $event = AuditEvent::where('action', 'qa.timezone_check')->firstOrFail();
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?Z$/', $event->toArray()['created_at']);
        $this->getJson('/api/organizations/'.$this->org->id.'/audit')->assertOk()->assertJsonPath('data.0.created_at', fn ($v) => str_ends_with($v, 'Z'));
    }

    public function test_mail_jobs_retry_with_backoff_and_smtp_timeout_is_bounded(): void
    {
        $job = new SendPlatformEmail('someone@qa.nonqmdoc.test', 'SAMPLE', 'Body');
        $this->assertSame(4, $job->tries);
        $this->assertSame([30, 120, 600], $job->backoff);
        $this->assertSame(30, config('mail.mailers.smtp.timeout'));
    }
}
