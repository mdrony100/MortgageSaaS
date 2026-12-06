<?php

namespace App\Bank\Reports;

use App\Bank\Money;

/**
 * Presentation helper for the PDF income report. It only re-arranges and labels data that is already
 * frozen in the issued report (nothing is recalculated and no new figures are invented).
 */
class PdfReport
{
    private const CATEGORY_LABELS = [
        'payroll_income' => 'Payroll / salary',
        'owner_distribution' => 'Owner distribution',
        'own_transfer' => 'Transfer from own account',
        'refund' => 'Refund',
        'other_deposit' => 'Other deposit',
        'cash_deposit' => 'Cash deposit',
    ];

    /** Plain-words glossary shown at the end of the internal report. */
    public const GLOSSARY = [
        'Qualifying monthly income' => 'The monthly income figure this review supports: eligible deposits divided by the months in the review period.',
        'Observed deposits' => 'Every credit (money in) the statements show for the selected accounts in the review period.',
        'Eligible deposits' => 'The part of the observed deposits that the lender policy allows to count as income, for example payroll.',
        'Excluded deposits' => 'Deposits that do not count as income, for example transfers between your own accounts, refunds or deposits not yet sourced.',
        'Coverage' => 'Whether a statement is available for a month. A month without a statement adds nothing to the total, but it still counts in the divisor.',
        'Expense factor' => 'A share of business income that a policy may remove to allow for business costs. "None applied" means deposits are counted in full.',
        'NSF / overdraft' => 'A payment the bank refused for lack of funds (NSF), or a payment it allowed that took the account below zero (overdraft). Both usually carry a fee.',
        'Large deposit' => 'A single deposit that is big compared with normal deposits. It needs a source (for example a letter or matching document) before it can count.',
        'Specialist (external) checks' => 'Optional third-party document-fraud checks. "Unavailable" or "pending" is not the same as "no fraud found".',
        'Snapshot hash' => 'A fingerprint of the exact figures behind this report. If the figures change, the fingerprint changes.',
    ];

    public static function prepare(array $r): array
    {
        $broker = $r['audience'] === 'broker';
        $status = $r['status'];
        $v = [
            'broker' => $broker,
            'status' => $status,
            'statusLabel' => $status === 'final' ? 'FINAL' : 'PRELIMINARY',
            'statusClass' => $status === 'final' ? 'green' : 'amber',
            'statusMeaning' => $status === 'final'
                ? 'Final: the reviewer has issued this as the final income figure.'
                : 'Preliminary: a working figure that is still incomplete or under review. It is not a final qualifying income.',
            'issued' => self::issued($r['issued_at']),
            'issuedDate' => (new \DateTimeImmutable($r['issued_at']))->setTimezone(new \DateTimeZone('UTC'))->format('M j, Y'),
            'issuedTime' => (new \DateTimeImmutable($r['issued_at']))->setTimezone(new \DateTimeZone('UTC'))->format('H:i').' UTC',
            'reportId' => self::reportId($r),
            'font' => self::needsUnicodeFont($r) ? 'DejaVu Sans' : 'Helvetica',
            'logo' => self::logo(),
        ];

        return $broker ? $v + self::broker($r) : $v + self::internal($r);
    }

    // ---------------------------------------------------------------- formatting

    public static function fmt(int|string|null $minor, bool $symbol = true): string
    {
        if ($minor === null || $minor === '') {
            return '—';
        }

        return self::fmtDollars(Money::dollars((int) $minor), $symbol);
    }

    /** Format a dollar string such as "1662.50" as "$1,662.50". */
    public static function fmtDollars(?string $dollars, bool $symbol = true): string
    {
        if ($dollars === null || $dollars === '') {
            return '—';
        }
        $neg = str_starts_with($dollars, '-');
        $dollars = ltrim($dollars, '-');
        [$int, $dec] = array_pad(explode('.', $dollars, 2), 2, '00');
        $int = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $int);

