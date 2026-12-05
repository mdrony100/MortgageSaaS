<?php

namespace Tests\Feature;

use App\Assistant\AssistantModel;
use App\Assistant\AssistantUnavailable;
use App\Assistant\OpenAIAssistant;
use App\Bank\Pipeline;
use App\Bank\RuleProfile;
use App\Bank\StatementExtractor;
use App\Jobs\ProcessBankRun;
use App\Models\Borrower;
use App\Models\FileAssistantMessage;
use App\Models\LoanFile;
use App\Models\Membership;
use App\Models\Note;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BankFixtures as F;
use Tests\Support\FixtureExtractor;
use Tests\TestCase;

require_once __DIR__.'/../Support/BankFixtures.php';

class FakeAssistant implements AssistantModel
{
    public array $calls = [];

    public function answer(array $context, array $history, string $question): array
    {
        $this->calls[] = compact('context', 'history', 'question');

        return ['answer' => 'Answer about '.$context['file']['name'], 'in_scope' => true, 'citations' => [['document' => 'FICTIONAL.pdf', 'location' => 'page 1']], 'usage' => ['total_tokens' => 10]];
    }
}

/** File assistant: tenant and per-file isolation (fictional data only). */
class FileAssistantTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Organization $org;

    private LoanFile $file;

    private LoanFile $other;

    private FakeAssistant $model;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        Queue::fake();
        $this->seed();
        $this->owner = User::factory()->create();
        $this->org = $this->org('FICTIONAL Assistant Co');
        Membership::create(['user_id' => $this->owner->id, 'organization_id' => $this->org->id, 'role' => 'owner', 'org_wide_access' => true]);
        $this->file = $this->file($this->org, $this->owner, 'SAMPLE Assistant File A', 'Fictional Alpha Borrower');
        $this->other = $this->file($this->org, $this->owner, 'SAMPLE Assistant File B', 'Fictional Bravo Borrower');
        $this->model = new FakeAssistant;
        $this->app->instance(AssistantModel::class, $this->model);
        $this->actingAs($this->owner);
    }

    private function org(string $name): Organization
    {
        return Organization::create(['name' => $name, 'plan_id' => Plan::first()->id, 'preferences' => ['timezone' => 'America/New_York', 'currency' => 'USD']]);
    }

    private function file(Organization $org, User $by, string $name, string $borrower): LoanFile
    {
        $b = Borrower::create(['organization_id' => $org->id, 'name' => $borrower]);

        return LoanFile::create(['organization_id' => $org->id, 'borrower_id' => $b->id, 'created_by' => $by->id, 'name' => $name, 'is_demo' => true, 'module' => 'bank']);
    }

    private function ask(LoanFile $f, string $q = 'Summarize this file', ?int $org = null)
    {
        return $this->postJson('/api/files/'.$f->id.'/assistant/messages', ['message' => $q, 'organization_id' => $org ?? $f->organization_id]);
    }

    public function test_guests_cannot_use_the_assistant(): void
    {
        auth()->logout();
        $this->app['auth']->forgetGuards();
        $this->ask($this->file)->assertUnauthorized();
    }

    public function test_reviewer_gets_an_answer_and_a_private_saved_thread(): void
    {
        $this->ask($this->file)->assertCreated()->assertJsonPath('answer.content', 'Answer about SAMPLE Assistant File A')->assertJsonPath('answer.citations.0.document', 'FICTIONAL.pdf');
        $this->assertSame(2, FileAssistantMessage::where('loan_file_id', $this->file->id)->where('user_id', $this->owner->id)->count());
        $this->getJson('/api/files/'.$this->file->id.'/assistant?organization_id='.$this->org->id)->assertOk()->assertJsonCount(2, 'messages')->assertJsonMissingPath('messages.1.usage');
    }

    public function test_a_file_in_another_company_is_never_answered(): void
    {
        $stranger = User::factory()->create();
        $otherOrg = $this->org('FICTIONAL Other Co');
        Membership::create(['user_id' => $stranger->id, 'organization_id' => $otherOrg->id, 'role' => 'owner', 'org_wide_access' => true]);
        $foreign = $this->file($otherOrg, $stranger, 'SAMPLE Foreign File', 'Fictional Foreign Borrower');

        $this->ask($foreign)->assertForbidden();
        $this->ask($foreign, 'x y', $this->org->id)->assertForbidden();
        $this->getJson('/api/files/'.$foreign->id.'/assistant?organization_id='.$otherOrg->id)->assertForbidden();
        $this->deleteJson('/api/files/'.$foreign->id.'/assistant', ['organization_id' => $otherOrg->id])->assertForbidden();
        $this->assertSame([], $this->model->calls);
        $this->assertSame(0, FileAssistantMessage::count());
    }

    public function test_the_selected_company_must_match_the_file(): void
    {
        // Member of both companies: the request must still name the file's own company.
        $second = $this->org('FICTIONAL Second Co');
        Membership::create(['user_id' => $this->owner->id, 'organization_id' => $second->id, 'role' => 'owner', 'org_wide_access' => true]);
        $this->ask($this->file, 'Summarize this file', $second->id)->assertNotFound();
        $this->postJson('/api/files/'.$this->file->id.'/assistant/messages', ['message' => 'Summarize this file'])->assertNotFound();
        $this->getJson('/api/files/'.$this->file->id.'/assistant')->assertNotFound();
        $this->assertSame([], $this->model->calls);
    }

    public function test_unshared_teammates_cannot_open_the_file_assistant(): void
    {
        $processor = User::factory()->create();
        Membership::create(['user_id' => $processor->id, 'organization_id' => $this->org->id, 'role' => 'processor']);
        $this->actingAs($processor);
        $this->ask($this->file)->assertForbidden();
        $this->assertSame([], $this->model->calls);
    }

    public function test_context_and_history_never_include_another_file(): void
    {
        Note::create(['organization_id' => $this->org->id, 'loan_file_id' => $this->file->id, 'user_id' => $this->owner->id, 'body' => 'ALPHA-ONLY note text', 'visibility' => 'shared']);
        Note::create(['organization_id' => $this->org->id, 'loan_file_id' => $this->other->id, 'user_id' => $this->owner->id, 'body' => 'BRAVO-ONLY note text', 'visibility' => 'shared']);
        $this->ask($this->file, 'What is in the ALPHA notes?')->assertCreated();
        $this->ask($this->other, 'And this one?')->assertCreated();

        [$a, $b] = $this->model->calls;
        $ja = json_encode($a['context']);
        $jb = json_encode($b['context']);
        $this->assertStringContainsString('ALPHA-ONLY', $ja);
        $this->assertStringNotContainsString('BRAVO', $ja);
        $this->assertStringContainsString('BRAVO-ONLY', $jb);
        $this->assertStringNotContainsString('ALPHA', $jb);
        $this->assertStringNotContainsString('Alpha', $jb);
        // File B's first question carries no history from file A.
        $this->assertSame([], $b['history']);
        $this->getJson('/api/files/'.$this->other->id.'/assistant?organization_id='.$this->org->id)->assertOk()->assertJsonCount(2, 'messages')->assertJsonPath('messages.0.content', 'And this one?');
    }

    public function test_threads_are_per_user_and_clear_only_removes_your_own(): void
    {
        $colleague = User::factory()->create();
        Membership::create(['user_id' => $colleague->id, 'organization_id' => $this->org->id, 'role' => 'admin', 'org_wide_access' => true]);
        $this->ask($this->file, 'Owner question')->assertCreated();
        $this->actingAs($colleague);
        $this->getJson('/api/files/'.$this->file->id.'/assistant?organization_id='.$this->org->id)->assertOk()->assertJsonCount(0, 'messages');
        $this->ask($this->file, 'Colleague question')->assertCreated();
        $this->assertSame([], $this->model->calls[1]['history']);
        $this->deleteJson('/api/files/'.$this->file->id.'/assistant', ['organization_id' => $this->org->id])->assertOk()->assertJsonPath('deleted', 2);
        $this->assertSame(2, FileAssistantMessage::where('user_id', $this->owner->id)->count());
        $this->assertSame(0, FileAssistantMessage::where('user_id', $colleague->id)->count());
    }

    public function test_bank_review_data_for_this_file_is_in_the_context(): void
    {
        config(['bank.fictional_scan_bypass' => true, 'bank.integrity.provider' => 'disabled']);
        $extractor = new FixtureExtractor;
        $this->app->instance(StatementExtractor::class, $extractor);
        $root = '/api/files/'.$this->file->id.'/bank';
        $rule = $this->postJson($root.'/rules', ['name' => 'TEST ONLY policy', 'status' => 'example', 'policy' => RuleProfile::example('personal')])->assertCreated()->json('id');
        $s = F::statement();
        $v = $this->post('/api/files/'.$this->file->id.'/documents', ['file' => UploadedFile::fake()->createWithContent('FICTIONAL-statement.pdf', F::pdf($s)), 'fictional_sample' => true], ['Accept' => 'application/json'])->assertCreated()->json('version.id');
        $extractor->byVersion[$v] = $s;
        $run = $this->postJson($root.'/runs', ['idempotency_key' => 'assist-1', 'document_version_ids' => [$v], 'workflow' => 'personal', 'months' => 12, 'end_month' => '2025-12', 'rule_id' => $rule])->assertAccepted()->json('run_id');
        (new ProcessBankRun($run))->handle(app(Pipeline::class));

        $this->ask($this->file, 'Any NSF fees?')->assertCreated();
        $this->ask($this->other, 'Any NSF fees?')->assertCreated();
        [$a, $b] = $this->model->calls;
        $runs = $a['context']['bank_statement_review']['runs'];
        $this->assertCount(1, $runs);
        $this->assertSame('personal', $runs[0]['run']['workflow']);
        $this->assertSame('FICTIONAL-statement.pdf', $a['context']['documents'][0]['name']);
        $this->assertArrayNotHasKey('bank_statement_review', $b['context']);
        $this->assertStringNotContainsString('FICTIONAL-statement.pdf', json_encode($b['context']));
    }

    public function test_hourly_limit_per_user(): void
    {
        config(['assistant.per_user_hour' => 3]);
        foreach (range(1, 3) as $i) {
            $this->ask($this->file, 'Question '.$i)->assertCreated();
        }
        $this->ask($this->file, 'Question 4')->assertStatus(429);
        $this->assertCount(3, $this->model->calls);
    }

    public function test_provider_outage_returns_a_friendly_error_and_saves_nothing(): void
    {
        $this->app->instance(AssistantModel::class, new class implements AssistantModel
        {
            public function answer(array $context, array $history, string $question): array
            {
                throw new AssistantUnavailable('The file assistant could not answer right now. Please try again.');
            }
        });
        $this->ask($this->file)->assertStatus(503)->assertJsonPath('message', 'The file assistant could not answer right now. Please try again.');
        $this->assertSame(0, FileAssistantMessage::count());
    }

    public function test_openai_client_sends_file_only_instructions_and_parses_citations(): void
    {
        config(['bank.openai.key' => 'test-key', 'bank.openai.model' => 'gpt-4.1']);
        Http::fake(['api.openai.com/*' => Http::response(['status' => 'completed', 'usage' => ['input_tokens' => 5, 'output_tokens' => 3, 'total_tokens' => 8], 'output' => [['content' => [['type' => 'output_text', 'text' => json_encode(['answer' => 'I can only answer questions about this loan file.', 'in_scope' => false, 'citations' => []])]]]]])]);
        $out = (new OpenAIAssistant)->answer(['file' => ['name' => 'SAMPLE']], [], 'What is the 30-year rate?');
        $this->assertFalse($out['in_scope']);
        $this->assertSame(8, $out['usage']['total_tokens']);
        Http::assertSent(function ($req) {
            $b = $req->data();

            return $b['model'] === 'gpt-4.1' && $b['store'] === false && str_contains($b['instructions'], 'ONLY from the FILE CONTEXT') && $b['text']['format']['strict'] === true && end($b['input'])['content'] === 'What is the 30-year rate?';
        });
    }
}
