<script setup lang="ts">
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { useAuth } from '../stores/auth'
import { api } from '../api'
import { guideFor, type Guide } from '../customerLanguage'
import { Plus, Search, FileText, Building2, Calculator, FolderOpen, MessageSquare, Info, X } from 'lucide-vue-next'
import FileNotesAudit from '../components/FileNotesAudit.vue'

const PAGE = 10
const auth = useAuth()
const files = ref<any[]>([]), error = ref(''), busy = ref(false), moreBusy = ref(false)
const query = ref(''), searched = ref(''), filter = ref('all'), shown = ref(PAGE)
const page = ref(1), lastPage = ref(1)
const notesOpen = ref(false), notesFile = ref<any>(null), notesActivity = ref<any[]>([]), notesHistory = ref<any[]>([])
const notesBusy = ref(false), notesError = ref(''), notesSuccess = ref(''), note = ref(''), visibility = ref('shared')
const editable = computed(() => ['owner', 'admin', 'underwriter', 'processor'].includes(auth.membership?.role || ''))
const canReview = computed(() => ['owner', 'admin', 'underwriter'].includes(auth.membership?.role || ''))

const active = computed(() => files.value.filter(f => !f.archived_at))
const visible = computed(() => files.value.filter(f => filter.value === 'all' || (filter.value === 'archived' ? !!f.archived_at : !f.archived_at && f.module === filter.value)))
const rows = computed(() => visible.value.slice(0, shown.value))
const hasMorePages = computed(() => page.value < lastPage.value)
const remaining = computed(() => Math.max(visible.value.length - shown.value, 0))
const tabs = computed(() => {
  const n = (m: string) => active.value.filter(f => f.module === m).length
  const archived = files.value.length - active.value.length
  return [
    { id: 'all', label: 'All', count: files.value.length + (hasMorePages.value ? '+' : '') },
    { id: 'bank', label: 'Bank statements', count: n('bank') },
    { id: 'appraisal', label: 'Appraisals', count: n('appraisal') },
    { id: 'dscr', label: 'Rental income', count: n('dscr') },
    { id: 'archived', label: 'Archived', count: archived || '' },
  ]
})

const moduleName = (m: string) => m === 'bank' ? 'Bank statements' : m === 'dscr' ? 'Rental income' : 'Appraisal'
const moduleIcon = (m: string) => m === 'bank' ? FileText : m === 'dscr' ? Calculator : Building2
const subject = (m: string) => m === 'bank' ? 'bank statements' : m === 'dscr' ? 'rental income' : 'the appraisal'
function fileGuide(f: any): Guide {
  return guideFor({ documents: Number(f.document_count || 0), runStatus: f.latest_run_status, hasReport: !!f.has_report, archived: !!f.archived_at, canReview: canReview.value, subject: subject(f.module) })
}
const pill = (f: any) => { const t = fileGuide(f).tone; return t === 'red' ? 'bad' : t === 'amber' ? 'warn' : t === 'teal' ? 'ok' : 'draft' }
function updated(value?: string) {
  if (!value) return ''
  const d = new Date(value), now = new Date()
  const day = (x: Date) => new Date(x.getFullYear(), x.getMonth(), x.getDate()).getTime()
  const gap = Math.round((day(now) - day(d)) / 86400000)
  if (gap === 0) return 'Today, ' + d.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' })
  if (gap === 1) return 'Yesterday'
  return d.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' })
}

