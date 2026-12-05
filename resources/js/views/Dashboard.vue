<script setup lang="ts">
import { ref, onMounted, computed } from 'vue'
import { useRouter } from 'vue-router'
import { useAuth } from '../stores/auth'
import { api } from '../api'
import NextStep from '../components/NextStep.vue'
import { guideFor, type Guide } from '../customerLanguage'
import { Plus, Search, ArrowUpRight, FileText, Building2, Calculator, FolderOpen, ListChecks, Hourglass } from 'lucide-vue-next'
const auth = useAuth(), router = useRouter(), files = ref<any[]>([]), error = ref(''), busy = ref(false), query = ref(''), filter = ref('all')
const editable = computed(() => ['owner', 'admin', 'underwriter', 'processor'].includes(auth.membership?.role || ''))
const canReview = computed(() => ['owner', 'admin', 'underwriter'].includes(auth.membership?.role || ''))
const visible = computed(() => files.value.filter(f => filter.value === 'all' || (filter.value === 'archived' ? !!f.archived_at : !f.archived_at && f.module === filter.value)))
const moduleName = (m: string) => m === 'bank' ? 'Bank statements' : m === 'dscr' ? 'Rental income' : 'Appraisal'
const subject = (m: string) => m === 'bank' ? 'bank statements' : m === 'dscr' ? 'rental income' : 'the appraisal'
function fileGuide(f: any): Guide {
  return guideFor({ documents: Number(f.document_count || 0), runStatus: f.latest_run_status, hasReport: !!f.has_report, archived: !!f.archived_at, canReview: canReview.value, subject: subject(f.module) })
}
const rank: Record<string, number> = { upload: 0, details: 1, start: 2, retry: 3, replace: 3, admin: 3, review: 4, wait: 5, export: 6, none: 7, create: 8 }
const attention = computed(() => files.value.filter(f => !f.archived_at).map(f => ({ f, g: fileGuide(f) })).sort((a, b) => rank[a.g.cta] - rank[b.g.cta] || String(a.f.name).localeCompare(String(b.f.name)))[0])
const hero = computed<Guide>(() => attention.value?.g || { step: 1, badge: 'Ready to upload', tone: '', title: 'Create your first loan file', body: 'Name the file and the borrower. The next step on that page is Upload bank statements.', hint: 'Create a loan file', waiting: false, action: 'Create your first loan file', cta: 'create' })
async function load() { try { busy.value = true; files.value = (await api('/api/files?organization_id=' + auth.orgId + '&q=' + encodeURIComponent(query.value))).data } catch (e: any) { error.value = e.message } finally { busy.value = false } }
onMounted(load)
function heroAct() { if (!attention.value || hero.value.cta === 'create') { router.push('/files/create'); return } router.push('/files/' + attention.value.f.id) }
</script>
<template>
<section>
<div class="page-heading"><div><span class="eyebrow">Loan files</span><h1>{{ files.length ? 'Your loan files' : 'Start with one loan file' }}</h1><p class="muted">Each file is one borrower. Upload statements, review what was flagged, then export a report.</p></div><RouterLink v-if="editable" class="button primary" to="/files/create"><Plus :size="18" />New loan file</RouterLink></div>
<NextStep :guide="hero" @act="heroAct" />
<p v-if="attention" class="micro">This is for <RouterLink :to="'/files/' + attention.f.id">{{ attention.f.name }}</RouterLink>.</p>
<div class="notice"><span class="badge teal">A person decides</span><div><strong>The tool only flags potential issues.</strong><p>It does not approve or decline a loan, and it does not decide that something is fraud.</p></div></div>
<div class="stat-grid"><article class="stat"><FolderOpen :size="18" aria-hidden="true"/><div><span>Loan files you can open</span><strong>{{ files.filter(f => !f.archived_at).length }}</strong><small>Only files shared with you</small></div></article><article class="stat"><ListChecks :size="18" aria-hidden="true"/><div><span>Needs you</span><strong>{{ files.filter(f => !f.archived_at && ['upload','details','start','retry','replace','admin','review'].includes(fileGuide(f).cta)).length }}</strong><small>Upload, start, or review</small></div></article><article class="stat"><Hourglass :size="18" aria-hidden="true"/><div><span>In progress</span><strong>{{ files.filter(f => fileGuide(f).waiting).length }}</strong><small>You can leave and come back</small></div></article></div>
<div class="module-grid"><article v-for="m in [{id:'bank',name:'Bank statements',icon:FileText,text:'Deposits, transfers, and NSF items over 12 or 24 months.'},{id:'appraisal',name:'Appraisal',icon:Building2,text:'The property report, photos, and items to check.'},{id:'dscr',name:'Rental income',icon:Calculator,text:'Rent divided by the monthly payment (DSCR).'}]" :key="m.id" class="module-card"><component :is="m.icon" :size="25" /><h3>{{ m.name }}</h3><p>{{ m.text }}</p><button class="text-button" @click="filter = m.id">Show these files <ArrowUpRight :size="16" /></button></article></div>
<div class="section-heading"><h2>All files</h2><form class="search" data-tour="file-search" @submit.prevent="load"><Search :size="17" /><input aria-label="Search loan files" v-model="query" placeholder="Search by file name" /><button>Search</button></form></div>
<div class="tabs" data-tour="file-tabs" role="tablist" aria-label="Filter loan files"><button v-for="[id,label] in [['all','All files'],['bank','Bank statements'],['appraisal','Appraisals'],['dscr','Rental income'],['archived','Archived']]" :key="id" role="tab" :aria-selected="filter === id" :class="{ active: filter === id }" @click="filter = id">{{ label }}</button></div>
<p class="alert error" role="alert" v-if="error">{{ error }}</p>
<div class="table-wrap" data-tour="file-table"><table><thead><tr><th>Loan file</th><th>What it reviews</th><th>Where you are</th><th>Kind of file</th><th><span class="sr-only">Open</span></th></tr></thead><tbody><tr v-for="file in visible" :key="file.id"><td><RouterLink :to="'/files/' + file.id" class="file-link">{{ file.name }}</RouterLink><small>{{ file.borrower?.name }}<template v-if="file.reference"> · {{ file.reference }}</template></small></td><td>{{ moduleName(file.module) }}</td><td><span class="badge" :class="fileGuide(file).tone">{{ fileGuide(file).badge }}</span></td><td><span :class="['badge', file.is_demo ? 'amber' : 'teal']">{{ file.is_demo ? 'Practice file' : 'Your documents' }}</span></td><td><RouterLink class="button" :to="'/files/' + file.id">Open</RouterLink></td></tr></tbody></table>
<div class="empty-state" v-if="!busy && !files.length"><FolderOpen :size="40" /><h3>Create your first loan file</h3><p>Name the file and the borrower. The next step on that page is <strong>Upload bank statements</strong>.</p></div>
<div class="empty-state" v-else-if="!busy && !visible.length"><FolderOpen :size="40" /><h3>Nothing in this view</h3><p>Try another filter, or create a loan file.</p></div>
<p v-if="busy" class="empty-state" role="status">Loading files…</p>
</div>
</section>
</template>
