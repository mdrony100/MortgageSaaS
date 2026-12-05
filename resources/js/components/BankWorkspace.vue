<script setup lang="ts">
import { ref,computed,onMounted,onBeforeUnmount,watch } from 'vue';
import {api} from '../api';import DataPanel from './DataPanel.vue';import DocumentViewer from './DocumentViewer.vue';import StatusBadge from './StatusBadge.vue';import HelpNote from './HelpNote.vue';import {UploadCloud,ShieldCheck,FileText,Eye,ArrowRight,Check,Loader2,RefreshCw,Play,Download,MessageSquare} from 'lucide-vue-next';import AdvancedModal from './AdvancedModal.vue';import ScanTable from './ScanTable.vue';import IssueReview from './IssueReview.vue';import GuidedSteps from './GuidedSteps.vue';import Fold from './Fold.vue';import HowItWorks from './HowItWorks.vue';import FieldTip from './FieldTip.vue';import {bankTabLabel,explainIntegrity,explainStatus,flowFor,guideFor,helpText,readingProgress,reviewIssues,smoothScroll} from '../customerLanguage';
const props=defineProps<{file:any;step?:number}>();const emit=defineEmits(['refresh','guide','step']);
const state=ref<any>({}),error=ref(''),notice=ref(''),busy=ref(false),tab=ref('integrity'),runId=ref(''),source=ref<any>(),upload=ref<File>(),fictional=ref(false),selectedVersions=ref<number[]>([]),selectedAccounts=ref<string[]>([]),selectedTx=ref<number[]>([]),query=ref(''),filter=ref(''),category=ref('unresolved'),include=ref('policy'),reason=ref('source_verified'),notes=ref(''),ruleId=ref(''),workflow=ref('business'),months=ref(12),endMonth=ref(new Date().toISOString().slice(0,7)),ownership=ref(''),remaining=ref(''),accountA=ref(''),accountB=ref(''),condition=ref(''),explanation=ref(''),publicExplanation=ref(''),messageKind=ref('explanation'),preview=ref<any>(),ruleName=ref(''),ruleStatus=ref('draft'),ruleJson=ref(''),loanReady=ref(false),dragging=ref(false);
const internal=computed(()=>props.file.permissions.review),root=computed(()=>'/api/files/'+props.file.id+'/bank'),runRoot=computed(()=>root.value+'/runs/'+state.value.run?.id),versions=computed(()=>props.file.documents.filter((d:any)=>d.category!=='fixture').flatMap((d:any)=>d.versions)),tx=computed(()=>state.value.transactions?.filter((t:any)=>(!filter.value||t.current_category===filter.value)&&(!query.value||(t.data.description+' '+t.posting_date+' '+t.id).toLowerCase().includes(query.value.toLowerCase())))||[]),latest=computed(()=>state.value.calculations?.at(-1)),sourceVersion=computed(()=>versions.value.find((v:any)=>v.id===source.value?.document_version_id)),reviewTabs=computed(()=>internal.value?['coverage','transactions','transfers','income','nsf','sustainability','integrity','conditions','history']:['conditions']);
const baseGuide=computed(()=>guideFor({documents:versions.value.length,runStatus:state.value.run?.status||null,hasReport:!!state.value.reports?.length,canReview:internal.value,subject:'bank statements',failure:state.value.run?.error_code}));
const guide=computed(()=>{let g=baseGuide.value;if(g.cta==='details'&&loanReady.value)g={...g,step:2,badge:'Ready to start',tone:'amber',title:'Start processing',body:'Uploading only stores the file. Nothing is read until you start processing.',hint:'Start processing when the loan details look right.',waiting:false,action:'Start processing',cta:'start'};const findings=state.value.findings||[];const open=findings.filter((f:any)=>!['reviewed','resolved','rejected'].includes(f.status)).length;if(g.cta==='review'&&internal.value&&open>0){const noun=open===1?'item':'items';g={...g,title:`Review ${open} flagged ${noun}`,action:`Review ${open} flagged ${noun}`,body:'Work through each flagged item. A person decides what it means. Nothing is approved or declined automatically.'}}if(g.waiting){const total=versions.value.length;const done=(state.value.statements||[]).length;g={...g,body:readingProgress(Math.min(done,total||done),total||done)}}return g});
watch(guide,(g)=>emit('guide',g),{immediate:true});
const openSection=ref(props.step||0),advancedOpen=ref(false),running=computed(()=>['Queued','Validating','Extracting','Reconciling','Analyzing'].includes(state.value.run?.status||''));
const loanSummary=computed(()=>{const o=state.value.run?.options||{};const w=o.workflow||workflow.value,m=o.months||months.value,e=o.end_month||endMonth.value;return `${w==='business'?'Business':'Personal'} · ${m} months · ending ${e}`});
const findingSummary=computed(()=>{const findings=state.value.findings||[];if(!findings.length)return 'No flagged items yet';const done=findings.filter((f:any)=>['reviewed','resolved','rejected'].includes(f.status)).length;return `${done} of ${findings.length} reviewed`});
const steps=computed(()=>flowFor(guide.value,{documents:versions.value.length,loanSummary:loanSummary.value,processingSummary:state.value.run&&state.value.inputs_fresh===false?'Newer documents were uploaded after this run. Old issued reports are unchanged.':(state.value.run?explainStatus(state.value.run.status).label:'Not started'),findingSummary:findingSummary.value,exportSummary:state.value.reports?.length?'Report ready':'Export when processing finishes',reviewReady:(state.value.findings||[]).length>0,unlock:internal.value?[]:[3]}));
const issues=computed(()=>internal.value?reviewIssues(state.value.findings||[]):[]);
const doneCount=computed(()=>(state.value.findings||[]).filter((f:any)=>['reviewed','resolved','rejected'].includes(f.status)).length);
const closedStatuses=['reviewed','resolved','rejected'];
function isClosed(f:any){return closedStatuses.includes(f.status)}
const openCount=computed(()=>(state.value.findings||[]).filter((f:any)=>!isClosed(f)).length);
const reviewedPct=computed(()=>{const n=(state.value.findings||[]).length;return n?Math.round(doneCount.value/n*100):0});
function sevClass(f:any){if(isClosed(f))return 'ok';const v=String(f.data?.severity||f.severity||'').toLowerCase();if(['high','critical','severe'].includes(v))return 'high';if(['low','info','informational','minor'].includes(v))return 'low';return 'medium'}
function findingTitle(f:any){const raw=String(f.data?.title||f.data?.code||f.data?.category||'Flagged item');return raw.includes(' ')?raw:raw.replaceAll('_',' ').replace(/^./,(c:string)=>c.toUpperCase())}
function fileSize(bytes:number){if(!bytes&&bytes!==0)return '';if(bytes<1024)return bytes+' B';if(bytes<1048576)return (bytes/1024).toFixed(0)+' KB';return (bytes/1048576).toFixed(1)+' MB'}
function viewOriginal(id:number,page=1){source.value={document_version_id:id,page};openSection.value=3}
const stages=['Check files','Read statements','Compare','Ready'];
const stageIndex=computed(()=>{const st=state.value.run?.status||'';if(!st)return -1;if(['Queued','Validating'].includes(st))return 0;if(st==='Extracting')return 1;if(['Reconciling','Analyzing'].includes(st))return 2;if(['Completed','PartiallyCompleted','NeedsReview'].includes(st))return 4;return -2});
function stageState(i:number){const k=stageIndex.value;if(k===-2)return i===0?'done':'';if(k<0)return '';if(i<k||k===4)return 'done';if(i===k)return 'run';return ''}
function stageNote(i:number){const st=stageState(i);if(st==='done')return 'Done';if(st==='run')return i===1?`${readDone.value} of ${versions.value.length}`:'Working';return i===0&&stageIndex.value===-1?'Next':'Waiting'}
const readDone=computed(()=>Math.min((state.value.statements||[]).length,versions.value.length));
const readPct=computed(()=>versions.value.length?Math.round(readDone.value/versions.value.length*100):0);
function retry(){if(state.value.run)act(()=>api(runRoot.value+'/control/retry','POST'),'Pinned run retry requested.')}
const selectedStep=computed(()=>openSection.value||guide.value.step||1);watch(selectedStep,(v)=>emit('step',v));watch(()=>props.step,(v)=>{if(v&&v!==openSection.value)openSection.value=v});let autoOpened=false;const detailOpen=ref(false);
watch(()=>state.value,()=>{if(autoOpened||!Object.keys(state.value).length)return;autoOpened=true;if(!props.step)openSection.value=guide.value.step;const o=state.value.run?.options;if(o){if(o.workflow)workflow.value=o.workflow;if(o.months)months.value=Number(o.months);if(o.end_month)endMonth.value=o.end_month}});
function confirmLoan(){loanReady.value=true;openSection.value=2}
function onDrop(event:DragEvent){dragging.value=false;const file=event.dataTransfer?.files?.[0];if(!file)return;upload.value=file;addDocument()}
// Per-item feedback lives outside the polled findings list so a refresh cannot wipe it.
const flagMsg=ref<Record<number,{ok?:string,err?:string}>>({});
async function quickFinding(f:any,status:string,note=''){f.nextStatus=status;flagMsg.value={...flagMsg.value,[f.id]:{}};busy.value=true;try{const r:any=await api(runRoot.value+'/findings/'+f.id,'POST',{status,reason_code:reason.value==='other'&&!note.trim()?'review_complete':reason.value,notes:note,...(f.assigneeInput?{assignee:Number(f.assigneeInput)}:{})});const msg=r?.message&&r.message!=='Finding history preserved'?r.message:(status==='rejected'?'Dismissed':'Accepted');flagMsg.value={...flagMsg.value,[f.id]:{ok:msg}};f.addingNote=false;await load();notice.value=msg}catch(e:any){flagMsg.value={...flagMsg.value,[f.id]:{err:e.message||'Could not save this decision. Try again.'}}}finally{busy.value=false}}
let poll:ReturnType<typeof setInterval>;
async function load(){try{const prior=state.value.run?.status;state.value=await api(root.value+(runId.value?'?run_id='+encodeURIComponent(runId.value):''));if(state.value.run)runId.value=state.value.run.id;if(['Queued','Validating','Extracting','Reconciling','Analyzing'].includes(prior)&&['Completed','PartiallyCompleted','NeedsReview','Failed'].includes(state.value.run?.status))emit('refresh');for(const statement of state.value.statements||[])statement.edit={};if(!selectedVersions.value.length)selectedVersions.value=props.file.documents.filter((d:any)=>d.category!=='fixture').map((d:any)=>d.versions.at(-1)?.id).filter(Boolean);}catch(e:any){error.value=e.message;if([403,404].includes(e.status)){state.value={};source.value=null;emit('refresh')}}}
async function act(fn:()=>Promise<any>,text:string){error.value='';busy.value=true;try{const r=await fn();notice.value=text;await load();return r}catch(e:any){error.value=e.message}finally{busy.value=false}}
onMounted(async()=>{if(!internal.value)tab.value='conditions';await load();poll=setInterval(()=>{if(['Queued','Validating','Extracting','Reconciling','Analyzing'].includes(state.value.run?.status))load()},3000)});onBeforeUnmount(()=>clearInterval(poll));
async function addDocument(){if(!upload.value)return;const fd=new FormData;fd.append('file',upload.value);fd.append('fictional_sample',fictional.value?'1':'0');await act(()=>api('/api/files/'+props.file.id+'/documents','POST',fd),'Original preserved in quarantine. New inputs never rewrite old reports.');emit('refresh')}
async function start(){const r=await act(()=>api(root.value+'/runs','POST',{idempotency_key:crypto.randomUUID(),document_version_ids:selectedVersions.value,rule_id:ruleId.value?Number(ruleId.value):null,workflow:workflow.value,months:months.value,end_month:endMonth.value,...(ownership.value?{ownership_percent:ownership.value}:{}),...(remaining.value?{remaining_percent:remaining.value}:{})}),'Pinned analysis queued. Provider/scanner failures will be explicit.');if(r){runId.value=r.run_id;await load()}}
function calcChoices(){return {account_keys:selectedAccounts.value,...(ownership.value?{ownership_percent:ownership.value}:{}),...(remaining.value?{remaining_percent:remaining.value}:{})}}
async function calculate(isPreview=false,pending=false){const r=await act(()=>api(runRoot.value+'/calculate','POST',{...calcChoices(),reason_code:reason.value,notes:notes.value,preview:isPreview,...(pending?{preview_transactions:selectedTx.value.map(id=>({id,category:category.value,include:include.value==='policy'?null:include.value==='yes'}))}:{})}),isPreview?'Impact preview only; no snapshot or decision saved.':'New immutable calculation snapshot saved.');if(isPreview&&r)preview.value=r}
async function reviewTx(){await act(()=>api(runRoot.value+'/reviews','POST',{kind:'transaction',transaction_ids:selectedTx.value,category:category.value,include:include.value==='policy'?null:include.value==='yes',reason_code:reason.value,notes:notes.value}),'Review recorded; original extraction/suggestions retained. Recalculate income.');selectedTx.value=[]}
async function correctTx(t:any){const correction:any={};for(const [local,field] of [['correctDate','posting_date'],['correctCredit','credit'],['correctDebit','debit'],['correctBalance','running_balance']])if(t[local]!==undefined)correction[field]=t[local]===''?null:t[local];if(!Object.keys(correction).length){error.value='Enter at least one source correction.';return}await act(()=>api(runRoot.value+'/reviews','POST',{kind:'transaction',transaction_ids:[t.id],category:t.current_category,include:t.include,correction,reason_code:'extraction_correction',notes:notes.value}),'Correction saved separately from immutable extraction; reconcile and recalculate.')}
const statementFields=['institution','holder','masked_account','currency','period_start','period_end','opening_balance','closing_balance','reported_credits','reported_debits','reported_fees'];
async function correctStatement(s:any){const correction:any={};for(const key of statementFields)if(s.edit[key]!==undefined)correction[key]=s.edit[key]===''?null:s.edit[key];if(s.edit.fees_separate_from_debits!==undefined)correction.fees_separate_from_debits=s.edit.fees_separate_from_debits==='true';if(s.edit.complete!==undefined)correction.complete=s.edit.complete==='true';await act(()=>api(runRoot.value+'/reviews','POST',{kind:'statement',statement_id:s.id,statement_correction:correction,...(s.canonical?{canonical_account_key:s.canonical}:{}),reason_code:'extraction_correction',notes:notes.value}),'Statement correction appended. Identity corrections require fresh account confirmation; recalculate.')}
function minorText(n:number|null){return n===null?'unreadable':(n/100).toFixed(2)}
async function verifyDaily(s:any){await act(()=>api(runRoot.value+'/reviews','POST',{kind:'statement',statement_id:s.id,daily_reconstruction_verified:true,reason_code:'source_verified',notes:notes.value}),'Daily reconstruction source review recorded. It is used only if all ledger arithmetic and dates reconcile.')}
async function verify(a:any){await act(()=>api(runRoot.value+'/reviews','POST',{kind:'account',account_key:a.account_key,designation:a.designation,verified:!a.verified,reason_code:reason.value,notes:notes.value}),'Account identity/designation verification recorded.')}
async function relationship(){await act(()=>api(runRoot.value+'/relationships','POST',{account_a:accountA.value,account_b:accountB.value,verified:true,reason_code:reason.value,notes:notes.value}),'Relationship verified; same-file matching recomputed.')}
async function transfer(m:any,status:string){const amount=m.allocationInput||String(m.data.amount_minor);await act(()=>api(runRoot.value+'/transfers/'+m.id,'POST',{status,...(status==='confirmed'?{amount_minor:Number(amount)}:{}),reason_code:reason.value,notes:notes.value}),'Transfer review saved. Allocations cannot exceed either transaction.')}
async function finding(f:any){await act(()=>api(runRoot.value+'/findings/'+f.id,'POST',{status:f.nextStatus||'reviewed',reason_code:reason.value,notes:notes.value,...(f.assigneeInput?{assignee:Number(f.assigneeInput)}:{})}),'Finding history appended; no automatic mortgage decision.')}
function showSource(t:any){source.value={document_version_id:t.document_version_id,page:t.data.page,excerpt:t.data.excerpt,...(t.data.region_verified&&t.data.region?{region:{x:t.data.region[0],y:t.data.region[1],width:t.data.region[2],height:t.data.region[3],normalized:true}}:{})}}
async function issue(final:boolean){if(!latest.value)return;await act(()=>api(runRoot.value+'/reports','POST',{calculation_id:latest.value.id,final,public_explanation:publicExplanation.value}),final?'Income report finalized (not mortgage approval). Separate broker-safe report issued.':'Preliminary internal report issued with open conditions/completeness recorded.')}
function samplePolicy(){return {workflow:workflow.value,eligible_categories:workflow.value==='business'?['business_revenue']:['payroll_income','owner_distribution'],expense_treatment:workflow.value==='business'?'remaining_percent':'none',remaining_percent:workflow.value==='business'?'50.00':null,ownership_required:workflow.value==='business',fixed_ownership_percent:null,rounding:'HALF_UP',required_evidence:['full_selected_months','verified_accounts','reviewed_transactions'],allow_provisional:true,approval_reference:null,require_external_integrity:true,require_no_open_findings:true,approved_thresholds:false,nsf_convention:'Explicit events; a fee with no event row that day counts as one event; fees never create a second event',nsf_review_event_threshold:1,liquidity_threshold_minor:100000,large_deposit_percent:'50.00'}}
async function saveRule(){await act(()=>api(root.value+'/rules','POST',{name:ruleName.value,status:ruleStatus.value,policy:JSON.parse(ruleJson.value)}),'New immutable policy version saved. Existing runs remain pinned to their original policy.')}
</script>
<template>
<section class="bank-workspace guided-review" role="tabpanel">
<p class="alert error toast-error" v-if="error" role="alert"><span>{{error}}</span><button type="button" @click="error=''">Close</button></p>
<p class="alert success" v-if="notice" role="status">{{notice}}</p>
<div class="review-title"><h2 class="sr-only">Bank statement review</h2><HowItWorks /></div>
<Fold v-if="!internal" title="Qualifying income" :hint="state.final_income?.income_usd ? '$'+state.final_income.income_usd : 'No final figure yet'">
  <HelpNote :text="helpText.income"/><DataPanel :data="state.final_income||{notice:'No final income report issued.'}"/>