let seq = 0
async function load() {
  const my = ++seq
  try {
    busy.value = true; error.value = ''
    const r = await api('/api/files?organization_id=' + auth.orgId + '&q=' + encodeURIComponent(query.value))
    if (my !== seq) return
    files.value = r.data || []
    page.value = Number(r.current_page || 1); lastPage.value = Number(r.last_page || 1)
    searched.value = query.value.trim()
    shown.value = PAGE
  } catch (e: any) { if (my === seq) error.value = e.message } finally { if (my === seq) busy.value = false }
}
async function showMore() {
  if (remaining.value > 0) { shown.value += PAGE; return }
  if (!hasMorePages.value || moreBusy.value) return
  try {
    moreBusy.value = true
    const r = await api('/api/files?organization_id=' + auth.orgId + '&q=' + encodeURIComponent(searched.value) + '&page=' + (page.value + 1))
    files.value = files.value.concat(r.data || [])
    page.value = Number(r.current_page || page.value + 1); lastPage.value = Number(r.last_page || lastPage.value)
    shown.value += PAGE
  } catch (e: any) { error.value = e.message } finally { moreBusy.value = false }
}
function clearSearch() { query.value = ''; filter.value = 'all'; load() }
function closeNotes() {
  notesOpen.value = false
  notesFile.value = null
  notesActivity.value = []
  notesHistory.value = []
  notesError.value = ''
  notesSuccess.value = ''
  note.value = ''
  visibility.value = 'shared'
}
async function openNotes(file: any, ev?: Event) {
  ev?.preventDefault()
  ev?.stopPropagation()
  notesOpen.value = true
  notesFile.value = { id: file.id, name: file.name, notes: [], permissions: {} }
  notesActivity.value = []
  notesHistory.value = []
  notesError.value = ''
  notesSuccess.value = ''
  note.value = ''
  visibility.value = 'shared'
  notesBusy.value = true
  try {
    const result = await api('/api/files/' + file.id)
    const [events, reviews] = await Promise.all([
      api('/api/files/' + file.id + '/activity'),
      result.permissions?.review ? api('/api/files/' + file.id + '/review-history') : Promise.resolve([]),
    ])
    notesFile.value = result
    notesActivity.value = events
    notesHistory.value = reviews
  } catch (e: any) {
    notesError.value = e.message
  } finally {
    notesBusy.value = false
  }
}
async function saveNote() {
  if (!notesFile.value) return
  notesBusy.value = true
  notesError.value = ''
  notesSuccess.value = ''
  try {
    await api('/api/files/' + notesFile.value.id + '/notes', 'POST', {
      body: note.value,
      visibility: notesFile.value.permissions?.review ? visibility.value : 'shared',
    })
    notesSuccess.value = 'Shared file note added.'
    note.value = ''
    const result = await api('/api/files/' + notesFile.value.id)
    notesFile.value = result
    notesActivity.value = await api('/api/files/' + notesFile.value.id + '/activity')
    if (result.permissions?.review) notesHistory.value = await api('/api/files/' + notesFile.value.id + '/review-history')
  } catch (e: any) {
    notesError.value = e.message
  } finally {
    notesBusy.value = false
  }
}
let timer: ReturnType<typeof setTimeout> | undefined
watch(query, () => { clearTimeout(timer); timer = setTimeout(() => { if (query.value.trim() !== searched.value) load() }, 350) })
watch(filter, () => { shown.value = PAGE })
onMounted(load)
onBeforeUnmount(() => clearTimeout(timer))
</script>

