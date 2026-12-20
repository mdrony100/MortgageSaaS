<script setup lang="ts">
import { computed } from 'vue'

const props = defineProps<{ review?: any; facts?: any[]; findings?: any[] }>()

const nr = 'Not reported'
const na = 'N/A'

function metric(value: any, fallback = nr) {
  if (value == null || value === '') return fallback
  if (typeof value === 'object') return value.display || fallback
  return String(value)
}

const review = computed(() => {
  const raw = props.review && typeof props.review === 'object' ? props.review : null
  if (raw?.schema_version === 2 || raw?.assessment) {
    return {
      assessment: raw.assessment || 'Review Required',
      assessment_tone: raw.assessment_tone || 'amber',
      assessment_meaning: raw.assessment_meaning || 'A person still completes this review.',
      narrative: raw.narrative || 'Extracted figures are shown only when the appraisal reported them.',
      property: raw.property || {},
      value: raw.value || {},
      condition: raw.condition || {},
      rental: raw.rental || {},
      market: raw.market || {},
      comps: Array.isArray(raw.comps) ? raw.comps : [],
      comp_summary: raw.comp_summary || {},
      adjustments: raw.adjustments || {},
      checks: Array.isArray(raw.checks) ? raw.checks : [],
      flags: Array.isArray(raw.flags) ? raw.flags : [],
      actions: Array.isArray(raw.actions) ? raw.actions : [],
      calculation: raw.calculation || {},
      disclaimer: raw.disclaimer || 'Non-QM Doc AI document review. Not an appraisal or loan approval.',
    }
  }
  const facts = props.facts || []
  const pick = (key: string) => facts.find((f: any) => f.data?.key === key)?.confirmation?.value || facts.find((f: any) => f.data?.key === key)?.data?.normalized || nr
  return {
    assessment: 'Review Required',
    assessment_tone: 'amber',
    assessment_meaning: 'This review was stored before the executive summary format. Missing figures stay Not reported.',
    narrative: 'Open extracted facts and the original appraisal. Figures that were not stored remain Not reported.',
    property: { address: pick('address'), form: pick('form'), units: pick('units'), occupancy: nr, transaction: nr, gla: pick('gla'), adu: pick('adu'), effective_date: pick('effective_date'), report_date: pick('report_date') },
    value: { appraised: { display: pick('appraised_value') }, supported: { display: nr }, variance_percent: na, range: { low: { display: nr }, average: { display: nr }, high: { display: nr } }, supported_basis: 'Supported As-Is is derived only when comparable indications were extracted.' },
    condition: { rating: pick('condition'), quality: pick('quality') },
    rental: { monthly_rent: { display: pick('market_rent') }, annualized_rent: { display: nr }, gross_return: { display: na } },
    market: { location_type: pick('location'), marketing_time: pick('marketing_time'), market_trend: pick('market_trends'), inventory: nr, percent_remodeled: nr },
    comps: [],
    comp_summary: { narrative: pick('comparables'), notes: [] },
    adjustments: { average_net: na, average_gross_percent: na, notes: [] },
    checks: [],
    flags: (props.findings || []).slice(0, 8).map((f: any) => ({ severity: 'medium', title: String(f.data?.category || 'review').replaceAll('_', ' '), detail: f.data?.observation || 'Review required', action: f.data?.what_verify || 'Verify Against Program Guidelines' })),
    actions: ['Verify Against Program Guidelines. This review does not clear conditions or approve the loan.'],
    calculation: {},
    disclaimer: 'Non-QM Doc AI document review. Not an appraisal or loan approval.',
  }
})