</Fold>
<div class="step-layout">
<GuidedSteps :steps="steps" :next="guide.title" :detail="guide.body" :selected="selectedStep" @select="openSection=$event" />
<div class="step-panels">
<Fold panel title="Documents & details" :step="1" :state="steps[0]?.state" :hint="steps[0]?.state==='current'?'':steps[0]?.summary" :open="selectedStep===1">
  <div class="ws-grid">
  <div class="ws-card tint">
    <h3 class="ws-card-title"><UploadCloud :size="17" aria-hidden="true"/>Bank statements</h3>
    <form v-if="file.permissions.upload" class="upload-form" @submit.prevent="addDocument">
      <label class="dropzone" :class="{'is-over':dragging}" @dragover.prevent="dragging=true" @dragleave.prevent="dragging=false" @drop.prevent="onDrop">
        <span class="drop-icon" aria-hidden="true"><UploadCloud :size="26"/></span>
        <span class="drop-copy"><strong>Upload bank statements</strong><span>{{upload?upload.name:'Drop PDF, JPG or PNG · up to 20 MB'}}</span></span>
        <span class="drop-browse" aria-hidden="true">Browse files</span>
        <input class="drop-input" type="file" accept=".pdf,.png,.jpg,.jpeg" required @change="upload=($event.target as HTMLInputElement).files?.[0]"/>
      </label>
      <button v-if="upload" class="primary upload-submit" :disabled="busy">Upload {{upload.name}}</button>
      <p class="safe-line"><ShieldCheck :size="15" aria-hidden="true"/>Virus-scanned on upload<FieldTip text="If a file says not virus-scanned, no malware check ran. It is stored, and it is not certified clean. A password-protected PDF needs an unlocked copy. Nothing is read until you start processing." label="About virus scanning"/></p>
      <details class="advanced"><summary>Advanced</summary>
        <label class="check"><input type="checkbox" v-model="fictional"/>This upload is a practice document.</label>
      </details>
    </form>
    <ul v-if="versions.length" class="doc-rows">
      <li v-for="v in versions" :key="v.id" class="doc-row">
        <span class="doc-icon" aria-hidden="true"><FileText :size="17"/></span>
        <div class="doc-row-name">
          <strong :title="'SHA-256 '+v.sha256">{{v.original_name}}</strong>
          <small>{{fileSize(v.bytes)}}<template v-if="v.version>1"> · Version {{v.version}}</template></small>
        </div>
        <span class="badge" :class="explainIntegrity(v.scan_status).tone">{{explainIntegrity(v.scan_status).label}}</span>
        <label class="check doc-include" title="Include in processing"><input type="checkbox" :value="v.id" v-model="selectedVersions"/><span>Include</span></label>
        <button type="button" class="icon-only" :aria-label="'View '+v.original_name" title="View original" @click="viewOriginal(v.id)"><Eye :size="17" aria-hidden="true"/></button>
      </li>
    </ul>
    <p v-else class="muted empty-line">No statements yet.</p>
  </div>
  <div class="ws-card loan-form">
    <h3 class="ws-card-title">What to read</h3>
    <p v-if="!internal" class="muted">A reviewer picks business or personal and the months to include.</p>
    <template v-else>
    <div class="field" role="radiogroup" aria-label="Workflow">
      <span class="field-label">Workflow<FieldTip text="Business uses business deposits. Personal uses payroll and similar deposits. This does not approve the loan."/></span>
      <div class="seg">
        <label :class="{on:workflow==='business'}"><input type="radio" value="business" v-model="workflow" class="sr-only"/>Business</label>
        <label :class="{on:workflow==='personal'}"><input type="radio" value="personal" v-model="workflow" class="sr-only"/>Personal</label>
      </div>
    </div>
    <div class="field" role="radiogroup" aria-label="Statement history">
      <span class="field-label">Statement history<FieldTip text="How many months of statements to include in this review."/></span>
      <div class="seg">
        <label :class="{on:months===12}"><input type="radio" :value="12" v-model.number="months" class="sr-only"/>12 months</label>
        <label :class="{on:months===24}"><input type="radio" :value="24" v-model.number="months" class="sr-only"/>24 months</label>
      </div>
    </div>
    <label class="field">
      <span class="field-label">Last month<FieldTip text="The newest month. The review looks backward from here."/></span>
      <input type="month" v-model="endMonth" aria-label="Last month" required/>
    </label>
    <details class="advanced"><summary>Advanced</summary>
      <label>Versioned rule
        <FieldTip text="An approved profile tells the review which deposits can count. Without one, the income figure is withheld."/>
        <select v-model="ruleId" aria-label="Versioned rule"><option value="">No approved profile — calculation withheld</option><option v-for="r in state.rules" :key="r.id" :value="r.id">{{r.name}} v{{r.version}} · {{r.status}}</option></select>
      </label>
    </details>
    <div class="form-foot">
      <span class="sumline">{{selectedVersions.length}} file{{selectedVersions.length===1?'':'s'}} selected</span>
      <button type="button" class="primary lg" :disabled="!versions.length" @click="confirmLoan">Continue<ArrowRight :size="17" aria-hidden="true"/></button>
    </div>
    </template>
  </div>
  </div>
