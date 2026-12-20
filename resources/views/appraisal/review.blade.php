@php($v = \App\Appraisal\PdfReview::prepare($report))
@php($r = $v['review'])
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Non-QM Appraisal Review {{ $v['reportId'] }}</title>
@include('bank.partials.pdf-style')
<style>
.chart-bars td { width: 50%; text-align: center; vertical-align: bottom; padding: 0 10pt; }
.bar-col { height: 96pt; vertical-align: bottom; }
.bar-fill { width: 42pt; margin: 0 auto; border-radius: 3pt 3pt 0 0; }
.bar-a { background: #102840; }
.bar-s { background: #0e7c71; }
.chart-bars { margin-top: 4pt; }
.data.tight td { white-space: nowrap; }
.data.tight td:nth-child(2) { white-space: normal; }
.range td { width: 33%; }
.sev-high { color: #991b1b; }
.sev-medium { color: #92400e; }
.sev-low { color: #075985; }
</style>
</head>
<body>
@include('appraisal.partials.pdf-footer')

<table class="banner">
    <tr>
        <td style="width:62%;">
            <table><tr>
                @if($v['logo'])<td style="width:44pt;padding:0 8pt 0 0;vertical-align:middle;"><div class="logo-tile"><img src="{{ $v['logo'] }}" style="width:28pt;height:28pt;"></div></td>@endif
                <td style="padding:0;vertical-align:middle;"><div class="brand">Non-QM Doc AI</div><div class="tag">{{ $v['tag'] }}</div></td>
            </tr></table>
        </td>
        <td class="right"><span class="pill pill-lg {{ $r['assessment_tone'] }}">{{ strtoupper($r['assessment']) }}</span></td>
    </tr>
</table>
<div class="accent-bar"></div>

<h1>Appraisal Review Report</h1>
<p class="muted" style="margin-bottom:9pt;">Independent document review of the uploaded appraisal for Non-QM underwriting. {{ $r['assessment_meaning'] }}</p>

<table class="strip">
    <tr>
        <td style="width:32%;"><div class="lbl">Subject</div><div class="val">{{ $r['property']['address'] }}</div></td>
        <td style="width:22%;"><div class="lbl">Loan number</div><div class="val nowrap">{{ $v['loan_number'] }}</div></td>
        <td style="width:24%;"><div class="lbl">Borrower</div><div class="val">{{ $v['borrower'] }}</div></td>
        <td class="last"><div class="lbl">Effective / report</div><div class="val" style="font-size:9pt;">{{ $r['property']['effective_date'] }}</div><div class="small muted">{{ $r['property']['report_date'] }}</div></td>
    </tr>
</table>

<div class="section">
    <table class="kpis">
        <tr>
            <td style="width:25%;"><div class="kpi hero"><div class="lbl">Appraised value</div><div class="num" style="font-size:18pt;">{{ $r['value']['appraised']['display'] }}</div><div class="note">{{ $r['value']['appraised']['source'] }}</div></div></td>
            <td style="width:25%;"><div class="kpi"><div class="lbl">Supported As-Is</div><div class="num" style="font-size:16pt;">{{ $r['value']['supported']['display'] }}</div><div class="note">From appraisal comps</div></div></td>
            <td style="width:25%;"><div class="kpi"><div class="lbl">Value variance</div><div class="num">{{ $r['value']['variance_percent'] }}</div><div class="note">Supported vs appraised</div></div></td>
            <td style="width:25%;"><div class="kpi"><div class="lbl">Condition</div><div class="num" style="font-size:13pt;">{{ $r['condition']['rating'] }}</div><div class="note">As reported</div></div></td>
        </tr>
    </table>
    <table class="kpis2">
        <tr>
            <td style="width:25%;"><div class="kpi"><div class="lbl">Low</div><div class="num">{{ $r['value']['range']['low']['display'] }}</div></div></td>
            <td style="width:25%;"><div class="kpi"><div class="lbl">Average</div><div class="num">{{ $r['value']['range']['average']['display'] }}</div></div></td>
            <td style="width:25%;"><div class="kpi"><div class="lbl">High</div><div class="num">{{ $r['value']['range']['high']['display'] }}</div></div></td>
            <td style="width:25%;"><div class="kpi"><div class="lbl">Gross rental return</div><div class="num">{{ $r['rental']['gross_return']['display'] }}</div></div></td>
        </tr>
    </table>
</div>

<div class="section">
    <div class="callout avoid">
        <div class="t">Review summary</div>
        <p>{{ $r['narrative'] }}</p>
    </div>
</div>

<div class="section avoid">
    <div class="section-head"><h2>As-Is value comparison</h2><p class="sub">{{ $r['value']['supported_basis'] }}</p></div>
    <table class="chart-bars">
        <tr>
            <td>
                <div class="bar-col">
                    @if($v['bars']['appraised']['height'])
                        <div class="bar-fill bar-a" style="height:{{ $v['bars']['appraised']['height'] }}pt;"></div>
                    @else
                        <div class="bar-empty"></div>
                    @endif
                </div>
                <div class="bold">{{ $v['bars']['appraised']['display'] }}</div>
                <div class="small muted">{{ $v['bars']['appraised']['label'] }}</div>
            </td>
            <td>
                <div class="bar-col">
                    @if($v['bars']['supported']['height'])
                        <div class="bar-fill bar-s" style="height:{{ $v['bars']['supported']['height'] }}pt;"></div>
                    @else
                        <div class="bar-empty"></div>
                    @endif
                </div>
                <div class="bold">{{ $v['bars']['supported']['display'] }}</div>
                <div class="small muted">{{ $v['bars']['supported']['label'] }}</div>
            </td>
        </tr>
    </table>
    <p class="small muted" style="margin-top:6pt;">{{ $r['value']['variance_note'] }}</p>
</div>

<div class="pagebreak"></div>
<div class="section-head" style="margin-top:0;"><h2>Property, condition, and market</h2></div>
<table class="data">
    <thead><tr><th>Item</th><th>Reported in appraisal</th></tr></thead>
    <tbody>
        @foreach(['property_type'=>'Property type','units'=>'Units','gla'=>'GLA','beds'=>'Beds','baths'=>'Baths','year_built'=>'Year built','site_area'=>'Site area','adu'=>'ADU','zoning'=>'Zoning','occupancy'=>'Loan occupancy','transaction'=>'Transaction','form'=>'Form'] as $key => $label)
            <tr class="{{ $loop->odd ? 'alt' : '' }}"><td>{{ $label }}</td><td>{{ $r['property'][$key] }}</td></tr>
        @endforeach
        <tr><td>Condition</td><td>{{ $r['condition']['rating'] }}</td></tr>
        <tr class="alt"><td>Quality</td><td>{{ $r['condition']['quality'] }}</td></tr>
        <tr><td>Repairs / deferred maintenance</td><td>{{ $r['condition']['repairs'] }} / {{ $r['condition']['deferred_maintenance'] }}</td></tr>
        <tr class="alt"><td>Location type</td><td>{{ $r['market']['location_type'] }}</td></tr>
        <tr><td>Market trend</td><td>{{ $r['market']['market_trend'] }}</td></tr>
        <tr class="alt"><td>Marketing time</td><td>{{ $r['market']['marketing_time'] }}</td></tr>
        <tr><td>Inventory</td><td>{{ $r['market']['inventory'] }}</td></tr>
        <tr class="alt"><td>% Remodeled</td><td>{{ $r['market']['percent_remodeled'] }}</td></tr>
    </tbody>
</table>
<p class="small muted">{{ $r['condition']['score_note'] }} {{ $r['market']['note'] }}</p>

<div class="section avoid">
    <div class="section-head"><h2>Non-QM rental and DSCR context</h2><p class="sub">Rent figures are shown only when extracted from the uploaded appraisal or supporting rent schedule.</p></div>
    <table class="data">
        <thead><tr><th>Metric</th><th>Value</th><th>Source</th></tr></thead>
        <tbody>
            <tr><td>Estimated monthly rent</td><td>{{ $r['rental']['monthly_rent']['display'] }}</td><td>{{ $r['rental']['monthly_rent']['source'] }}</td></tr>
            <tr class="alt"><td>Annualized rent</td><td>{{ $r['rental']['annualized_rent']['display'] }}</td><td>{{ $r['rental']['annualized_rent']['source'] }}</td></tr>
            <tr><td>Gross rental return</td><td>{{ $r['rental']['gross_return']['display'] }}</td><td>{{ $r['rental']['gross_return']['source'] }}</td></tr>
            <tr class="alt"><td>Market / qualifying DSCR</td><td>{{ $r['calculation']['market_dscr'] }} / {{ $r['calculation']['qualifying_dscr'] }}</td><td>Confirmed calculation snapshot, or N/A if inputs are not confirmed</td></tr>
            <tr><td>LTV</td><td>{{ $r['calculation']['ltv'] }}{{ $r['calculation']['ltv'] !== 'N/A' ? '%' : '' }}</td><td>Confirmed calculation snapshot</td></tr>
        </tbody>
    </table>
</div>

<div class="pagebreak"></div>
<div class="section-head" style="margin-top:0;"><h2>Comparable sales as reported in the appraisal</h2><p class="sub">{{ $r['comp_summary']['narrative'] }}</p></div>
@if(count($r['comps']))
<table class="data tight">
    <thead>
        <tr>
            <th>Comp</th><th>Address</th><th>Dist</th><th>GLA</th><th>Sale date</th><th>Cond</th><th class="right">Price</th><th class="right">Net adj</th><th class="right">Gross %</th><th class="right">Adjusted</th>
        </tr>
    </thead>
    <tbody>
        @foreach($r['comps'] as $comp)
            <tr class="{{ $loop->odd ? 'alt' : '' }}">
                <td>{{ $comp['label'] }}</td>
                <td>{{ $comp['address'] }}</td>
                <td>{{ $comp['distance'] }}</td>
                <td>{{ $comp['gla'] }}</td>
                <td>{{ $comp['sale_date'] }}</td>
                <td>{{ $comp['condition'] }}</td>
                <td class="right">{{ $comp['price'] }}</td>
                <td class="right">{{ $comp['net_adjustment'] }}</td>
                <td class="right">{{ $comp['gross_adjustment_percent'] }}</td>
                <td class="right">{{ $comp['adjusted_value'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
@else
<p>Structured comparable rows were not extracted. {{ $r['comp_summary']['narrative'] }}</p>
@endif
<p class="small muted">Distance range: {{ $r['comp_summary']['distance_range'] }} · Sale price range: {{ $r['comp_summary']['sale_price_range'] }} · Average net adjustment: {{ $r['adjustments']['average_net'] }} · Average gross adjustment: {{ $r['adjustments']['average_gross_percent'] }}</p>
@foreach($r['comp_summary']['notes'] as $note)<p class="small">{{ $note }}</p>@endforeach
@foreach($r['adjustments']['notes'] as $note)<p class="small">{{ $note }}</p>@endforeach

<div class="section">
    <div class="section-head"><h2>Checks at a glance</h2></div>
    <table class="checks">
        @foreach($r['checks'] as $c)
            <tr>
                <td style="width:62%;"><span class="dot {{ $c['tone'] }}"></span>{{ $c['label'] }}</td>
                <td><span class="pill {{ $c['tone'] }}">{{ $c['result'] }}</span></td>
            </tr>
        @endforeach
    </table>
</div>

<div class="pagebreak"></div>
<div class="section-head" style="margin-top:0;"><h2>Risk flags and underwriting actions</h2></div>
@forelse($r['flags'] as $flag)
    <div class="flag {{ $flag['severity'] === 'high' ? 'red' : ($flag['severity'] === 'medium' ? 'amber' : 'blue') }}">
        <div class="head"><span class="pill {{ $flag['severity'] === 'high' ? 'red' : ($flag['severity'] === 'medium' ? 'amber' : 'blue') }}">{{ strtoupper($flag['severity']) }}</span> <strong>{{ $flag['title'] }}</strong></div>
        <div class="body">
            <p>{{ $flag['detail'] }}</p>
            <div class="k">Underwriting action</div>
            <p>{{ $flag['action'] }}</p>
        </div>
    </div>
@empty
    <p>No structured risk flags were generated from the extracted appraisal evidence.</p>
@endforelse

<div class="section">
    <div class="section-head"><h2>Recommended Non-QM follow-up</h2></div>
    @foreach($r['actions'] as $action)
        <div class="note-item">{{ $action }}</div>
    @endforeach
</div>

<div class="section">
    <div class="section-head"><h2>Open findings from the review ledger</h2></div>
    @forelse($v['findings'] as $finding)
        @php($f = \App\Appraisal\PdfReview::fmtFinding($finding))
        <div class="flag grey">
            <div class="head"><strong>{{ ucfirst($f['category']) }}</strong> · {{ $f['status'] }}</div>
            <div class="body"><p>{{ $f['observation'] }}</p><p class="small muted">{{ $f['what_verify'] }}</p></div>
        </div>
    @empty
        <p>No findings were stored on this report snapshot.</p>
    @endforelse
</div>

<div class="section">
    <div class="section-head"><h2>Disclaimer</h2></div>
    <p class="small">{{ $r['disclaimer'] }}</p>
    <p class="small muted">Snapshot {{ $v['hash'] }} · Processing {{ $v['status'] }} · File {{ $v['file'] }}</p>
</div>
</body>
</html>
