<?php

namespace App\Bank;

/**
 * Flags single deposits that are large compared with the account's normal monthly deposits.
 *
 * Rule large-deposit-v1: a credit is "large" when it is at least `large_deposit_percent` (default 50%)
 * of the account's average monthly deposits, or at least `large_deposit_threshold_minor` when the
 * workspace guideline sets a fixed amount, and it also stands out against the account's typical (median)
 * deposit. Transfers between the borrower's own accounts and refunds are skipped.
 * A flag asks the reviewer to source the deposit; it never changes income or decides anything.
 */
class LargeDeposits
{
    public const RULE = 'large-deposit-v1';

    public static function find(array $statements, array $transactions, array $policy = []): array
    {
        $percent = array_key_exists('large_deposit_percent', $policy) ? $policy['large_deposit_percent'] : '50';
        $fixed = $policy['large_deposit_threshold_minor'] ?? null;
        if ($percent === null && $fixed === null) {
            return [];
        }
        $months = [];
        $credits = [];
        foreach ($statements as $s) {
            $d = $s['data'];
            if (($d['currency'] ?? null) !== 'USD' || ! ExtractionSchema::date($d['period_start'] ?? null) || ! ExtractionSchema::date($d['period_end'] ?? null)) {
                continue;
            }
            for ($m = substr($d['period_start'], 0, 7); $m <= substr($d['period_end'], 0, 7); $m = date('Y-m', strtotime($m.'-01 +1 month'))) {
                $months[$d['account_key']][$m] = true;
            }
        }
        $usdStatements = array_flip(array_map(fn ($s) => $s['id'], array_filter($statements, fn ($s) => ($s['data']['currency'] ?? null) === 'USD')));
        foreach ($transactions as $t) {
            if (! isset($usdStatements[$t['statement_id'] ?? 0]) || ($t['credit_minor'] ?? 0) <= 0) {
                continue;
            }
            $credits[$t['account_key']][] = $t;
        }
        $out = [];
        foreach ($credits as $account => $rows) {
            $monthCount = max(1, count($months[$account] ?? []));
            $average = intdiv(array_sum(array_column($rows, 'credit_minor')), $monthCount);
            $limit = null;
            if ($percent !== null && $average > 0) {
                $limit = (int) ceil($average * ((float) $percent) / 100);
            }
            if ($fixed !== null) {
                $limit = $limit === null ? (int) $fixed : min($limit, (int) $fixed);
            }
            if (! $limit) {
                continue;
            }
            // Regular deposits (payroll, routine sales) are not "irregular": the deposit must also stand out
            // against the account's typical deposit, at least `large_deposit_typical_multiple` (default 3x) the median.
            $amounts = array_column($rows, 'credit_minor');
            sort($amounts);
            $n = count($amounts);
            $median = $n % 2 ? $amounts[intdiv($n, 2)] : intdiv($amounts[$n / 2 - 1] + $amounts[$n / 2], 2);
            $typical = (int) ceil($median * (float) ($policy['large_deposit_typical_multiple'] ?? 3));
            foreach ($rows as $t) {
                $category = $t['data']['initial_category'] ?? $t['data']['category_suggestion'] ?? null;
                if (in_array($category, ['own_transfer', 'refund'], true) || $t['credit_minor'] < $limit || ($fixed === null && $t['credit_minor'] < $typical)) {
                    continue;
                }
                $share = $average > 0 ? round($t['credit_minor'] / ($average * $monthCount) * 100) : null;
                $out[] = ['transaction_id' => $t['id'], 'document_version_id' => $t['document_version_id'] ?? null, 'page' => $t['data']['page'] ?? null, 'posting_date' => $t['posting_date'], 'credit_minor' => $t['credit_minor'], 'average_monthly_minor' => $average, 'limit_minor' => $limit, 'share_of_period_percent' => $share,
                    'observation' => 'Large deposit of $'.number_format($t['credit_minor'] / 100, 2).' on '.$t['posting_date'].' ('.($t['data']['description'] ?? 'deposit').'). It is at least '.($percent !== null ? $percent.'% of the average monthly deposits ($'.number_format($average / 100, 2).')' : 'the large-deposit amount').'. Source the deposit before counting it as income.'];
            }
        }

        return $out;
    }
}