</Fold>
<Fold panel title="Process" :step="2" :state="steps[1]?.state" :hint="steps[1]?.state==='current'?'':(steps[1]?.state==='locked'?'Step 1 first':steps[1]?.summary)" :open="selectedStep===2">
  <div class="ws-card tint process-card">
    <ol class="pipe" aria-label="Processing stages">
      <li v-for="(s,i) in stages" :key="s" :class="stageState(i)">
        <span class="pipe-dot" aria-hidden="true"><Check v-if="stageState(i)==='done'" :size="18" :stroke-width="3"/><Loader2 v-else-if="stageState(i)==='run'" :size="18" class="spin"/><template v-else>{{i+1}}</template></span>
        <strong>{{s}}</strong>
        <small>{{stageNote(i)}}</small>
      </li>
    </ol>
    <div v-if="guide.tone==='red'" class="alert error run-failed" role="alert"><strong>{{guide.title}}</strong> {{guide.body}} <a v-if="guide.support" href="/support/new">Contact support</a></div>
    <div v-if="running" class="run-progress">
      <h3 class="ws-card-title">{{explainStatus(state.run.status).label}}</h3>
      <div class="run-big"><span class="big">{{readDone}} of {{versions.length}}</span><span class="muted">documents read</span></div>
      <div class="bar" role="progressbar" aria-label="Analysis in progress" :aria-valuenow="readPct" aria-valuemin="0" aria-valuemax="100"><i :style="{width:Math.max(readPct,4)+'%'}"></i></div>
    </div>
    <div v-else-if="internal" class="stats">
      <div class="stat-box"><small>Files</small><b>{{selectedVersions.length}}</b></div>
      <div class="stat-box"><small>Workflow</small><b>{{workflow==='business'?'Business':'Personal'}}</b></div>
      <div class="stat-box"><small>History</small><b>{{months}} months</b></div>
    </div>
    <p v-else-if="state.run" class="run-status">{{explainStatus(state.run.status).label}}</p>
    <form v-if="internal && versions.length" class="form-stack start-processing form-foot" @submit.prevent="start">
      <span class="sumline">{{running?'You can leave this page.':(state.run?explainStatus(state.run.status).label:'Nothing is read until you start.')}}</span>
      <div class="actions">
        <button type="button" :disabled="busy" @click="load"><RefreshCw :size="16" aria-hidden="true"/>Refresh</button>
        <button v-if="running" type="button" class="quiet" @click="act(()=>api(runRoot+'/control/cancel','POST'),'Cancellation requested; active provider request may finish without another submission.')">Cancel</button>
        <button v-if="guide.cta==='retry'&&state.run" type="button" class="primary lg" :disabled="busy" @click="retry">Try again</button>
        <button v-if="!running" :class="guide.cta==='retry'?'':'primary lg'" :disabled="busy||!selectedVersions.length||(!loanReady&&!state.run)" :title="!loanReady&&!state.run?'Finish step 1 first':''"><Play :size="16" aria-hidden="true"/>{{state.run?'Run again':'Start processing'}}</button>
      </div>
    </form>
    <div v-else class="form-foot">
      <span class="sumline">{{running?'You can leave this page.':'A reviewer starts processing.'}}</span>
      <div class="actions">
        <button type="button" :disabled="busy" @click="load"><RefreshCw :size="16" aria-hidden="true"/>Refresh</button>
        <button v-if="running&&internal" type="button" class="quiet" @click="act(()=>api(runRoot+'/control/cancel','POST'),'Cancellation requested; active provider request may finish without another submission.')">Cancel</button>
      </div>
    </div>
  </div>
  <AdvancedModal v-model="advancedOpen">
    <p class="micro">No simulated analysis in this workspace.</p>
    <template v-if="internal">
    <label>Run history<select v-model="runId" aria-label="Run history" @change="load"><option value="">Latest run</option><option v-for="r in state.runs" :key="r.id" :value="r.id">{{explainStatus(r.status).label}}</option></select></label>
    <ScanTable :rows="state.scans||[]"/>
    <DataPanel :data="state.provider_usage||[]"/>
    <details><summary>Create a versioned policy (not an invented lender policy)</summary>
      <p>Draft/example rules cannot finalize income. An approved policy requires actual approval reference and configured completeness gates.</p>
      <form class="policy-form" @submit.prevent="saveRule">
        <label>Profile name<input v-model="ruleName" required/></label>
        <label>Status<select v-model="ruleStatus"><option>draft</option><option>approved</option><option v-if="file.is_demo">example</option></select></label>
        <button type="button" @click="ruleJson=JSON.stringify(samplePolicy(),null,2);ruleStatus='draft'">Fill clearly unconfirmed draft structure</button>
        <label>Explicit policy JSON<textarea rows="18" v-model="ruleJson" required/></label>
        <button :disabled="busy">Save new version</button>
      </form>
    </details>
    </template>
  </AdvancedModal>
