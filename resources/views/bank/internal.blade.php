@php($v = \App\Bank\Reports\PdfReport::prepare($report))
@php($P = \App\Bank\Reports\PdfReport::class)
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Income review report {{ $v['reportId'] }}</title>
@include('bank.partials.pdf-style')
</head>
<body>
@include('bank.partials.pdf-footer')

{{-- ================= PAGE 1: AT A GLANCE ================= --}}
<table class="banner">
    <tr>
        <td style="width:60%;">
            <table><tr>
                @if($v['logo'])<td style="width:44pt;padding:0 8pt 0 0;vertical-align:middle;"><div class="logo-tile"><img src="{{ $v['logo'] }}" style="width:28pt;height:28pt;"></div></td>@endif
                <td style="padding:0;vertical-align:middle;"><div class="brand">Non-QM Doc AI</div><div class="tag">BANK STATEMENT INCOME REVIEW</div></td>
            </tr></table>
        </td>
        <td class="right"><span class="pill pill-lg {{ $v['statusClass'] }}">{{ $v['statusLabel'] }}</span></td>
    </tr>
</table>
<div class="accent-bar"></div>

<h1>Income Review Report</h1>
<p class="muted" style="margin-bottom:9pt;">{{ $v['statusMeaning'] }}</p>

<table class="strip">
    <tr>
        <td style="width:30%;"><div class="lbl">Borrower</div><div class="val">{{ $report['borrower'] }}</div></td>
        <td style="width:22%;"><div class="lbl">Loan number</div><div class="val nowrap">{{ $report['loan_number'] }}</div></td>
        <td style="width:28%;"><div class="lbl">Review period</div><div class="val nowrap" style="font-size:9pt;">{{ $v['period'] }}</div></td>
        <td class="last"><div class="lbl">Issued</div><div class="val" style="font-size:9pt;">{{ $v['issuedDate'] }}</div><div class="small muted">{{ $v['issuedTime'] }}</div></td>
    </tr>
</table>

<div class="section" style="margin-top:14pt;">
    <table class="kpis">
        <tr>
            <td style="width:31%;"><div class="kpi hero {{ $v['withheld'] ? 'withheld' : '' }}"><div class="lbl">Qualifying monthly income</div><div class="num">{{ $v['income'] }}</div><div class="note">{{ $v['incomeNote'] }} &nbsp;·&nbsp; {{ $v['snapshotStatus'] }}</div></div></td>
            <td style="width:23%;"><div class="kpi"><div class="lbl">Eligible deposits</div><div class="num">{{ $v['eligible'] }}</div><div class="note">counted as income</div></div></td>
            <td style="width:23%;"><div class="kpi"><div class="lbl">Months reviewed</div><div class="num">{{ $v['months'] }}</div><div class="note">{{ $v['covered'] }} with statements</div></div></td>
            <td style="width:23%;"><div class="kpi"><div class="lbl">Expense factor</div><div class="num">{{ $v['expense']['value'] }}</div><div class="note">{{ $v['expense']['note'] }}</div></div></td>
        </tr>
    </table>
    <table class="kpis2">
        <tr>
            <td style="width:25%;"><div class="kpi"><div class="lbl">Observed deposits</div><div class="num">{{ $v['observed'] }}</div></div></td>
            <td style="width:25%;"><div class="kpi"><div class="lbl">Excluded deposits</div><div class="num">{{ $v['excluded'] }}</div></div></td>
            <td style="width:25%;"><div class="kpi"><div class="lbl">Ownership share</div><div class="num">{{ $v['ownership'] }}%</div></div></td>
            <td style="width:25%;"><div class="kpi"><div class="lbl">Flags raised</div><div class="num">{{ count($v['findings']) }}</div></div></td>
        </tr>
    </table>
</div>

<div class="section" style="margin-top:14pt;">
    <div class="callout avoid">
        <div class="t">In plain English</div>
        <p>{{ $v['summary'] }}</p>
    </div>
</div>

<div class="section avoid">
    <div class="section-head"><h2>Checks at a glance</h2></div>
    <table class="checks">
        @foreach($v['checks'] as $c)
            <tr>
                <td style="width:56%;"><span class="dot {{ $c['tone'] }}"></span>{{ $c['label'] }}</td>
                <td><span class="pill {{ $c['tone'] }}">{{ $c['result'] }}</span></td>
            </tr>
        @endforeach
    </table>
</div>

