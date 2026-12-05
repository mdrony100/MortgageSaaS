<?php

namespace App\Assistant;

use App\Http\Controllers\AppraisalController;
use App\Http\Controllers\BankController;
use App\Models\Bank\Run as BankRun;
use App\Models\LoanFile;
use App\Models\Review\Run as ReviewRun;
use App\Models\User;
use App\Services\Present;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Builds the compact, role-scoped context pack for ONE loan file.
 *
 * Every section is read through the same controllers and presenters the file page uses, so the assistant
 * never sees more than this user could open on screen, and every query is keyed to this file's id and
 * organization. Nothing from any other loan file is ever loaded.
 */
class FileContext
{
    private const DROP = ['sha256', 'snapshot_hash', 'input_hash', 'idempotency_key', 'account_key', 'account_keys', 'provenance_key', 'bbox_x', 'bbox_y', 'bbox_w', 'bbox_h', 'storage_key', 'disk', 'metadata', 'organization_id', 'loan_file_id', 'run_id', 'original_values', 'applied_review_ids', 'transaction_ids', 'monthly_rational_numerator', 'monthly_rational_denominator', 'adjusted_minor_exact', 'requested_by', 'uploaded_by', 'record_key', 'schema_version', 'inputs', 'override_ids', 'transfer_review_ids', 'statement_review_ids', 'financial_input_review_id', 'review_id', 'adapter_contract_version', 'reason_codes', 'categories', 'guidelines', 'baseline', 'mime', 'excerpt', 'source_row', 'region_verified', 'event_reference'];

    private array $docs = [];

    public function build(User $user, LoanFile $file): array
    {
        $f = Present::file($user, $file);
        foreach ($f['documents'] as $d) {
            foreach ($d->versions as $v) {
                $this->docs[$v->id] = $v->original_name;
            }
        }
        $pack = [
            'file' => [
                'name' => $f['name'], 'reference' => $f['reference'], 'type' => match ($f['module']) {
                    'bank' => 'Bank statements', 'appraisal' => 'Appraisal', 'dscr' => 'Rental income (DSCR)', default => $f['module']
                }, 'status' => $f['status'], 'archived' => (bool) $f['archived_at'], 'borrower' => $f['borrower']?->name,
                'draft_inputs' => $f['draft_inputs'],
            ],
            'documents' => collect($f['documents'])->flatMap(fn ($d) => collect($d->versions)->map(fn ($v) => [
                'name' => $v->original_name, 'version' => $v->version, 'bytes' => $v->bytes, 'scan' => $v->latest_scan_status ?? $v->scan_status, 'uploaded' => (string) $v->created_at,
            ]))->values()->all(),
            'notes' => collect($f['notes'])->map(fn ($n) => ['visibility' => $n->visibility, 'text' => mb_substr((string) $n->body, 0, 1500), 'created_at' => (string) $n->created_at])->values()->all(),
        ];
        $bank = $this->bank($user, $file);
        if ($bank) {
            $pack['bank_statement_review'] = $bank;
        }
        $appraisal = $this->appraisal($user, $file);
        if ($appraisal) {
            $pack['appraisal_and_rental_review'] = $appraisal;
        }

        return $this->fit($pack);
    }

    private function call(object $controller, User $user, LoanFile $file, array $query): array
    {
        $req = Request::create('/', 'GET', $query);
        $req->setUserResolver(fn () => $user);
        $res = $controller->show($req, $file);

        return $res instanceof JsonResponse ? $res->getData(true) : (array) $res;
    }

    private function bank(User $user, LoanFile $file): ?array
    {
        $runs = BankRun::where('organization_id', $file->organization_id)->where('loan_file_id', $file->id)->latest('created_at')->get();
        if ($runs->isEmpty()) {
            return null;
        }
        $c = app(BankController::class);
        $first = $this->call($c, $user, $file, []);
        if (($first['audience'] ?? null) !== 'internal') {
            // Brokers / non-reviewers: only what the page shows them (issued final summaries and public conditions).
            return $this->shrink(['audience' => $first['audience'] ?? 'restricted'] + $first);
        }
        // Latest run for each workflow (personal / business), newest first, at most three.
        $picked = $runs->unique(fn ($r) => $r->options['workflow'] ?? 'unknown')->take(3);
        $out = [];
        foreach ($picked as $run) {
            $d = $this->call($c, $user, $file, ['run_id' => $run->id]);
            $out[] = [
                'run' => ['workflow' => $run->options['workflow'] ?? null, 'months_requested' => $run->options['months'] ?? null, 'end_month' => $run->options['end_month'] ?? null, 'status' => $run->status, 'processed_at' => (string) $run->created_at, 'is_latest' => $run->id === $runs->first()->id],
                'statements' => array_map(fn ($s) => ['document' => $this->doc($s['data']['document_version_id'] ?? null)] + $this->shrink($s['data'] ?? []) + array_filter(['reviewer_state' => $this->shrink(array_diff_key($s, array_flip(['id', 'data', 'created_at'])))]), $d['statements'] ?? []),
                'accounts' => $this->shrink($d['accounts'] ?? []),
                'review_flags' => array_map(fn ($x) => [
                    'document' => $this->doc($x['data']['document_version_id'] ?? $x['source_document_version_id'] ?? null),
                    'page' => $x['data']['page'] ?? $x['source_page'] ?? null,
                    'review_status' => $x['status'] ?? 'open',
                    'review_note' => isset($x['disposition']['notes']) ? mb_substr((string) $x['disposition']['notes'], 0, 500) : null,
                ] + $this->shrink(array_intersect_key($x['data'] ?? [], array_flip(['code', 'severity', 'category', 'observation', 'explanation', 'action', 'deposit']))), $d['findings'] ?? []),
                'transactions' => array_map(fn ($t) => [
                    'date' => $t['posting_date'] ?? null, 'description' => $t['data']['description'] ?? null,
                    'credit' => isset($t['credit_minor']) ? number_format($t['credit_minor'] / 100, 2, '.', '') : null,
                    'debit' => isset($t['debit_minor']) ? number_format($t['debit_minor'] / 100, 2, '.', '') : null,
                    'balance' => isset($t['balance_minor']) ? number_format($t['balance_minor'] / 100, 2, '.', '') : null,
                    'category' => $t['current_category'] ?? null, 'included_in_income' => $t['include'] ?? null,
                    'page' => $t['data']['page'] ?? null, 'document' => $this->doc($t['document_version_id'] ?? null),
                ], array_slice($d['transactions'] ?? [], 0, 500)),
                'transfers' => $this->shrink(array_slice($d['transfers'] ?? [], 0, 60)),
                'income_calculation' => $this->shrink($this->calc($this->last($d['calculations'] ?? []))),
                'integrity' => $this->shrink($d['integrity'] ?? null),
                'conditions' => $this->shrink($d['conditions'] ?? []),
                'reports' => array_map(fn ($r) => ['audience' => $r['data']['audience'] ?? null, 'status' => $r['data']['status'] ?? null, 'issued_at' => $r['data']['issued_at'] ?? $r['created_at'] ?? null], $d['reports'] ?? []),
            ];
        }

        return ['runs' => $out];
    }