</Fold>
<Fold panel title="Review & export" :step="3" :state="steps[2]?.state" :hint="steps[2]?.state==='locked'?'Step 2 first':(openCount?openCount+' to review':(state.reports?.length?'Report ready':''))" :open="selectedStep===3">
  <p v-if="!internal" class="muted">A reviewer checks the findings. Questions are below.</p>
  <div class="ws-grid review-grid">
  <section v-if="internal" id="finding-checklist" data-tour="flags" class="ws-card" aria-label="Findings checklist">
    <div class="ws-card-title split"><span>Flagged items <span v-if="openCount" class="badge amber">{{openCount}} to review</span></span><span class="badge tally">{{doneCount}} of {{(state.findings||[]).length}} reviewed</span></div>
    <div v-if="(state.findings||[]).length" class="bar thin" aria-hidden="true"><i class="green" :style="{width:reviewedPct+'%'}"></i></div>
    <p v-if="!(state.findings||[]).length" class="muted">Nothing was flagged.</p>
    <article v-for="f in state.findings" :key="'check-'+f.id" class="check-item flag-row" :class="{done:isClosed(f)}">
      <span class="sev" :class="sevClass(f)" aria-hidden="true"></span>
      <div class="flag-copy">
        <strong>{{findingTitle(f)}}</strong>
        <small>{{f.data.observation}}<template v-if="f.data.page"> · Page {{f.data.page}}</template></small>
        <small v-if="f.data.explanation" class="flag-extra">{{f.data.explanation}}</small>
      </div>
      <div class="actions">
        <span v-if="isClosed(f)" class="badge teal">{{f.status.replace(/^./,(c:string)=>c.toUpperCase())}}</span>
        <button v-if="f.data.document_version_id" type="button" @click="viewOriginal(f.data.document_version_id,f.data.page||1)">Page {{f.data.page||1}}</button>
        <button type="button" :class="isClosed(f)?'':'primary'" :disabled="busy" @click="quickFinding(f,'reviewed')">Accept</button>
        <button type="button" :disabled="busy" @click="quickFinding(f,'rejected')">Dismiss</button>
        <button type="button" class="icon-only" :aria-label="'Add note to '+findingTitle(f)" title="Add note" @click="f.addingNote=!f.addingNote"><MessageSquare :size="16" aria-hidden="true"/></button>
      </div>
      <div v-if="f.addingNote" class="flag-note">
        <label>Note for this item<textarea v-model="f.noteDraft" maxlength="2000"/></label>
        <button type="button" :disabled="busy" @click="quickFinding(f,f.nextStatus||'reviewed',f.noteDraft||'')">Save note</button>
      </div>
      <p v-if="flagMsg[f.id]?.err" class="alert error flag-msg" role="alert">{{flagMsg[f.id].err}}</p>
      <p v-else-if="flagMsg[f.id]?.ok" class="micro flag-msg ok" role="status">{{flagMsg[f.id].ok}}</p>
    </article>
  </section>
  <aside class="ws-card tint export-card" data-tour="export" aria-label="Export report">
    <h3 class="ws-card-title">Export report<FieldTip text="The report has qualifying income for the months a reviewer confirmed, NSF and overdraft notes kept separate from fees, and open questions. Open findings do not block the download. This is not a loan approval." label="What the report contains"/></h3>
    <template v-if="state.reports?.length">
      <div v-for="(r,ri) in [...state.reports].reverse()" :key="r.id" class="report-block" :class="{older:ri>0}">
        <small class="report-meta">Report {{r.data?.report_version||r.version}} · {{r.data?.audience||'broker'}} · {{r.data?.status||'final'}}</small>
        <div class="exp">
          <a v-for="format in ['pdf','xlsx','csv']" :key="format" class="button" :class="{primary:format==='pdf'&&ri===0}" :href="root+'/runs/'+r.run_id+'/reports/'+r.id+'/'+format"><Download :size="16" aria-hidden="true"/>Download {{({pdf:'PDF',xlsx:'Excel',csv:'CSV'} as any)[format]}}<span>{{({pdf:'Summary',xlsx:'Full data',csv:'Raw rows'} as any)[format]}}</span></a>
        </div>
      </div>
    </template>
    <p v-else class="muted">No report yet.</p>
    <template v-if="internal">
      <label class="field"><span class="field-label">Broker-safe note<FieldTip text="Deliberately broker-safe final explanation. Preliminary reports may contain findings. Final income requires configured, approved completeness gates; it is not mortgage approval."/></span><textarea v-model="publicExplanation" rows="3"/></label>
      <div class="exp">
        <button :disabled="busy||!latest" @click="issue(false)">Issue preliminary internal report</button>
        <button :disabled="busy||!latest" @click="issue(true)">Finalize income + separate broker report</button>
      </div>
    </template>
    <p class="legal"><ShieldCheck :size="15" aria-hidden="true"/>A person makes the decision.</p>
  </aside>
  </div>