{{-- ================= PAGE 2: MONTHLY DEPOSITS ================= --}}
<div class="pagebreak"></div>
<div class="section-head" style="margin-top:0;">
    <h2>Monthly deposits</h2>
    <p class="sub">What came into the selected account(s) each month, and how much of it counts as income.</p>
</div>
<div class="legend small" style="margin-bottom:5pt;">
    <span class="sw" style="background:#0e7c71;margin-left:0;"></span>Eligible (counts as income)
    <span class="sw" style="background:#f4b740;"></span>Excluded (does not count)
    <span class="sw" style="background:#fff;border:0.75pt dashed #b6c2d0;"></span>No deposits shown
    <span class="muted" style="margin-left:10pt;">Tallest bar = {{ $v['chart']['max'] }}</span>
</div>
@include('bank.partials.pdf-chart', ['chart' => $v['chart']])

@if($v['observed'] !== '$0.00')
<div style="margin-top:12pt;" class="avoid">
    <div class="lbl">Where the {{ $v['observed'] }} of deposits went</div>
    <table class="split">
        <tr>
            @if($v['eligiblePct'] > 0)<td style="width:{{ $v['eligiblePct'] }}%;background:#0e7c71;{{ $v['excludedPct'] > 0 ? 'border-radius:7pt 0 0 7pt;' : 'border-radius:7pt;' }}">{{ $v['eligiblePct'] }}% counted</td>@endif
            @if($v['excludedPct'] > 0)<td style="width:{{ $v['excludedPct'] }}%;background:#f4b740;color:#3b2a02;{{ $v['eligiblePct'] > 0 ? 'border-radius:0 7pt 7pt 0;' : 'border-radius:7pt;' }}">{{ $v['excludedPct'] }}% not counted</td>@endif
        </tr>
    </table>
</div>
@endif

<div class="section avoid" style="margin-top:12pt;">
    <div class="section-head"><h2>How the monthly income was worked out</h2></div>
    <table class="eq">
        <tr>
            <td style="width:30%;"><div class="box"><div class="lbl">Eligible deposits</div><div class="val">{{ $v['eligible'] }}</div></div></td>
            <td class="op">÷</td>
            <td style="width:22%;"><div class="box"><div class="lbl">Months in period</div><div class="val">{{ $v['months'] }}</div></div></td>
            <td class="op">=</td>
            <td style="width:30%;"><div class="box res"><div class="lbl">Monthly income</div><div class="val">{{ $v['income'] }}</div></div></td>
        </tr>
    </table>
    <p class="small muted" style="margin-top:5pt;">Ownership share {{ $v['ownership'] }}% and income remaining after the expense factor {{ $v['remaining'] ?? '100' }}% are applied to the eligible deposits first. Rounding: {{ $v['rounding'] }}.</p>
</div>

<div class="section avoid" style="margin-top:12pt;">
    <table class="data tight">
        <thead>
            <tr><th>Month</th><th class="right">Deposits</th><th class="right">Excluded</th><th class="right">Eligible</th><th class="center" style="text-align:center;">Statement for month</th></tr>
        </thead>
        @foreach($v['monthRows'] as $i => $m)
            <tr class="{{ $i % 2 ? 'alt' : '' }}">
                <td class="bold">{{ $m['month'] }}</td>
                <td class="right">{{ $m['observed'] }}</td>
                <td class="right {{ $m['excluded'] !== '$0.00' ? 'excl' : 'muted' }}">{{ $m['excluded'] }}</td>
                <td class="right bold">{{ $m['eligible'] }}</td>
                <td class="center bold" style="color:{{ $m['complete'] ? '#166534' : '#b45309' }};">{{ $m['complete'] ? 'Complete' : 'Missing' }}</td>
            </tr>
        @endforeach
        <tr class="total">
            <td>Total, {{ $v['months'] }} months</td>
            <td class="right">{{ $v['observed'] }}</td>
            <td class="right">{{ $v['excluded'] }}</td>
            <td class="right">{{ $v['eligible'] }}</td>
            <td></td>
        </tr>
    </table>
</div>

{{-- ================= FLAGS ================= --}}
<div class="pagebreak"></div>
<div class="section-head" style="margin-top:0;">
    <h2>Flags and reviewer decisions</h2>
    <p class="sub">Things the system noticed that a person should look at. A flag is not proof of a problem, and the report never declines a loan on its own.</p>