    private function last(array $rows): ?array
    {
        return $rows ? $rows[array_key_last($rows)] : null;
    }

    private function calc(?array $row): ?array
    {
        if (! $row) {
            return null;
        }
        $d = $row['data'] ?? [];
        $d['monthly'] = array_values(array_filter($d['monthly'] ?? [], fn ($m) => ($m['observed_deposits_minor'] ?? 0) || ($m['eligible_minor'] ?? 0) || ($m['excluded_minor'] ?? 0)));
        unset($d['policy'], $d['monthly_exact'], $d['reconciliation'], $d['rule_id']);
        $d['calculated_at'] = $row['created_at'] ?? null;

        return $d;
    }

    private function appraisal(User $user, LoanFile $file): ?array
    {
        if (! ReviewRun::where('organization_id', $file->organization_id)->where('loan_file_id', $file->id)->exists()) {
            return null;
        }
        $d = $this->call(app(AppraisalController::class), $user, $file, []);
        if (($d['audience'] ?? null) === 'restricted') {
            return ['audience' => 'restricted', 'notice' => $d['notice'] ?? null];
        }
        $run = $d['run'] ?? [];

        return $this->shrink([
            'run' => array_intersect_key($run, array_flip(['status', 'stage', 'context', 'metrics', 'created_at', 'completed_at'])),
            'extracted_fields' => array_map(fn ($x) => array_intersect_key($x['data'] ?? [], array_flip(['field', 'label', 'value', 'page', 'source', 'confidence', 'document_version_id'])) + ['confirmation' => $x['confirmation'] ?? null], $d['facts'] ?? []),
            'review_flags' => array_map(fn ($x) => ['review_status' => $x['status'] ?? 'open'] + ($x['data'] ?? []), $d['findings'] ?? []),
            'calculation' => $d['calculation']['data'] ?? $d['calculation'] ?? null,
        ]);
    }

    private function doc(mixed $versionId): ?string
    {
        return $versionId ? ($this->docs[(int) $versionId] ?? 'Document version '.$versionId) : null;
    }

    private function shrink(mixed $v, int $depth = 0): mixed
    {
        if (is_array($v)) {
            if ($depth > 7) {
                return '[…]';
            }
            $out = [];
            foreach (array_slice($v, 0, 400, true) as $k => $x) {
                if (is_string($k) && (in_array($k, self::DROP, true) || str_ends_with($k, '_hash'))) {
                    continue;
                }
                if ($k === 'document_version_id' && $x) {
                    $out['document'] = $this->doc($x);

                    continue;
                }
                if ($x === null || $x === [] || $x === '') {
                    continue;
                }
                $out[$k] = $this->shrink($x, $depth + 1);
            }

            return $out;
        }
        if (is_string($v) && mb_strlen($v) > 800) {
            return mb_substr($v, 0, 800).'…';
        }

        return $v;
    }

    private function fit(array $pack): array
    {
        $max = (int) config('assistant.max_context_chars', 150000);
        $json = fn () => strlen(json_encode($pack, JSON_INVALID_UTF8_SUBSTITUTE));
        // Trim the biggest list (transactions) first when a very large file would exceed the budget.
        foreach ($pack['bank_statement_review']['runs'] ?? [] as $i => $_) {
            while ($json() > $max && count($pack['bank_statement_review']['runs'][$i]['transactions']) > 50) {
                $pack['bank_statement_review']['runs'][$i]['transactions'] = array_slice($pack['bank_statement_review']['runs'][$i]['transactions'], 0, (int) (count($pack['bank_statement_review']['runs'][$i]['transactions']) * 0.7));
                $pack['bank_statement_review']['runs'][$i]['transactions_truncated'] = true;
            }
        }

        return $pack;
    }
}
