@php($c = $chart)
<table class="chart">
    <tr>
        @foreach($c['bars'] as $b)
            <td style="width:{{ round(100 / count($c['bars']), 2) }}%;">
                @if($b['empty'])
                    <div class="bar-label">&nbsp;</div>
                    <div class="bar-empty"></div>
                @else
                    <div class="bar-label">{{ $c['dense'] ? '' : $b['value'] }}</div>
                    @if($b['excluded'] > 0)<div class="bar-x top" style="height:{{ $b['excluded'] }}pt;"></div>@endif
                    @if($b['eligible'] > 0)<div class="bar-e" style="height:{{ $b['eligible'] }}pt;@if($b['excluded'] > 0) border-radius:0;@endif"></div>@endif
                @endif
            </td>
        @endforeach
    </tr>
</table>
<table class="chart axis">
    <tr>
        @foreach($c['bars'] as $b)
            <td style="width:{{ round(100 / count($c['bars']), 2) }}%;{{ $c['dense'] ? 'font-size:5.5pt;' : '' }}">{{ $b['label'] }}@if(! $b['covered'] && ! ($v['broker'] ?? false))<br><span style="color:#b45309;font-size:5.5pt;">no stmt</span>@endif</td>
        @endforeach
    </tr>
</table>