</div>
<p class="small" style="margin-bottom:8pt;">
    <span class="pill blue">INFO</span> good to know &nbsp;&nbsp;
    <span class="pill amber">REVIEW</span> needs a reviewer's judgement &nbsp;&nbsp;
    <span class="pill red">HIGH</span> serious, resolve before relying on the figure
</p>
@forelse($v['findings'] as $f)
    <div class="flag {{ $f['tone'] }}">
        <div class="head">
            <table><tr>
                <td style="width:78%;"><span class="pill {{ $f['tone'] }}">{{ strtoupper($f['severity']) }}</span> &nbsp;<span class="bold" style="font-size:10.5pt;color:#102840;">{{ $f['title'] }}</span></td>
                <td class="right muted small">Flag #{{ $f['id'] }}@if($f['page']) · page {{ $f['page'] }}@endif @if($f['version']) · statement v{{ $f['version'] }}@endif</td>
            </tr></table>
        </div>
        <div class="body">
            <div class="k" style="margin-top:0;">What was found</div>
            <p style="margin:0;">{{ $f['observation'] }}</p>
            @if($f['explanation'])<div class="k">What this means</div><p style="margin:0;">{{ $f['explanation'] }}</p>@endif
            @if($f['action'])<div class="k">Suggested next step</div><p style="margin:0;">{{ $f['action'] }}.</p>@endif
            <div class="decision">
                <table><tr>
                    <td style="width:24%;"><div class="lbl">Reviewer decision</div><span class="pill {{ $f['decisionTone'] }}">{{ strtoupper($f['decision']) }}</span></td>
                    <td style="width:28%;"><div class="lbl">Reason</div><div class="small">{{ $f['reason'] ?: '—' }}</div></td>
                    <td><div class="lbl">Reviewer notes</div><div class="small">{{ $f['notes'] ?: 'No note added.' }}</div></td>
                </tr></table>
            </div>
        </div>
    </div>
@empty
    <p class="muted">No flags were raised for this file.</p>
@endforelse

<div class="section avoid">
    <div class="section-head"><h2>Returned payments and overdrafts</h2><p class="sub">NSF = payment refused for lack of funds. Overdraft = account went below zero.</p></div>
    <table class="strip">
        <tr>
            <td style="width:25%;"><div class="lbl">NSF events</div><div class="val">{{ $v['nsf']['nsfEvents'] }} <span class="small muted">· fees {{ $v['nsf']['nsfFees'] }}</span></div></td>
            <td style="width:25%;"><div class="lbl">Overdraft events</div><div class="val">{{ $v['nsf']['odEvents'] }} <span class="small muted">· fees {{ $v['nsf']['odFees'] }}</span></div></td>
            <td class="last"><div class="lbl">Lowest balance seen</div><div class="val">{{ $v['nsf']['lowest'] ?? 'Not available' }}</div></td>
        </tr>
    </table>
    @foreach($v['nsf']['conditions'] as $c)<p class="small" style="margin-top:6pt;"><span class="bold">Review condition:</span> {{ $c }}</p>@endforeach
    @if($v['nsf']['negativeDays'])<p class="small muted">Days below zero: {{ $v['nsf']['negativeDays'] }}.</p>@endif
    @if($v['nsf']['action'])<p class="small muted">{{ $v['nsf']['action'] }}.</p>@endif
</div>

<div class="section avoid">
    <div class="section-head"><h2>Conditions to clear</h2><p class="sub">Shared with the broker.</p></div>
    @forelse($v['conditions'] as $c)
        <p>{{ $c['text'] }} &nbsp;<span class="pill grey">{{ strtoupper($c['status']) }}</span></p>
    @empty
        <p class="muted">No conditions have been added.</p>
    @endforelse
</div>