<details class="detail-review" :open="!internal||detailOpen||!!source" @toggle="detailOpen=($event.target as HTMLDetailsElement).open"><summary>{{internal?'Detail review':'Questions'}}<span v-if="internal" class="sumline">Deposits, income, transfers, NSF, history</span></summary>
<fieldset v-if="internal" class="form-stack governance"><legend>Decision reason<FieldTip text="Applies to transaction, account, relationship, transfer and finding actions."/></legend><label>Reason code<select v-model="reason"><option v-for="c in state.reason_codes">{{c}}</option></select></label><label>Review notes<FieldTip text="Required for financial input confirmation, source corrections, Other, resolution or rejection."/><textarea v-model="notes" maxlength="4000"/></label></fieldset>

  <nav v-if="internal" class="tabs" role="tablist" aria-label="Review details"><button v-for="t in reviewTabs" :key="t" type="button" role="tab" :id="'bank-tab-'+t" :aria-controls="'bank-panel-'+t" :aria-selected="tab===t" :class="{active:tab===t}" @click="tab=t">{{bankTabLabel[t]||t}}</button></nav>
  <div :class="['review-layout',{'with-source':source}]"><section class="content-card" role="tabpanel" :id="'bank-panel-'+tab" :aria-labelledby="'bank-tab-'+tab">