<template>
<section class="lf-page">
  <div class="lf-head">
    <h1>Loan files</h1>
    <div class="lf-tools">
      <form class="lf-search" data-tour="file-search" role="search" @submit.prevent="load">
        <Search :size="17" aria-hidden="true" />
        <input aria-label="Search loan files" v-model="query" placeholder="Search by file name" autocomplete="off" />
        <button v-if="query" type="button" class="lf-clear" aria-label="Clear search" @click="clearSearch"><X :size="15" aria-hidden="true" /></button>
      </form>
      <RouterLink v-if="editable" class="lf-new" to="/files/create"><Plus :size="17" aria-hidden="true" /><span>New loan file</span></RouterLink>
    </div>
  </div>

  <div class="lf-tabs" data-tour="file-tabs" role="tablist" aria-label="Filter loan files">
    <button v-for="t in tabs" :key="t.id" type="button" role="tab" :aria-selected="filter === t.id" :class="{ on: filter === t.id, dim: t.id === 'archived' && filter !== 'archived' }" @click="filter = t.id">{{ t.label }}<b v-if="t.count !== ''">{{ t.count }}</b></button>
  </div>

  <p class="alert error" role="alert" v-if="error">{{ error }}</p>

  <div class="lf-list" data-tour="file-table">
    <div v-if="rows.length" class="lf-cols" aria-hidden="true"><span>Loan file</span><span>Type</span><span>Status</span><span>Updated</span><span>Actions</span></div>
    <ul v-if="rows.length" class="lf-rows">
      <li v-for="(file, index) in rows" :key="file.id" class="lf-item">
        <RouterLink :to="'/files/' + file.id" class="lf-row file-link">
          <span class="lf-main"><span class="lf-name"><span class="lf-n">{{ file.name }}</span><span v-if="file.is_demo" class="lf-tag">Practice</span></span><span class="lf-sub">{{ file.borrower?.name }}<template v-if="file.reference"> · {{ file.reference }}</template></span></span>
          <span class="lf-type"><component :is="moduleIcon(file.module)" :size="17" aria-hidden="true" />{{ moduleName(file.module) }}</span>
          <span class="lf-stat"><span class="lf-pill" :class="pill(file)">{{ fileGuide(file).badge }}</span></span>
          <span class="lf-date">{{ updated(file.updated_at) }}</span>
        </RouterLink>
        <button type="button" class="lf-action" :data-tour="index === 0 ? 'file-notes' : undefined" title="Notes & audit history" aria-label="Notes & audit history" @click.stop.prevent="openNotes(file, $event)">
          <MessageSquare :size="18" aria-hidden="true" />
        </button>
      </li>
    </ul>
    <div v-if="rows.length && (remaining > 0 || hasMorePages)" class="lf-more">
      <span>Showing {{ rows.length }} of {{ visible.length }}{{ hasMorePages ? '+' : '' }}</span>
      <button type="button" :disabled="moreBusy" @click="showMore">{{ remaining > 0 ? 'Show ' + Math.min(remaining, PAGE) + ' more' : 'Show more' }}</button>
    </div>

    <div class="lf-empty" v-if="!busy && !files.length && searched" role="status">
      <Search :size="34" aria-hidden="true" />
      <h3>No files match “{{ searched }}”</h3>
      <p>Check the spelling, or try part of the file name.</p>
      <button type="button" @click="clearSearch">Clear search</button>
    </div>
    <div class="lf-empty" v-else-if="!busy && !files.length" role="status">
      <FolderOpen :size="34" aria-hidden="true" />
      <h3>Create your first loan file</h3>
      <p>Name the file and the borrower. The next step on that page is <strong>Upload bank statements</strong>.</p>
      <RouterLink v-if="editable" class="lf-new" to="/files/create"><Plus :size="17" aria-hidden="true" /><span>New loan file</span></RouterLink>
    </div>
    <div class="lf-empty" v-else-if="!busy && !visible.length" role="status">
      <FolderOpen :size="34" aria-hidden="true" />
      <h3>Nothing in this view</h3>
      <p>Try another filter{{ searched ? ' or clear the search' : '' }}.</p>
      <button type="button" @click="clearSearch">Show all files</button>
    </div>
    <p v-if="busy && !files.length" class="lf-empty" role="status">Loading files…</p>
  </div>

  <p class="lf-note"><Info :size="15" aria-hidden="true" />A person reviews every file. The tool only flags potential issues. It does not approve or decline a loan.</p>

  <div v-if="notesOpen" class="modal-backdrop" @click.self="closeNotes">
    <section class="modal notes-modal" v-focus-trap="closeNotes" role="dialog" aria-modal="true" aria-labelledby="notes-audit-title">
      <div class="section-heading">
        <h2 id="notes-audit-title">Shared file notes and audit history</h2>
        <button type="button" @click="closeNotes">Close</button>
      </div>
      <p v-if="notesFile?.name" class="muted notes-file-name">{{ notesFile.name }}</p>
      <p v-if="notesBusy && !notesFile?.notes?.length" role="status">Loading notes…</p>
      <FileNotesAudit v-if="notesFile" :file="notesFile" :activity="notesActivity" :history="notesHistory" :note="note" :visibility="visibility" :busy="notesBusy" :error="notesError" :success="notesSuccess" @update:note="note = $event" @update:visibility="visibility = $event" @save="saveNote" />
    </section>
  </div>
</section>
</template>