{{-- ================= ACCOUNTS ================= --}}
<div class="section">
    <div class="section-head"><h2>Borrower, file and statements</h2></div>
    <table class="strip" style="margin-bottom:8pt;">
        <tr>
            <td style="width:35%;"><div class="lbl">Borrower</div><div class="val">{{ $report['borrower'] }}</div></td>
            <td style="width:25%;"><div class="lbl">Loan number</div><div class="val">{{ $report['loan_number'] }}</div></td>
            <td class="last"><div class="lbl">File name</div><div class="val" style="font-size:8.5pt;">{{ $report['file_name'] }}</div></td>
        </tr>
    </table>
    <table class="data avoid">
        <thead><tr><th style="width:26%;">Bank</th><th style="width:24%;">Account holder</th><th>Account</th><th>Type</th><th>Used for</th><th>Verified</th></tr></thead>
        @foreach($v['accounts'] as $a)
            <tr>
                <td class="bold">{{ $a['institution'] }}</td><td>{{ $a['holder'] }}</td><td>{{ $a['masked'] }}</td><td>{{ $a['designation'] }}</td>
                <td><span class="pill {{ $a['selected'] ? 'green' : 'grey' }} nowrap">{{ strtoupper($a['role']) }}</span></td>
                <td><span class="pill {{ $a['verified'] ? 'green' : 'amber' }}">{{ $a['verified'] ? 'YES' : 'NO' }}</span></td>
            </tr>
        @endforeach
    </table>
    <p class="small muted" style="margin-top:5pt;">Review period: {{ $v['monthsList'] }}. Statements are provided for {{ $v['covered'] }} of {{ $v['months'] }} months. Account numbers are masked.</p>
</div>

{{-- ================= NOTES ================= --}}
<div class="section">
    <div class="section-head"><h2>Assumptions, gaps and missing information</h2></div>
    @foreach($v['missing'] as $m)<div class="note-item"><span class="bold">Missing:</span> {{ $m }}</div>@endforeach
    @foreach($v['notes'] as $n)<div class="note-item avoid"><span class="bold">{{ $n['title'] }}.</span> {{ $n['text'] }}</div>@endforeach
    @foreach($v['assumptions'] as $a)<div class="note-item" style="border-left-color:#0ea5e9;background:#f0f9ff;"><span class="bold">Assumption:</span> {{ $a }}</div>@endforeach
    @if(! count($v['missing']) && ! count($v['notes']) && ! count($v['assumptions']))<p class="muted">None.</p>@endif
    @if($v['sustainability'])<p class="small muted">{{ $v['sustainability'] }}</p>@endif
</div>

{{-- ================= DEPOSIT DETAIL ================= --}}
<div class="section">
    <div class="section-head"><h2>Deposits counted as income</h2><p class="sub">Each line points back to the statement (version and page) so it can be checked.</p></div>
    @if(count($v['included']))
    <table class="data tight">
        <thead><tr><th>Date</th><th>Description</th><th>Type</th><th class="right">Deposit</th><th class="right">Counted</th><th>Source</th></tr></thead>
        @foreach($v['included'] as $i => $t)
            <tr class="{{ $i % 2 ? 'alt' : '' }}">
                <td class="nowrap">{{ $t['date'] }}</td><td>{{ $t['description'] }}</td><td>{{ $t['category'] }}</td>
                <td class="right">{{ $t['credit'] }}</td><td class="right bold">{{ $t['eligible'] }}</td>
                <td class="muted tiny nowrap">Tx {{ $t['id'] }} · v{{ $t['version'] }} · p.{{ $t['page'] }}</td>
            </tr>
        @endforeach
        <tr class="total"><td colspan="4">Total counted</td><td class="right">{{ $v['eligible'] }}</td><td></td></tr>
    </table>
    @else
    <p class="muted">No deposits are counted yet.</p>
    @endif
</div>

<div class="section avoid">
    <div class="section-head"><h2>Deposits not counted</h2><p class="sub">These are in the statements but do not count as income under the policy.</p></div>
    @if(count($v['excludedRows']))
    <table class="data tight">
        <thead><tr><th>Date</th><th>Description</th><th>Type</th><th class="right">Deposit</th><th class="right">Not counted</th><th>Source</th></tr></thead>
        @foreach($v['excludedRows'] as $i => $t)
            <tr class="{{ $i % 2 ? 'alt' : '' }}">
                <td class="nowrap">{{ $t['date'] }}</td><td>{{ $t['description'] }}</td><td>{{ $t['category'] }}</td>
                <td class="right">{{ $t['credit'] }}</td><td class="right excl bold">{{ $t['excluded'] }}</td>
                <td class="muted tiny nowrap">Tx {{ $t['id'] }} · v{{ $t['version'] }} · p.{{ $t['page'] }}</td>
            </tr>
        @endforeach
        <tr class="total"><td colspan="4">Total not counted</td><td class="right">{{ $v['excluded'] }}</td><td></td></tr>
    </table>
    <p class="small muted" style="margin-top:4pt;">Reason applied to each line above: category not eligible under the policy, not yet resolved, or excluded by the reviewer.</p>
    @else
    <p class="muted">No deposits were excluded.</p>
    @endif
