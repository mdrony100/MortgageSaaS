<script setup lang="ts">
import {ref,computed,nextTick,watch,onMounted,onBeforeUnmount} from 'vue';
import {api,ApiError} from '../api';
import {useAuth} from '../stores/auth';
import {Sparkles,X,Maximize2,Minimize2,Send,FileText,ShieldCheck,Trash2,Loader2} from 'lucide-vue-next';

const props=defineProps<{file:any}>();
const auth=useAuth();
const SIZE_KEY='fileAssistant.expanded';
const open=ref(false),expanded=ref(localStorage.getItem(SIZE_KEY)==='1'),messages=ref<any[]>([]),draft=ref(''),busy=ref(false),loaded=ref(false),error=ref(''),list=ref<HTMLElement>(),input=ref<HTMLTextAreaElement>();
const suggestions=['Summarize this file','Why was this flagged?','Monthly average deposits?','Any NSF fees?'];
const base=computed(()=>'/api/files/'+props.file.id+'/assistant');
const org=computed(()=>props.file.organization_id);

function toggleSize(){expanded.value=!expanded.value;localStorage.setItem(SIZE_KEY,expanded.value?'1':'0');scrollDown()}
function scrollDown(){nextTick(()=>{if(list.value)list.value.scrollTop=list.value.scrollHeight})}
function friendly(e:unknown){if(e instanceof ApiError){if(e.status===429)return 'You have reached the file assistant limit for now. Please try again later.';if(e.status===403||e.status===404)return 'The file assistant is not available for this file.';return e.message}return 'Something went wrong. Please try again.'}
async function load(){if(loaded.value)return;try{const d=await api(base.value+'?organization_id='+org.value);messages.value=d.messages||[];loaded.value=true;scrollDown()}catch(e){error.value=friendly(e)}}
async function show(){open.value=!open.value;if(open.value){error.value='';await load();nextTick(()=>input.value?.focus())}}
function close(){open.value=false}
async function ask(text?:string){const q=(text??draft.value).trim();if(q.length<2||busy.value)return;error.value='';busy.value=true;const pending={id:'pending',role:'user',content:q,citations:[]};messages.value.push(pending);draft.value='';scrollDown();
  try{const d=await api(base.value+'/messages','POST',{message:q,organization_id:org.value});messages.value.splice(messages.value.indexOf(pending),1,d.question,d.answer)}
  catch(e){messages.value.splice(messages.value.indexOf(pending),1);draft.value=q;error.value=friendly(e)}
  finally{busy.value=false;scrollDown();nextTick(()=>input.value?.focus())}}
async function clear(){if(busy.value||!messages.value.length)return;if(!confirm('Clear your chat for this file? Only your own messages are removed.'))return;try{await api(base.value,'DELETE',{organization_id:org.value});messages.value=[]}catch(e){error.value=friendly(e)}}
function onKey(e:KeyboardEvent){if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();ask()}}
function onEsc(e:KeyboardEvent){if(e.key==='Escape'&&open.value)close()}
function lines(text:string){const out:any[]=[];let ul:string[]|null=null;for(const raw of String(text).split('\n')){const l=raw.trim();if(/^[-•]\s+/.test(l)){(ul??=[]).push(l.replace(/^[-•]\s+/,''));continue}if(ul){out.push({ul});ul=null}if(l)out.push({p:l})}if(ul)out.push({ul});return out}
watch(()=>props.file.id,()=>{loaded.value=false;messages.value=[];if(open.value)load()});
onMounted(()=>document.addEventListener('keydown',onEsc));onBeforeUnmount(()=>document.removeEventListener('keydown',onEsc));
const initial=computed(()=>(auth.user?.name||'You').trim().charAt(0).toUpperCase());
</script>

<template>
<div class="file-assistant" :class="{open,expanded}">
  <button type="button" class="fa-fab" :class="{active:open}" :aria-expanded="open" aria-controls="file-assistant-panel" aria-label="File assistant" data-tour="file-assistant" @click="show"><Sparkles :size="24" aria-hidden="true"/><span class="fa-fab-tip" aria-hidden="true">File assistant</span></button>
  <aside v-if="open" id="file-assistant-panel" class="fa-panel" role="dialog" aria-label="File assistant">
    <header class="fa-head">
      <span class="fa-mark" aria-hidden="true"><Sparkles :size="18"/></span>
      <div class="fa-copy"><h2>File assistant</h2><span class="fa-name" :title="file.name">{{file.name}}</span><span class="fa-scope"><ShieldCheck :size="12" aria-hidden="true"/>Answers only from this file</span></div>
      <div class="fa-tools">
        <button v-if="messages.length" type="button" class="fa-icon" title="Clear my chat for this file" aria-label="Clear my chat for this file" :disabled="busy" @click="clear"><Trash2 :size="17"/></button>
        <button type="button" class="fa-icon fa-size" :title="expanded?'Collapse':'Expand'" :aria-label="expanded?'Collapse assistant':'Expand assistant'" :aria-pressed="expanded" @click="toggleSize"><Minimize2 v-if="expanded" :size="17"/><Maximize2 v-else :size="17"/></button>
        <button type="button" class="fa-icon" title="Close" aria-label="Close assistant" @click="close"><X :size="19"/></button>
      </div>
    </header>
    <div ref="list" class="fa-messages" aria-live="polite">
      <div v-if="!messages.length" class="fa-msg bot"><span class="fa-av"><Sparkles :size="13"/></span><div class="fa-bubble"><p>I can answer questions using only this loan file’s statements, flags, income, and documents. I won’t use other files or general mortgage advice.</p><p>Ask a question, or pick a suggestion below.</p></div></div>
      <div v-for="m in messages" :key="m.id" class="fa-msg" :class="m.role==='user'?'user':'bot'">
        <span class="fa-av"><template v-if="m.role==='user'">{{initial}}</template><Sparkles v-else :size="13"/></span>
        <div class="fa-bubble">
          <template v-if="m.role==='user'">{{m.content}}</template>
          <template v-else><template v-for="(b,i) in lines(m.content)" :key="i"><ul v-if="b.ul"><li v-for="(li,j) in b.ul" :key="j">{{li}}</li></ul><p v-else>{{b.p}}</p></template>
            <div v-if="m.citations?.length" class="fa-cites"><span v-for="(c,i) in m.citations" :key="i" class="fa-cite"><FileText :size="12" aria-hidden="true"/>{{c.document}}<template v-if="c.location"> · {{c.location}}</template></span></div></template>
        </div>
      </div>
      <div v-if="busy" class="fa-msg bot"><span class="fa-av"><Sparkles :size="13"/></span><div class="fa-bubble fa-thinking"><Loader2 :size="14" class="fa-spin" aria-hidden="true"/>Reading this file…</div></div>
    </div>
    <p v-if="error" class="fa-error" role="alert">{{error}}</p>
    <div v-if="!messages.length&&!busy" class="fa-chips"><button v-for="s in suggestions" :key="s" type="button" class="fa-chip" @click="ask(s)">{{s}}</button></div>
    <form class="fa-composer" @submit.prevent="ask()">
      <textarea ref="input" v-model="draft" rows="1" maxlength="1000" placeholder="Ask about this file…" aria-label="Ask about this file" :disabled="busy" @keydown="onKey"/>
      <button class="fa-send" type="submit" aria-label="Send" :disabled="busy||draft.trim().length<2"><Send :size="16"/></button>
    </form>
  </aside>
</div>
</template>