function toneClass(tone: string) {
  if (tone === 'green' || tone === 'Pass') return 'teal'
  if (tone === 'red' || tone === 'Fail') return 'red'
  return 'amber'
}
function sevClass(sev: string) {
  if (sev === 'high') return 'high'
  if (sev === 'low') return 'low'
  return 'medium'
}
</script>
<template>
<section class="apr-exec" aria-label="Non-QM appraisal review summary">
  <header class="apr-exec-head">
    <div>
      <p class="apr-kicker">Non-QM Doc AI · Appraisal Review</p>
      <h3>Executive summary</h3>
      <p class="muted">{{ review.assessment_meaning }}</p>
    </div>
    <span class="badge apr-assess" :class="toneClass(review.assessment_tone)">{{ review.assessment }}</span>
  </header>
  <p class="apr-narrative">{{ review.narrative }}</p>
  <div class="apr-kpis">
    <article class="apr-kpi hero"><small>Appraised value</small><b>{{ metric(review.value.appraised) }}</b><span>Extracted from the appraisal</span></article>
    <article class="apr-kpi"><small>Supported As-Is</small><b>{{ metric(review.value.supported) }}</b><span>From appraisal comps</span></article>
    <article class="apr-kpi"><small>Value variance</small><b>{{ review.value.variance_percent || na }}</b><span>Supported vs appraised</span></article>
    <article class="apr-kpi"><small>Condition</small><b>{{ review.condition.rating || nr }}</b><span>As reported</span></article>
  </div>
  <div class="apr-kpis apr-kpis-2">
    <article class="apr-kpi"><small>Low</small><b>{{ metric(review.value.range?.low) }}</b></article>
    <article class="apr-kpi"><small>Average</small><b>{{ metric(review.value.range?.average) }}</b></article>
    <article class="apr-kpi"><small>High</small><b>{{ metric(review.value.range?.high) }}</b></article>
    <article class="apr-kpi"><small>Gross rental return</small><b>{{ review.rental.gross_return?.display || na }}</b></article>
  </div>
  <p class="micro">{{ review.value.supported_basis }}</p>

  <div class="apr-grid">
    <article class="ws-card">
      <h4>Property and condition</h4>
      <dl class="apr-dl">
        <div><dt>Address</dt><dd>{{ review.property.address || nr }}</dd></div>
        <div><dt>Type / units</dt><dd>{{ review.property.property_type || nr }} · {{ review.property.units || nr }}</dd></div>
        <div><dt>GLA / year</dt><dd>{{ review.property.gla || nr }} · {{ review.property.year_built || nr }}</dd></div>
        <div><dt>ADU</dt><dd>{{ review.property.adu || nr }}</dd></div>
        <div><dt>Condition</dt><dd>{{ review.condition.rating || nr }}</dd></div>
        <div><dt>Quality</dt><dd>{{ review.condition.quality || nr }}</dd></div>
      </dl>
    </article>
    <article class="ws-card">
      <h4>Rental / DSCR context</h4>
      <dl class="apr-dl">
        <div><dt>Monthly rent</dt><dd>{{ metric(review.rental.monthly_rent) }}</dd></div>
        <div><dt>Annualized rent</dt><dd>{{ metric(review.rental.annualized_rent) }}</dd></div>
        <div><dt>Gross return</dt><dd>{{ review.rental.gross_return?.display || na }}</dd></div>
        <div><dt>Market / qualifying DSCR</dt><dd>{{ review.calculation.market_dscr || na }} / {{ review.calculation.qualifying_dscr || na }}</dd></div>
        <div><dt>Marketing time</dt><dd>{{ review.market.marketing_time || nr }}</dd></div>
        <div><dt>Market trend</dt><dd>{{ review.market.market_trend || nr }}</dd></div>
        <div><dt>Inventory</dt><dd>{{ review.market.inventory || nr }}</dd></div>
        <div><dt>% Remodeled</dt><dd>{{ review.market.percent_remodeled || nr }}</dd></div>
      </dl>
      <p class="micro">Rent and neighborhood metrics appear only when the uploaded appraisal reports them.</p>
    </article>
  </div>

  <article class="ws-card spaced">
    <h4>Comparable sales as reported</h4>
    <p class="muted">{{ review.comp_summary.narrative || nr }}</p>
    <div class="apr-table-wrap" v-if="review.comps.length">
      <table class="apr-table">
        <thead><tr><th>Comp</th><th>Address</th><th>Dist</th><th>GLA</th><th>Sale date</th><th>Cond</th><th>Price</th><th>Net adj</th><th>Gross %</th><th>Adjusted</th></tr></thead>
        <tbody>
          <tr v-for="comp in review.comps" :key="comp.id">
            <td>{{ comp.label }}</td><td>{{ comp.address }}</td><td>{{ comp.distance }}</td><td>{{ comp.gla }}</td><td>{{ comp.sale_date }}</td><td>{{ comp.condition }}</td><td>{{ comp.price }}</td><td>{{ comp.net_adjustment }}</td><td>{{ comp.gross_adjustment_percent }}</td><td>{{ comp.adjusted_value }}</td>
          </tr>
        </tbody>
      </table>
    </div>
    <p v-else class="muted">Structured comparable rows were not extracted from this review. Check the original sales comparison grid.</p>
    <p class="micro">Average net adjustment {{ review.adjustments.average_net || na }} · Average gross adjustment {{ review.adjustments.average_gross_percent || na }}</p>
  </article>

  <article class="ws-card spaced" v-if="review.checks.length">
    <h4>Checks at a glance</h4>
    <ul class="apr-checks">
      <li v-for="c in review.checks" :key="c.label"><span>{{ c.label }}</span><span class="badge" :class="toneClass(c.tone)">{{ c.result }}</span></li>
    </ul>
  </article>

  <article class="ws-card spaced">
    <h4>Risk flags</h4>
    <p v-if="!review.flags.length" class="muted">No structured risk flags yet.</p>
    <article v-for="(flag, i) in review.flags" :key="i" class="flag-card" :class="'sev-' + sevClass(flag.severity)">
      <header><strong>{{ flag.title }}</strong><span class="badge" :class="flag.severity === 'high' ? 'red' : 'amber'">{{ flag.severity }}</span></header>
      <p>{{ flag.detail }}</p>
      <p class="micro">{{ flag.action }}</p>
    </article>
  </article>

  <article class="ws-card spaced">
    <h4>Non-QM follow-up</h4>
    <ul><li v-for="(action, i) in review.actions" :key="i">{{ action }}</li></ul>
    <p class="micro">{{ review.disclaimer }}</p>
  </article>
</section>
</template>