        return ($neg ? '-' : '').($symbol ? '$' : '').$int.'.'.str_pad(substr($dec, 0, 2), 2, '0');
    }

    public static function compact(int $minor): string
    {
        $d = abs($minor) / 100;
        $s = $d >= 1000000 ? round($d / 1000000, 1).'M' : ($d >= 1000 ? round($d / 1000, 1).'K' : (string) round($d));

        return ($minor < 0 ? '-' : '').'$'.$s;
    }

    public static function month(string $ym, bool $short = true): string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m', $ym);

        return $d ? $d->format($short ? 'M y' : 'F Y') : $ym;
    }

    public static function date(?string $d): string
    {
        $t = $d ? date_create($d) : false;

        return $t ? $t->format('M j, Y') : (string) $d;
    }

    private static function issued(string $iso): string
    {
        $t = new \DateTimeImmutable($iso);
        $u = $t->setTimezone(new \DateTimeZone('UTC'));

        return $u->format('M j, Y').' at '.$u->format('H:i').' UTC';
    }

    private static function reportId(array $r): string
    {
        return strtoupper($r['loan_number']).'-'.($r['audience'] === 'broker' ? 'BRK' : 'INT').'-V'.$r['report_version'].'-'.strtoupper(substr($r['snapshot_hash'], 0, 8));
    }

    public static function label(?string $code): string
    {
        return self::CATEGORY_LABELS[$code] ?? ucfirst(str_replace('_', ' ', (string) $code));
    }

    /** Helvetica (built into PDF) covers Western European text; anything else switches the whole document to DejaVu Sans. */
    private static function needsUnicodeFont(array $r): bool
    {
        $text = (string) json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (! preg_match('/[^\x00-\x7F]/', $text)) {
            return false;
        }

        return substr_count(mb_convert_encoding($text, 'Windows-1252', 'UTF-8'), '?') > substr_count($text, '?');
    }

    private static function logo(): ?string
    {
        $path = public_path('images/brand/non-qm-doc-icon.png');

        return is_file($path) ? 'data:image/png;base64,'.base64_encode(file_get_contents($path)) : null;
    }

    // ---------------------------------------------------------------- bar chart

    /**
     * @param  array<int,array{month:string,eligible:int,excluded:int,covered:bool}>  $months
     */
    private static function chart(array $months): array
    {
        $max = max(1, ...array_map(fn ($m) => $m['eligible'] + $m['excluded'], $months));
        $height = 118.0;
        $bars = [];
        foreach ($months as $m) {
            $total = $m['eligible'] + $m['excluded'];
            $bars[] = [
                'label' => self::month($m['month']),
                'value' => $total > 0 ? self::compact($total) : '',
                'eligible' => round($height * $m['eligible'] / $max, 1),
                'excluded' => round($height * $m['excluded'] / $max, 1),
                'covered' => $m['covered'],
                'empty' => $total === 0,
            ];
        }

        return ['bars' => $bars, 'height' => $height, 'max' => self::compact($max), 'dense' => count($months) > 12];
    }

    // ---------------------------------------------------------------- broker

    private static function broker(array $r): array
    {
        $months = array_map(fn ($m) => [
            'month' => $m['month'],
            'eligible' => (int) round(((float) $m['eligible_deposits_usd']) * 100),
            'excluded' => 0,
            'covered' => true,
        ], $r['monthly']);
        $total = array_sum(array_column($months, 'eligible'));

        return [
            'income' => self::fmtDollars($r['income_usd']),
            'period' => self::month($r['period'][0], false).' – '.self::month($r['period'][1], false),
            'months' => $r['months'],
            'eligibleTotal' => self::fmt($total),
            'rows' => array_map(fn ($m) => ['month' => self::month($m['month'], false), 'amount' => self::fmt($m['eligible'])], $months),
            'chart' => self::chart($months),
            'summary' => $r['income_usd'] === null
                ? 'The income figure has not been released for this file.'
                : 'Based on '.$r['months'].' months of bank statements ('.self::month($r['period'][0], false).' to '.self::month($r['period'][1], false).'), qualifying income is '.self::fmtDollars($r['income_usd']).' per month: eligible deposits of '.self::fmt($total).' divided by '.$r['months'].' months.',
        ];
    }

    // ---------------------------------------------------------------- internal

    private static function internal(array $r): array
    {
        $s = $r['snapshot'];
        $months = [];
        $covered = 0;
        foreach ($s['monthly'] as $m) {
            $months[] = ['month' => $m['month'], 'eligible' => $m['eligible_minor'], 'excluded' => $m['excluded_minor'], 'covered' => (bool) $m['coverage_complete']];
            $covered += $m['coverage_complete'] ? 1 : 0;
        }
        $observed = $s['observed_deposits_minor'];
        $eligible = $s['eligible_minor'];
        $excluded = $s['excluded_minor'];
        $withheld = $s['monthly_display'] === null;
        $expense = ($s['policy']['expense_treatment'] ?? 'none') === 'remaining_percent'
            ? ['value' => (string) (100 - (float) $s['remaining_percent']).'%', 'note' => $s['remaining_percent'].'% of income remains']
            : ['value' => 'None', 'note' => 'counted in full'];

        $findings = self::findings($r['findings']);
        $open = count(array_filter($findings, fn ($f) => $f['decision'] === 'Open'));

        // Group the long warning lists so they read as a few lines, without losing any information.
        $coverageGaps = [];
        $unreviewed = [];
        $otherWarnings = [];
        foreach ($s['warnings'] as $w) {
            if (preg_match('/^Missing coverage: (\d{4}-\d{2}) (.+)$/', $w, $m)) {
                $coverageGaps[$m[2]][] = $m[1];
            } elseif (preg_match('/^Unreviewed classification: (\d+)$/', $w, $m)) {
                $unreviewed[] = $m[1];
            } else {
                $otherWarnings[] = $w;
            }
        }
        $notes = [];
        foreach ($coverageGaps as $acct => $list) {
            $notes[] = ['title' => 'No statement for '.count($list).' month'.(count($list) === 1 ? '' : 's').' ('.$acct.')', 'text' => implode(', ', array_map(fn ($x) => self::month($x), $list)).'. These months add nothing to the total.'];
        }
        if ($unreviewed) {
            $notes[] = ['title' => count($unreviewed).' deposit'.(count($unreviewed) === 1 ? '' : 's').' not yet individually reviewed', 'text' => 'Transaction IDs: '.implode(', ', $unreviewed).'. Their category is the automatic one.'];
        }
        foreach ($otherWarnings as $w) {
            $notes[] = ['title' => $w, 'text' => ''];
        }

        $accounts = array_map(fn ($a) => [
            'institution' => $a['institution'], 'holder' => $a['holder'], 'masked' => $a['masked_account'],
            'designation' => ucfirst((string) $a['designation']),
            'role' => in_array($a['account_key'], $s['account_keys'], true) ? 'Income account' : 'Supporting',
            'selected' => in_array($a['account_key'], $s['account_keys'], true),
            'verified' => (bool) $a['verified'],
        ], $s['account_reviews']);
        $acctByKey = [];
        foreach ($s['account_reviews'] as $a) {
            $acctByKey[$a['account_key']] = $a['masked_account'];
        }

        $detail = fn (array $t) => [
            'id' => $t['transaction_id'], 'date' => self::date($t['posting_date']), 'description' => $t['original_description'],
            'category' => self::label($t['category']), 'credit' => self::fmt($t['credit_minor']), 'eligible' => self::fmt($t['eligible_minor']),
            'excluded' => self::fmt($t['excluded_minor']), 'reason' => $t['reason'], 'version' => $t['document_version_id'], 'page' => $t['page'],
            'account' => $acctByKey[$t['account_key']] ?? '',
        ];

        $checks = [];
        $nCovered = $covered;
        $nMonths = count($s['monthly']);
        $checks[] = ['label' => 'Statements for every month', 'result' => $nCovered === $nMonths ? 'Complete' : $nCovered.' of '.$nMonths.' months', 'tone' => $nCovered === $nMonths ? 'green' : 'amber'];
        $unver = array_filter($s['account_reviews'], fn ($a) => ! $a['verified']);
        $checks[] = ['label' => 'Account owner verified', 'result' => $unver ? 'Not yet verified' : 'Verified', 'tone' => $unver ? 'amber' : 'green'];
        $checks[] = ['label' => 'Deposits individually reviewed', 'result' => $unreviewed ? count($unreviewed).' still automatic' : 'All reviewed', 'tone' => $unreviewed ? 'amber' : 'green'];
        $checks[] = ['label' => 'Flags reviewed', 'result' => count($findings) === 0 ? 'No flags' : ($open ? $open.' open of '.count($findings) : 'All '.count($findings).' decided'), 'tone' => $open ? 'amber' : 'green'];
        $nsf = $s['nsf']['cumulative'] ?? [];
        $events = (int) ($nsf['nsf_events'] ?? 0) + (int) ($nsf['overdraft_events'] ?? 0);
        $checks[] = ['label' => 'NSF / overdraft events', 'result' => $events === 0 ? 'None found' : $events.' found', 'tone' => $events === 0 ? 'green' : 'amber'];
        $checks[] = ['label' => 'Internal document checks', 'result' => $r['integrity']['internal'], 'tone' => $r['integrity']['internal'] === 'Completed' ? 'green' : 'amber'];
        $checks[] = ['label' => 'Specialist (external) checks', 'result' => $r['integrity']['external_complete'] ? 'Complete' : 'Incomplete - not a clean result', 'tone' => $r['integrity']['external_complete'] ? 'green' : 'amber'];

        $summary = self::summary($r, $s, $withheld, $covered, count($months), $findings, $open);

        $history = array_map(fn ($a) => [
            'id' => $a['id'], 'date' => self::date($a['created_at'] ?? null),
            'what' => isset($a['data']['finding_id']) ? 'Flag #'.$a['data']['finding_id'] : 'Relationship review',
            'reason' => ($a['data']['reason_code'] ?? '').(isset($a['data']['reason_version']) ? ' ('.$a['data']['reason_version'].')' : ' (review-reasons-v1)'),
            'status' => self::decision($a['data']['status'] ?? ($a['data']['kind'] ?? 'relationship review')),
            'notes' => $a['data']['notes'] ?? '',
        ], $r['review_history']);

        return [
            'withheld' => $withheld,
            'snapshotStatus' => ucfirst($s['status']),
            'income' => $withheld ? 'Withheld' : self::fmtDollars($s['monthly_display']),
            'incomeNote' => $withheld ? 'not enough information yet' : 'per month',
            'eligible' => self::fmt($eligible), 'observed' => self::fmt($observed), 'excluded' => self::fmt($excluded),
            'eligiblePct' => $observed > 0 ? round(100 * $eligible / $observed) : 0,
            'excludedPct' => $observed > 0 ? 100 - round(100 * $eligible / $observed) : 0,
            'months' => $s['months'], 'covered' => $covered,
            'period' => self::month($s['selected_months'][0], false).' – '.self::month(end($s['selected_months']), false),
            'monthsList' => implode(', ', $s['selected_months']),
            'expense' => $expense,
            'ownership' => $s['ownership_percent'], 'remaining' => $s['remaining_percent'],
            'summary' => $summary,
            'checks' => $checks,
            'chart' => self::chart($months),
            'monthRows' => array_map(fn ($m) => [
                'month' => self::month($m['month'], false), 'observed' => self::fmt($m['observed_deposits_minor']), 'excluded' => self::fmt($m['excluded_minor']),
                'eligible' => self::fmt($m['eligible_minor']), 'complete' => (bool) $m['coverage_complete'],
            ], $s['monthly']),
            'accounts' => $accounts,
            'included' => array_map($detail, $s['included']),
            'excludedRows' => array_map($detail, $s['excluded']),
            'findings' => $findings,
            'nsf' => self::nsf($s['nsf']),
            'notes' => $notes,
            'missing' => array_values(array_filter($s['missing_inputs'], fn ($x) => $x !== '' && $x !== null)),
            'assumptions' => $s['assumptions'],
            'history' => $history,
            'conditions' => $r['public_conditions'],
            'integrity' => $r['integrity'],
            'rule' => $s['rule_name'].' v'.$s['rule_version'].' ('.$s['rule_status'].')',
            'workflow' => ucfirst($s['workflow']),
            'rounding' => $s['rounding'],
            'approval' => $s['policy']['approval_reference'] ?? null,
            'inputs' => $s['inputs'] ?? [],
            'glossary' => self::GLOSSARY,
            'sustainability' => $s['sustainability']['notice'] ?? null,
        ];
    }

    private static function summary(array $r, array $s, bool $withheld, int $covered, int $monthCount, array $findings, int $open): string
    {
        if ($withheld) {
            $why = array_values(array_filter($s['missing_inputs'])) ?: ['more review is needed'];

            return 'No income figure is shown yet. The calculation is on hold because: '.strtolower(implode('; ', $why)).'.';
        }
        $accts = count($s['account_keys']);
        $parts = [];
        $parts[] = ($r['status'] === 'final' ? 'This is the final income figure.' : 'This is a preliminary estimate, not a final qualifying income.');
        $parts[] = 'It uses statements covering '.$covered.' of the '.$monthCount.' months in the review period for '.$accts.' account'.($accts === 1 ? '' : 's').'. Of '.self::fmt($s['observed_deposits_minor']).' deposited, '.self::fmt($s['eligible_minor']).' counts as income and '.self::fmt($s['excluded_minor']).' does not.';
        $parts[] = 'Spread over all '.$s['months'].' months that is '.self::fmtDollars($s['monthly_display']).' a month.';
        if ($covered < $monthCount) {
            $parts[] = 'Months without a statement count as nothing but are not confirmed as zero, so treat the figure as incomplete until the missing statements are added.';
        }
        if ($findings) {
            $parts[] = $open ? $open.' of '.count($findings).' flagged items still need a reviewer decision.' : 'All '.count($findings).' flagged items have a reviewer decision.';
        }

        return implode(' ', $parts);
    }

    private static function decision(string $status): string
    {
        return match ($status) {
            'reviewed' => 'Accepted', 'resolved' => 'Resolved', 'rejected' => 'Dismissed', 'open' => 'Open', default => ucfirst($status),
        };
    }

    private static function findings(array $rows): array
    {
        $out = [];
        foreach ($rows as $f) {
            $d = $f['data'];
            $sev = $d['severity'] ?? 'review';
            [$sevLabel, $tone] = match (true) {
                $sev === 'info' => ['Info', 'blue'],
                $sev === 'review' => ['Review', 'amber'],
                in_array($sev, ['high', 'critical', 'error', 'blocking'], true) => ['High', 'red'],
                default => [ucfirst($sev), 'grey'],
            };
            $decision = self::decision($f['status']);
            $out[] = [
                'id' => $f['id'], 'severity' => $sevLabel, 'tone' => $tone,
                'title' => $d['code'] === 'large_deposit' ? 'Large deposit' : ($d['category'] === 'provider_status' ? 'Specialist check unavailable' : ucfirst(str_replace('_', ' ', $d['code'] ?? $d['category']))),
                'category' => ucfirst(str_replace('_', ' ', $d['category'])),
                'observation' => $d['observation'] ?? '', 'explanation' => $d['explanation'] ?? '', 'action' => $d['action'] ?? '',
                'page' => $f['source_page'] ?? ($f['location']['page'] ?? null),
                'version' => $f['source_document_version_id'] ?? ($f['location']['document_version_id'] ?? null),
                'decision' => $decision,
                'decisionTone' => match ($decision) {
                    'Accepted', 'Resolved' => 'green', 'Dismissed' => 'grey', default => 'amber'
                },
                'notes' => $f['disposition']['notes'] ?? '',
                'reason' => isset($f['disposition']['reason_code']) ? $f['disposition']['reason_code'].' ('.($f['disposition']['reason_version'] ?? 'review-reasons-v1').')' : '',
                'status' => $f['status'],
            ];
        }

        return $out;
    }

    private static function nsf(array $n): array
    {
        $c = $n['cumulative'] ?? [];
        $rows = [];
        foreach (($n['monthly'] ?? []) as $month => $m) {
            $rows[] = ['month' => self::month($month, false), 'nsf' => $m['nsf_events'] ?? 0, 'nsfFee' => self::fmt($m['nsf_fee_minor'] ?? 0), 'od' => $m['overdraft_events'] ?? 0, 'odFee' => self::fmt($m['overdraft_fee_minor'] ?? 0)];
        }

        return [
            'nsfEvents' => $c['nsf_events'] ?? 0, 'nsfFees' => self::fmt($c['nsf_fee_minor'] ?? 0),
            'odEvents' => $c['overdraft_events'] ?? 0, 'odFees' => self::fmt($c['overdraft_fee_minor'] ?? 0),
            'lowest' => isset($n['lowest_observed_balance_minor']) ? self::fmt($n['lowest_observed_balance_minor']) : null,
            'negativeDays' => $n['negative_days_status'] ?? null,
            'rows' => $rows,
            'conditions' => array_map(fn ($c) => $c['observation'].' (transactions '.implode(', ', $c['source_transaction_ids'] ?? []).')', $n['review_conditions'] ?? []),
            'action' => $n['action'] ?? '',
        ];
    }
}
