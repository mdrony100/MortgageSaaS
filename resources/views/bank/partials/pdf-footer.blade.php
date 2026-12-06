<div class="footer">
    <table>
        <tr>
            <td style="width:70%;padding-right:14pt;">
                <span class="bold" style="color:#102840;">Non-QM Doc AI</span> &nbsp;·&nbsp; Report ID {{ $v['reportId'] }} &nbsp;·&nbsp; Generated {{ $v['issued'] }}<br>
                {{ $report['notice'] }}.@if($v['status'] !== 'final') Preliminary figures are working estimates, not final qualifying income.@endif @if(! $v['broker']) Confidential: for internal underwriting use only; do not share with borrowers or brokers.@endif
            </td>
            <td class="pn">&nbsp;</td>
        </tr>
    </table>
</div>
