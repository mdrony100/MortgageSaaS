<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import { useAuth } from '../stores/auth'
import { api } from '../api'
import { explainStatus } from '../customerLanguage'
import { FileText, Flag, FolderOpen, Hourglass, ListChecks, CircleCheck, Upload, Plus, ArrowRight } from 'lucide-vue-next'

const auth = useAuth()
const data = ref<any>(null)
const error = ref('')
const busy = ref(true)

function day(value?: string) {
  return value ? new Date(value).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }) : ''
}
function when(value?: string) {
  return value ? new Date(value).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' }) : ''
}
function tone(code?: string) {
  const t = explainStatus(code).tone
  return t === 'red' ? 'coral' : t === 'amber' ? 'amber' : t === 'teal' ? 'green' : 'grey'
}

async function load() {
  busy.value = true
  error.value = ''
  try { data.value = await api('/api/organizations/' + auth.orgId + '/overview') }
  catch (e: any) { error.value = e.message }
  finally { busy.value = false }
}
onMounted(load)
</script>

<template>
<section class="dash-page">
  <div class="dash-head">
    <span class="eyebrow">Dashboard</span>
    <h1>{{ data?.organization?.name || 'Workspace' }}</h1>
  </div>
  <p v-if="error" class="alert error" role="alert">{{ error }}</p>
  <p v-if="busy" class="empty-state" role="status">Loading the workspace…</p>
  <template v-else-if="data">
    <div class="dash-stats" data-tour="stats">
      <article class="dash-stat"><span class="dash-ico ico-teal"><FolderOpen :size="18" aria-hidden="true"/></span><strong>{{ data.stats.loan_files }}</strong><span class="dash-label">Loan files</span></article>
      <article class="dash-stat"><span class="dash-ico ico-amber"><ListChecks :size="18" aria-hidden="true"/></span><strong>{{ data.stats.needing_review }}</strong><span class="dash-label">Needing review</span></article>
      <article class="dash-stat"><span class="dash-ico ico-blue"><Hourglass :size="18" aria-hidden="true"/></span><strong>{{ data.stats.in_progress }}</strong><span class="dash-label">In progress</span></article>
      <article class="dash-stat"><span class="dash-ico ico-green"><CircleCheck :size="18" aria-hidden="true"/></span><strong>{{ data.stats.completed }}</strong><span class="dash-label">Completed</span></article>
      <article class="dash-stat"><span class="dash-ico ico-slate"><FileText :size="18" aria-hidden="true"/></span><strong>{{ data.stats.documents }}</strong><span class="dash-label">Documents</span></article>
      <article class="dash-stat"><span class="dash-ico ico-coral"><Flag :size="18" aria-hidden="true"/></span><strong>{{ data.stats.flags }}</strong><span class="dash-label">Flags raised</span></article>
    </div>
    <p class="dash-chips" aria-label="Files by type">
      <span class="dash-chip">Bank statements <b>{{ data.modules.bank }}</b></span>
      <span class="dash-chip">Appraisals <b>{{ data.modules.appraisal }}</b></span>
      <span class="dash-chip">Rental income <b>{{ data.modules.dscr }}</b></span>
      <span v-if="data.stats.archived" class="dash-chip">Archived <b>{{ data.stats.archived }}</b></span>
    </p>

    <div v-if="data.can_create || data.can_upload" class="dash-cta" data-tour="actions">
      <RouterLink v-if="data.can_create" class="dash-action dash-action-primary" to="/files/create" data-tour="new-file">
        <span class="dash-action-ico"><Plus :size="22" aria-hidden="true"/></span>
        <span class="dash-action-copy"><strong>New loan file</strong><small>Start a file for a borrower</small></span>
        <ArrowRight :size="18" aria-hidden="true"/>
      </RouterLink>
      <RouterLink v-if="data.can_upload" class="dash-action" :to="data.upload_file_id ? '/files/' + data.upload_file_id : '/files'" data-tour="upload">
        <span class="dash-action-ico"><Upload :size="22" aria-hidden="true"/></span>
        <span class="dash-action-copy"><strong>Upload</strong><small>Add statements or an appraisal</small></span>
        <ArrowRight :size="18" aria-hidden="true"/>
      </RouterLink>
    </div>

    <div data-tour="recent">
      <div class="dash-tables">
        <section class="dash-card">
          <h2>Latest appraisal documents</h2>
          <table v-if="data.appraisals.length" class="dash-table">
            <colgroup><col><col><col class="dash-col-status"></colgroup>
            <thead><tr><th>Document</th><th>Loan file</th><th class="dash-status-col">Status</th></tr></thead>
            <tbody>
              <tr v-for="doc in data.appraisals" :key="doc.id">
                <td data-label="Document"><span class="dash-name">{{ doc.name || doc.title }}</span><small>{{ day(doc.created_at) }}</small></td>
                <td data-label="Loan file"><RouterLink :to="'/files/' + doc.loan_file_id">{{ doc.loan_file }}</RouterLink><small>{{ doc.borrower }}</small></td>
                <td class="dash-status-col" data-label="Status"><span class="dash-pill" :class="tone(doc.status)" :title="explainStatus(doc.status).help">{{ explainStatus(doc.status).label }}</span></td>
              </tr>
            </tbody>
          </table>
          <p v-else class="muted">No appraisal uploads on the files you can open.</p>
        </section>
        <section class="dash-card">
          <h2>Recent bank statements</h2>
          <table v-if="data.statements.length" class="dash-table">
            <colgroup><col><col><col class="dash-col-status"></colgroup>
            <thead><tr><th>Document</th><th>Loan file</th><th class="dash-status-col">Status</th></tr></thead>
            <tbody>
              <tr v-for="doc in data.statements" :key="doc.id">
                <td data-label="Document"><span class="dash-name">{{ doc.name || doc.title }}</span><small>{{ day(doc.created_at) }}</small></td>
                <td data-label="Loan file"><RouterLink :to="'/files/' + doc.loan_file_id">{{ doc.loan_file }}</RouterLink><small>{{ doc.borrower }}</small></td>
                <td class="dash-status-col" data-label="Status"><span class="dash-pill" :class="tone(doc.status)" :title="explainStatus(doc.status).help">{{ explainStatus(doc.status).label }}</span></td>
              </tr>
            </tbody>
          </table>
          <p v-else class="muted">No bank statement uploads on the files you can open.</p>
        </section>
      </div>
      <section class="dash-card dash-activity">
        <div class="dash-card-head"><h2>Recent activity</h2><RouterLink to="/files">All loan files</RouterLink></div>
        <ul v-if="data.activity.length" class="dash-feed">
          <li v-for="item in data.activity" :key="item.id">
            <strong>{{ item.label }}</strong>
            <small><RouterLink v-if="item.loan_file_id" :to="'/files/' + item.loan_file_id">{{ item.loan_file }}</RouterLink><template v-else>{{ item.loan_file }}</template> · {{ when(item.created_at) }}</small>
          </li>
        </ul>
        <p v-else class="muted">Nothing has been recorded on the files you can open yet.</p>
      </section>
    </div>
  </template>
</section>
</template>