</div>

{{-- ================= METHOD + GLOSSARY ================= --}}
<div class="section avoid">
    <div class="section-head"><h2>How this report works</h2><p class="sub">The method in plain words.</p></div>
    <table class="steps">
        @foreach([
            'We read the bank statements and list every deposit (money in) for the selected accounts.',
            'Each deposit is sorted by type. Only types the lender policy allows, such as payroll, can count as income.',
            'Deposits that do not qualify, such as transfers between your own accounts, refunds or unsourced large deposits, are set aside.',
            'The counted deposits are added up and divided by the months in the review period. Months without a statement add nothing but still count in the divisor.',
            'A reviewer checks flagged items and records Accepted or Dismissed with a reason. This report only measures income; it is not a loan approval or an automatic decline.',
        ] as $i => $step)
            <tr><td style="width:24pt;"><div class="step-n">{{ $i + 1 }}</div></td><td style="padding-top:2pt;">{{ $step }}</td></tr>
        @endforeach
    </table>
</div>

<div class="section">
    <div class="section-head"><h2>Reviewer activity log</h2><p class="sub">Every decision, kept exactly as recorded.</p></div>
    @if(count($v['history']))
    <table class="data">
        <thead><tr><th>Decision</th><th>Date</th><th>About</th><th>Outcome</th><th>Reason code</th><th>Notes</th></tr></thead>
        @foreach($v['history'] as $i => $h)
            <tr class="{{ $i % 2 ? 'alt' : '' }}">
                <td>#{{ $h['id'] }}</td><td class="nowrap">{{ $h['date'] }}</td><td class="nowrap">{{ $h['what'] }}</td>
                <td><span class="pill {{ $h['status'] === 'Accepted' ? 'green' : ($h['status'] === 'Dismissed' ? 'grey' : 'amber') }}">{{ strtoupper($h['status']) }}</span></td>
                <td class="small">{{ $h['reason'] }}</td><td class="small">{{ $h['notes'] ?: '—' }}</td>
            </tr>
        @endforeach
    </table>
    @else
    <p class="muted">No reviewer decisions were recorded.</p>
    @endif
</div>

<div class="section">
    <div class="section-head"><h2>Words used in this report</h2></div>
    <table class="gloss">
        @foreach($v['glossary'] as $term => $meaning)<tr class="avoid"><td class="term">{{ $term }}</td><td>{{ $meaning }}</td></tr>@endforeach
    </table>
</div>

<div class="section avoid">
    <div class="section-head"><h2>Report details</h2><p class="sub">For audit and traceability.</p></div>
    <table class="gloss">
        <tr><td class="term">Report ID</td><td class="mono">{{ $v['reportId'] }}</td></tr>
        <tr><td class="term">Status / version</td><td>{{ $v['statusLabel'] }} · report version {{ $report['report_version'] }} · calculation {{ $v['snapshotStatus'] }}</td></tr>
        <tr><td class="term">Rule applied</td><td>{{ $v['rule'] }} · {{ $v['workflow'] }} workflow</td></tr>
        @if($v['approval'])<tr><td class="term">Policy approval</td><td>{{ $v['approval'] }}</td></tr>@endif
        <tr><td class="term">Income share</td><td>Ownership {{ $v['ownership'] }}% · remaining income {{ $v['remaining'] ?? '100' }}% · rounding {{ $v['rounding'] }}</td></tr>
        <tr><td class="term">Document checks</td><td>Internal: {{ $v['integrity']['internal'] }} · external complete: {{ $v['integrity']['external_complete'] ? 'yes' : 'NO — incomplete, not a clean result' }}<br><span class="small muted">{{ $v['integrity']['notice'] }}.</span></td></tr>
        <tr><td class="term">Reviewer / issued</td><td>Reviewer {{ $report['reviewer_id'] }} · {{ $report['issued_at'] }}</td></tr>
        @foreach($v['inputs'] as $in)<tr><td class="term">Statement file v{{ $in['document_version_id'] }}</td><td class="mono">SHA-256 {{ $in['sha256'] }}</td></tr>@endforeach
        <tr><td class="term">Snapshot hash</td><td class="mono">{{ $report['snapshot_hash'] }}</td></tr>
    </table>
    <p class="small muted" style="margin-top:6pt;">{{ $report['notice'] }}.</p>
</div>
</body>
</html>