<template v-if="tab==='coverage'&&internal"><h2>Statement/account coverage</h2><p>Matching masked IDs is only an unverified account candidate. Verify the actual identity and designation before relationship matching/final income.</p><article class="card" v-for="a in state.accounts" :key="a.account_key"><h3>{{a.institution}} · {{a.masked_account}} · {{a.holder}}</h3><label>Designation<select v-model="a.designation"><option>business</option><option>personal</option></select></label><button :disabled="busy" @click="verify(a)">{{a.verified?'Revoke identity verification':'Confirm account identity/designation'}}</button></article><article v-for="s in state.statements" class="card"><h3>Statement {{s.id}} · {{s.data.period_start}} to {{s.data.period_end}}</h3><details><summary>Correct statement metadata / reconcile source totals</summary><form class="form-grid" @submit.prevent="correctStatement(s)"><label v-for="field in statementFields">{{field}}<input v-model="s.edit[field]" :placeholder="String(s.data[field]??'unresolved')"/></label><label>Fees excluded from reported debits<select v-model="s.edit.fees_separate_from_debits"><option :value="undefined">Unchanged</option><option value="true">Yes — extracted debits must still include fee transactions</option><option value="false">No — do not subtract fees twice</option></select></label><label>Source extraction completeness<select v-model="s.edit.complete"><option :value="undefined">Unchanged</option><option value="true">All source pages/ledger entries verified</option><option value="false">Incomplete</option></select></label><label>Same verified account identity (explicit source notes required)<select v-model="s.canonical"><option value="">Keep current candidate</option><option v-for="a in state.accounts?.filter((a:any)=>a.verified)" :value="a.account_key">{{a.institution}} · {{a.masked_account}} · {{a.holder}}</option></select></label><button :disabled="busy">Append statement correction</button></form></details><p>Daily reconstruction is only valid after verifying complete source coverage, every posting and opening/closing balance.</p><button :disabled="busy" @click="verifyDaily(s)">Confirm complete ledger for daily reconstruction (notes required)</button></article><DataPanel :data="state.statements||[]"/></template>
<template v-else-if="tab==='transactions'&&internal"><h2>Transaction classification ≠ eligibility</h2><div class="form-grid"><label>Search<input v-model="query" placeholder="Description, date, ID"/></label><label>Category filter<select v-model="filter"><option value="">All</option><option v-for="c in state.categories">{{c}}</option></select></label><label>New category<select v-model="category"><option v-for="c in state.categories">{{c}}</option></select></label><label>Eligibility decision<select v-model="include"><option value="policy">Use selected deterministic policy</option><option value="yes">Reviewer explicitly includes</option><option value="no">Reviewer explicitly excludes</option></select></label></div><div class="actions"><button :disabled="busy||!selectedTx.length" @click="reviewTx">Save bulk review</button><button :disabled="busy||!selectedTx.length||!selectedAccounts.length" @click="calculate(true,true)">Preview pending decision impact</button></div><div class="table-wrap"><table><thead><tr><th>Select</th><th>Date / original description</th><th>Credit / debit (minor USD)</th><th>Suggestion / current / eligibility</th><th>Source</th></tr></thead><tbody><tr v-for="t in tx" :key="t.id"><td><input type="checkbox" :aria-label="'Select transaction '+t.id" v-model="selectedTx" :value="t.id"/></td><td>{{t.posting_date||'Unresolved date'}}<small>{{t.data.description}}</small></td><td>{{t.credit_minor??'—'}} / {{t.debit_minor??'—'}}</td><td>Original: {{t.data.category_suggestion}}<small>Initial: {{t.data.initial_category}} · current: {{t.current_category}} · {{t.include===null?'policy':(t.include?'included':'excluded')}}</small></td><td><details><summary>Correct extracted values (reason notes required)</summary><label>Posting date<input type="date" v-model="t.correctDate" :placeholder="t.posting_date"/></label><label>Credit USD<input v-model="t.correctCredit" :placeholder="minorText(t.credit_minor)"/></label><label>Debit USD<input v-model="t.correctDebit" :placeholder="minorText(t.debit_minor)"/></label><label>Running balance USD<input v-model="t.correctBalance" :placeholder="minorText(t.balance_minor)"/></label><button :disabled="busy" @click="correctTx(t)">Append source correction</button></details><button @click="showSource(t)">View page {{t.data.page}}{{t.data.region_verified?' · verified location':''}}</button></td></tr></tbody></table></div><DataPanel v-if="preview" :data="preview"/></template>
<template v-else-if="tab==='transfers'&&internal"><h2>Verified relationships and explicit allocations</h2><p>Equal amounts alone never prove a transfer. Split/combined and ambiguous candidates remain reviewable. Partial allocations cannot exceed either side.</p><form class="form-grid" @submit.prevent="relationship"><label>Verified account A<select v-model="accountA" required><option value="">Select</option><option v-for="a in state.accounts?.filter((x:any)=>x.verified)" :value="a.account_key">{{a.masked_account}} · {{a.designation}}</option></select></label><label>Verified related account B<select v-model="accountB" required><option value="">Select</option><option v-for="a in state.accounts?.filter((x:any)=>x.verified)" :value="a.account_key">{{a.masked_account}} · {{a.designation}}</option></select></label><button :disabled="busy">Verify relationship and match</button></form><article v-for="m in state.transfers" class="finding-card"><h3>Debit {{m.data.source_id}} → credit {{m.data.destination_id}} · {{m.status}}</h3><DataPanel :data="m.data.evidence"/><label>Explicit allocated amount (minor USD)<input v-model="m.allocationInput" type="number" min="1" :placeholder="String(m.data.amount_minor)"/></label><div class="actions"><button :disabled="busy" @click="transfer(m,'confirmed')">Confirm allocation</button><button :disabled="busy" @click="transfer(m,'rejected')">Reject candidate</button></div></article></template>
<template v-else-if="tab==='income'"><h2>Qualifying income</h2><HelpNote :text="helpText.income"/><template v-if="internal"><fieldset><legend>Explicitly included income accounts (supporting business accounts are not personal income)</legend><label v-for="a in state.accounts" class="check"><input type="checkbox" v-model="selectedAccounts" :value="a.account_key"/>{{a.masked_account}} · {{a.designation}} · {{a.verified?'verified':'unverified'}}</label></fieldset><div class="form-grid"><label>Confirmed ownership %<input v-model="ownership" type="number" min="0" max="100" step="0.0001"/></label><label>Share of income left after expenses (%)<input v-model="remaining" type="number" min="0" max="100" step="0.0001"/></label></div><div class="actions"><button :disabled="busy||!state.run||!selectedAccounts.length" @click="calculate(true)">Preview this change</button><button class="primary" :disabled="busy||!state.run||!selectedAccounts.length" @click="calculate()">Save this income figure</button></div><DataPanel v-if="preview" :data="preview"/><DataPanel :data="latest?.data||{notice:'Select inputs and complete extraction/review. No income inferred.'}"/></template><DataPanel v-else :data="state.final_income||{notice:'No final income report issued.'}"/></template>
<template v-else-if="tab==='nsf'&&internal"><h2>NSF and overdrafts</h2><HelpNote :text="helpText.nsf"/><DataPanel :data="latest?.data.nsf||{notice:'No calculation snapshot'}"/><h3>Supporting accounts — separate actual coverage, not the income lookback numerator</h3><DataPanel :data="latest?.data.supporting_account_nsf||{}"/><DataPanel :data="state.findings?.filter((f:any)=>f.data.category==='nsf_review')||[]"/><button @click="tab='integrity'">Record current reviewer disposition</button></template><template v-else-if="tab==='sustainability'&&internal"><h2>Restricted business sustainability</h2><DataPanel :data="latest?.data.sustainability||{notice:'No calculation snapshot'}"/><DataPanel :data="state.findings?.filter((f:any)=>f.data.category==='sustainability_review')||[]"/><button @click="tab='integrity'">Record current reviewer disposition</button></template>
<template v-else-if="tab==='integrity'&&internal"><h2>Internal integrity and independent specialist completeness</h2><DataPanel :data="state.integrity||{}"/><article v-for="f in state.findings" :key="f.id" class="finding-card"><span class="badge">{{f.data.category}} · {{f.data.severity}} · {{f.status}}</span><h3>{{f.data.code}}</h3><p>{{f.data.observation}}</p><p>{{f.data.explanation}}</p><button v-if="f.data.document_version_id" @click="source={document_version_id:f.data.document_version_id,page:f.data.page||1}">Source evidence</button><label>Reviewer action<select v-model="f.nextStatus"><option>reviewed</option><option>explanation_requested</option><option>resolved</option><option>rejected</option><option>escalated</option><option>reopened</option></select></label><label>Assign authorized reviewer user ID<input type="number" min="1" v-model="f.assigneeInput"/></label><button :disabled="busy" @click="finding(f)">Record disposition with reason</button></article></template>
<template v-else-if="tab==='conditions'"><h2>Deliberately public conditions / explanations</h2><DataPanel :data="state.conditions||[]"/><div v-if="internal" class="actions"><button v-for="c in state.conditions" :disabled="busy" @click="act(()=>api(runRoot+'/conditions','POST',{condition_id:c.id,text:c.text,status:c.status==='satisfied'?'open':'satisfied',public_acknowledgement:true}),'Public condition status appended; original retained.')">{{c.status==='satisfied'?'Reopen':'Satisfy'}} condition {{c.id}}</button></div><DataPanel :data="state.messages||[]"/><form v-if="internal&&state.run" class="form-stack" @submit.prevent="act(()=>api(runRoot+'/conditions','POST',{text:condition,status:'open',public_acknowledgement:true}),'Deliberately public condition saved.')"><label>Broker-visible wording — never copy restricted findings automatically<textarea v-model="condition" required/></label><button :disabled="busy">Publish this condition to authorized file users</button></form><form class="form-stack" @submit.prevent="act(()=>api(root+'/messages','POST',{text:explanation,kind:messageKind}),'Explanation / review request submitted.')"><label>Purpose<select v-model="messageKind"><option>explanation</option><option>review_request</option></select></label><label>Public explanation / request<textarea v-model="explanation" required/></label><button :disabled="busy">Submit to file reviewers</button></form></template>
<template v-else-if="tab==='history'&&internal"><h2>Append-only decisions and snapshots</h2><DataPanel :data="state.review_history||[]"/><DataPanel :data="state.condition_history||[]"/><DataPanel :data="state.calculations?.map((c:any)=>({id:c.id,hash:c.data.snapshot_hash,status:c.data.status,created_at:c.created_at}))||[]"/></template>

  </section>
<aside v-if="source" class="source-pane"><div class="section-heading"><h3>Preserved original source</h3><button type="button" @click="source=null">Close</button></div><p>{{source.excerpt}}</p><p>Page-only reference unless the native location is verified.</p><DocumentViewer v-if="sourceVersion" :version="sourceVersion" :page="source.page" :region="source.region"/><p v-else>Source version is not available to your role.</p></aside>
  </div>
</details>
  <IssueReview v-if="internal && (issues.length || versions.length)" :issues="issues" :versions="versions" :statements="state.statements || []" :transactions="state.transactions || []"/>
</Fold>
</div></div>
</section>
</template>
