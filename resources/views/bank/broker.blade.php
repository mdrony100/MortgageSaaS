@php($v = \App\Bank\Reports\PdfReport::prepare($report))
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Income summary {{ $v['reportId'] }}</title>
@include('bank.partials.pdf-style')
</head>
<body>
@include('bank.partials.pdf-footer')

<table class="banner">
    <tr>
        <td style="width:60%;">
            <table><tr>
                @if($v['logo'])<td style="width:44pt;padding:0 8pt 0 0;vertical-align:middle;"><div class="logo-tile"><img src="{{ $v['logo'] }}" style="width:28pt;height:28pt;"></div></td>@endif
                <td style="padding:0;vertical-align:middle;"><div class="brand">Non-QM Doc AI</div><div class="tag">INCOME SUMMARY</div></td>
            </tr></table>
        </td>
        <td class="right"><span class="pill pill-lg {{ $v['statusClass'] }}">{{ $v['statusLabel'] }}</span></td>
    </tr>
</table>
<div class="accent-bar"></div>

<h1>Income Summary</h1>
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
            <td style="width:44%;"><div class="kpi hero"><div class="lbl">Qualifying monthly income</div><div class="num">{{ $v['income'] }}</div><div class="note">per month</div></div></td>
            <td style="width:28%;"><div class="kpi"><div class="lbl">Eligible deposits</div><div class="num">{{ $v['eligibleTotal'] }}</div><div class="note">counted as income</div></div></td>
            <td style="width:28%;"><div class="kpi"><div class="lbl">Months reviewed</div><div class="num">{{ $v['months'] }}</div><div class="note">{{ $v['period'] }}</div></div></td>
        </tr>
    </table>
</div>

<div class="section" style="margin-top:14pt;">
    <div class="callout avoid"><div class="t">In plain English</div><p>{{ $v['summary'] }}</p></div>
</div>

<div class="section avoid">
    <div class="section-head"><h2>Monthly eligible deposits</h2><p class="sub">The deposits that count as income, month by month.</p></div>
    @include('bank.partials.pdf-chart', ['chart' => $v['chart']])
</div>

<div class="section avoid">
    <table class="data">
        <thead><tr><th>Month</th><th class="right">Eligible deposits (USD)</th></tr></thead>
        @foreach($v['rows'] as $i => $m)
            <tr class="{{ $i % 2 ? 'alt' : '' }}"><td class="bold">{{ $m['month'] }}</td><td class="right">{{ $m['amount'] }}</td></tr>
        @endforeach
        <tr class="total"><td>Total, {{ $v['months'] }} months</td><td class="right">{{ $v['eligibleTotal'] }}</td></tr>
    </table>
</div>

<div class="section">
    <div class="section-head"><h2>Explanation</h2></div>
    @if(trim((string) $report['explanation']) !== '')<p>{{ $report['explanation'] }}</p>@else<p class="muted">No explanation was added.</p>@endif
</div>

<div class="section avoid">
    <div class="section-head"><h2>Conditions to clear</h2></div>
    @forelse($report['conditions'] as $c)
        <p>{{ $c['text'] }} &nbsp;<span class="pill grey">{{ strtoupper($c['status']) }}</span></p>
    @empty
        <p class="muted">No conditions have been added.</p>
    @endforelse
</div>

<div class="section avoid">
    <div class="section-head"><h2>Words used in this report</h2></div>
    <table class="gloss">
        <tr><td class="term">Qualifying monthly income</td><td>Eligible deposits divided by the number of months reviewed.</td></tr>
        <tr><td class="term">Eligible deposits</td><td>Deposits the lender policy allows to count as income, for example payroll.</td></tr>
        <tr><td class="term">Snapshot hash</td><td>A fingerprint of the exact figures behind this report.</td></tr>
    </table>
    <p class="small muted" style="margin-top:6pt;">{{ $report['notice'] }}. Report version {{ $report['report_version'] }} · snapshot <span class="mono">{{ $report['snapshot_hash'] }}</span></p>
</div>
</body>
</html>
