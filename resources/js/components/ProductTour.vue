<script setup lang="ts">
import { ref, computed, watch, nextTick, onMounted, onBeforeUnmount } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { Compass } from 'lucide-vue-next'
import { useAuth } from '../stores/auth'
import { api } from '../api'
import { STEPS, CORE_STEPS, MORE_STEPS, type TourStep } from '../tour'

const brandIcon = '/images/brand/non-qm-doc-icon.png'
const props = defineProps<{ blocked?: boolean }>()
const auth = useAuth(), route = useRoute(), router = useRouter()

const idx = ref(-1)             // -1 = tour closed
const ready = ref(false)        // card can be shown (page and target are settled)
const dontShow = ref(false)
const boxes = ref<{ x: number; y: number; w: number; h: number }[]>([])
const vw = ref(window.innerWidth), vh = ref(window.innerHeight)
const cardEl = ref<HTMLElement | null>(null)
const cardH = ref(0)
const placeTop = ref(false)
let els: HTMLElement[] = []
let origin = '/dashboard'
let run = 0
let fileId: number | null | undefined
let autoTried = false

const active = computed(() => idx.value >= 0)
const step = computed<TourStep | null>(() => (active.value ? STEPS[idx.value] : null))
const mobile = computed(() => vw.value <= 640)
const skipKey = computed(() => `tour-skipped-${auth.user?.id}`)

const counter = computed(() => {
  const s = step.value
  if (!s || s.kind === 'choice') return ''
  if (s.phase === 'core') return `${CORE_STEPS.indexOf(s) + 1} of ${CORE_STEPS.length}`
  return `More ${MORE_STEPS.indexOf(s) + 1} of ${MORE_STEPS.length}`
})
const dots = computed(() => {
  const s = step.value
  if (!s || s.kind === 'choice') return { total: 0, at: 0 }
  const list = s.phase === 'core' ? CORE_STEPS : MORE_STEPS
  return { total: list.length, at: list.indexOf(s) }
})
const showFab = computed(() => {
  if (!auth.user || !auth.membership || auth.impersonation || props.blocked) return false
  if (!active.value) return true
  const s = step.value!
  return s.kind === 'choice' || s.id === 'core-help' || s.id === 'more-done'
})

// ---------- saving "don't show again" ----------
async function save(action: 'dismiss' | 'complete') {
  if (auth.impersonation) return
  try {
    const r = await api('/api/me/tour', 'POST', { action })
    if (auth.user) { auth.user.tour_dismissed_at = r.tour_dismissed_at; auth.user.tour_completed_at = r.tour_completed_at }
  } catch { /* the tour is optional; never get in the way */ }
}

// ---------- finding things on the page ----------
const sleep = (ms: number) => new Promise(r => setTimeout(r, ms))
// A box that sits inside a closed <details> still has a size but is not drawn, so count it as hidden.
function visible(el: Element) {
  if ((el as HTMLElement).getClientRects().length === 0) return false
  for (let a = el.parentElement; a; a = a.parentElement) {
    if (a instanceof HTMLDetailsElement && !a.open && !(el.tagName === 'SUMMARY' && el.parentElement === a)) return false
  }
  return true
}
const find = (sel: string) => Array.from(document.querySelectorAll<HTMLElement>(sel)).filter(visible)
async function waitFor(test: () => boolean, ms: number, my: number) {
  const end = Date.now() + ms
  while (Date.now() < end && my === run) { if (test()) return true; await sleep(100) }
  return test()
}
function pick(list: string[]) {
  return list.flatMap(sel => find(sel).slice(0, 1)).map(el => {
    if (el instanceof HTMLDetailsElement && el.open && el.getBoundingClientRect().height > window.innerHeight * 0.5) {
      return (el.querySelector('summary') as HTMLElement) || el
    }
    return el
  })
}

async function pathFor(screen: TourStep['screen']): Promise<string | null> {
  if (screen === 'dashboard') return '/dashboard'
  if (screen === 'files') return '/files'
  if (fileId === undefined) {
    try {
      const r = await api('/api/files?organization_id=' + auth.orgId)
      const files = (r.data || []).filter((f: any) => !f.archived_at)
      const ready = (f: any) => ['NeedsReview', 'PartiallyCompleted', 'Completed', 'Ready for review'].includes(f.latest_run_status)
      fileId = (files.find((f: any) => f.module === 'bank' && ready(f)) || files.find((f: any) => f.module === 'bank') || files[0])?.id ?? null
    } catch { fileId = null }
  }
  return fileId ? '/files/' + fileId : null
}

function measure() {
  vw.value = window.innerWidth; vh.value = window.innerHeight
  const cap = vh.value * (mobile.value ? 0.4 : 0.45)
  const raw = els.filter(el => el.isConnected && visible(el)).map(el => {
    const r = el.getBoundingClientRect()
    return { x: r.left - 8, y: r.top - 8, w: r.width + 16, h: Math.min(r.height, cap) + 16 }
  })
  // join boxes that touch or nearly touch, so one ring wraps a group
  const out: typeof raw = []
  for (const b of raw) {
    const near = out.find(o => b.x < o.x + o.w + 28 && o.x < b.x + b.w + 28 && b.y < o.y + o.h + 28 && o.y < b.y + b.h + 28)
    if (near) {
      const x = Math.min(near.x, b.x), y = Math.min(near.y, b.y)
      near.w = Math.max(near.x + near.w, b.x + b.w) - x; near.h = Math.max(near.y + near.h, b.y + b.h) - y; near.x = x; near.y = y
    } else out.push({ ...b })
  }
  boxes.value = out
  placeTop.value = mobile.value && out.some(b => b.y + b.h / 2 > vh.value * 0.5)
  cardH.value = cardEl.value?.offsetHeight || 0
}
let raf = 0
const remeasure = () => { if (!active.value || !ready.value) return; cancelAnimationFrame(raf); raf = requestAnimationFrame(measure) }

function setMenu(open: boolean) { window.dispatchEvent(new CustomEvent('mortgage-tour-menu', { detail: open })) }

async function settle(s: TourStep, my: number) {
  els = []; boxes.value = []
  if (s.kind !== 'spot') return
  const all = [...(s.targets || []), ...(s.fallback || [])]
  // 1. wait for the page to draw something we can use
  await waitFor(() => (s.openDetails || []).some(sel => document.querySelector(sel)) || pick(all).length > 0, 3500, my)
  if (my !== run) return
  // 2. open the sections this step is about (locked sections stay shut)
  for (const sel of s.openDetails || []) {
    const d = document.querySelector<HTMLElement>(sel)
    if (d instanceof HTMLDetailsElement) {
      if (!d.open && !d.classList.contains('fold-locked')) d.querySelector('summary')?.click()
    } else if (d?.dataset.panel && !visible(d)) {
      // Open the matching left-menu step, even if it is still locked, so the tour can show Process or Review
      // on a first login when those steps are not available yet.
      document.querySelector<HTMLElement>(`[data-step-nav="${d.dataset.panel}"]`)?.click()
    }
  }
  await sleep(150)
  // 3. take the real targets, or the fallback
  await waitFor(() => pick(s.targets || []).length > 0, s.openDetails ? 1200 : 300, my)
  if (my !== run) return
  els = pick(s.targets || [])
  if (!els.length) els = pick(s.fallback || [])
  if (!els.length) return
  // 4. bring them into view, leaving room for the card
  const first = els[0]
  const fixed = getComputedStyle(first).position === 'fixed' || !!first.closest('.app-shell > aside, .tour-fab, .fa-fab, .file-assistant')
  if (!fixed) {
    // Plain scrolling by the measured gap (scrollIntoView misjudges sticky columns). "instant" so a page
    // that smooth-scrolls by default does not cut one scroll short with the next.
    for (let pass = 0; pass < 2; pass++) {
      const r = first.getBoundingClientRect(), H = window.innerHeight
      const h = Math.min(r.height, H * (mobile.value ? 0.4 : 0.45))
      const tall = r.height > H * 0.45
      const want = mobile.value ? 90 : tall ? 100 : Math.max(90, (H - h) / 2)
      const off = mobile.value ? (r.top < 70 || r.top > H * 0.4) : (r.top < 70 || r.top + h > H - 40)
      if (!off) break
      window.scrollBy({ top: r.top - want, behavior: 'instant' })
      await sleep(30)
    }
  }
  await sleep(60)
}

async function go(i: number) {
  const my = ++run
  const s = STEPS[i]
  idx.value = i; ready.value = false
  const path = await pathFor(s.screen)
  if (my !== run) return
  if (path && route.path !== path) { setMenu(false); await router.push(path); await nextTick() }
  if (my !== run) return
  // let the dashboard numbers load first, so the dimmed page behind the card is not a "Loading…" message
  if (s.screen === 'dashboard') await waitFor(() => !!document.querySelector('[data-tour="stats"]') || !!document.querySelector('.alert.error'), 5000, my)
  if (my !== run) return
  setMenu(!!s.menu && mobile.value)
  await sleep(s.menu && mobile.value ? 320 : 30)
  await settle(s, my)
  if (my !== run) return
  ready.value = true
  await nextTick()
  measure()
  await nextTick()
  cardH.value = cardEl.value?.offsetHeight || 0
  cardEl.value?.querySelector<HTMLElement>('.tour-primary')?.focus({ preventScroll: true })
}

// ---------- ending the tour ----------
function close() {
  run++
  idx.value = -1; ready.value = false; els = []; boxes.value = []
  setMenu(false)
  if (route.path !== origin) router.push(origin)
  nextTick(() => document.querySelector<HTMLElement>('.tour-fab')?.focus({ preventScroll: true }))
}
function skip() {
  if (!active.value) return
  try { sessionStorage.setItem(skipKey.value, '1') } catch { /* private mode */ }
  if (dontShow.value) save('dismiss')
  close()
}
function finish() {
  save('complete')
  if (dontShow.value) save('dismiss')
  try { sessionStorage.setItem(skipKey.value, '1') } catch { /* private mode */ }
  close()
}
function start() {
  dontShow.value = false
  origin = route.path === '/' ? '/dashboard' : route.fullPath
  go(0)
}
const next = () => idx.value < STEPS.length - 1 ? go(idx.value + 1) : finish()
const back = () => idx.value > 0 && go(idx.value - 1)
const more = () => go(idx.value + 1)

// ---------- keyboard ----------
function onKey(e: KeyboardEvent) {
  if (!active.value) return
  if (e.key === 'Escape') { e.preventDefault(); skip(); return }
  if (e.key === 'Tab' && cardEl.value) {
    const f = Array.from(cardEl.value.querySelectorAll<HTMLElement>('button, input')).filter(el => !(el as HTMLButtonElement).disabled)
    if (!f.length) return
    const first = f[0], last = f[f.length - 1]
    if (!cardEl.value.contains(document.activeElement)) { e.preventDefault(); first.focus() }
    else if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus() }
    else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus() }
  }
}
onMounted(() => {
  window.addEventListener('keydown', onKey)
  window.addEventListener('resize', remeasure)
  window.addEventListener('scroll', remeasure, true)
})
onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKey)
  window.removeEventListener('resize', remeasure)
  window.removeEventListener('scroll', remeasure, true)
  cancelAnimationFrame(raf)
  run++
})

// ---------- first-login auto start ----------
watch(() => [auth.ready, auth.user?.id, route.path, props.blocked], () => {
  if (autoTried || active.value || !auth.ready || !auth.user || !auth.membership || props.blocked || auth.impersonation) return
  if (route.path !== '/dashboard') return
  autoTried = true
  if (auth.user.tour_dismissed_at || auth.user.tour_completed_at) return
  try { if (sessionStorage.getItem(skipKey.value)) return } catch { /* ignore */ }
  setTimeout(() => { if (!active.value && route.path === '/dashboard') start() }, 700)
}, { immediate: true })

// ---------- where the card goes ----------
const cardStyle = computed(() => {
  const s = step.value
  if (!s || s.kind !== 'spot' || !boxes.value.length) return {}
  if (mobile.value) return {}
  const b = boxes.value[0], w = 340, h = cardH.value || 220, m = 14, W = vw.value, H = vh.value
  const clampX = (x: number) => Math.max(m, Math.min(x, W - w - m))
  const clampY = (y: number) => Math.max(m, Math.min(y, H - h - m))
  const spots = [
    { ok: b.y + b.h + 16 + h <= H - m, x: clampX(b.x), y: b.y + b.h + 16 },   // below
    { ok: b.y - 16 - h >= m, x: clampX(b.x), y: b.y - 16 - h },               // above
    { ok: b.x + b.w + 16 + w <= W - m, x: b.x + b.w + 16, y: clampY(b.y) },   // right
    { ok: b.x - 16 - w >= m, x: b.x - 16 - w, y: clampY(b.y) },               // left
  ]
  const hit = spots.find(p => p.ok)
  const p = hit || { x: clampX(b.x + 24), y: H - h - 24 }
  return { left: p.x + 'px', top: p.y + 'px' }
})
const isModal = computed(() => step.value?.kind !== 'spot' || !boxes.value.length)
</script>

<template>
<div class="product-tour">
  <button v-if="showFab" type="button" class="tour-fab" :class="{ 'tour-fab-lit': active }" data-tour="tour-fab" :disabled="active"
    aria-label="Take the tour" @click="start"><Compass :size="24" aria-hidden="true" /><span class="tour-fab-tip" aria-hidden="true">Take the tour</span></button>

  <template v-if="active">
    <!-- dim with holes; clicks on the page are blocked while the tour is open -->
    <svg class="tour-dim" :class="{ 'tour-dim-soft': isModal }" aria-hidden="true" focusable="false">
      <defs><mask id="tour-hole"><rect width="100%" height="100%" fill="#fff" /><rect v-for="(b, n) in boxes" :key="n" :x="b.x" :y="b.y" :width="b.w" :height="b.h" rx="14" fill="#000" /></mask></defs>
      <rect width="100%" height="100%" fill="rgba(16,40,64,.52)" mask="url(#tour-hole)" />
    </svg>
    <template v-if="ready"><div v-for="(b, n) in boxes" :key="'ring' + n" class="tour-ring" aria-hidden="true" :style="{ left: b.x + 'px', top: b.y + 'px', width: b.w + 'px', height: b.h + 'px' }"></div></template>

    <div v-if="ready && step" ref="cardEl" :key="step.id" class="tour-card" role="dialog" aria-modal="true" aria-labelledby="tour-title" aria-describedby="tour-body"
      :class="[`tour-${step.kind}`, { 'tour-centered': isModal && step.kind === 'spot', 'tour-sheet': mobile && step.kind === 'spot', 'tour-sheet-top': mobile && step.kind === 'spot' && placeTop }]" :style="step.kind === 'spot' ? cardStyle : {}">

      <template v-if="step.kind === 'welcome'">
        <p class="tour-count">{{ counter }}</p>
        <img class="tour-logo" :src="brandIcon" alt="" width="44" height="44">
        <h2 id="tour-title" class="tour-title">{{ step.title }}</h2>
        <p id="tour-body" class="tour-body">{{ step.body }}</p>
        <div class="tour-buttons"><button type="button" class="tour-btn" @click="skip">Skip</button><button type="button" class="tour-btn tour-primary" @click="next">Start tour</button></div>
      </template>

      <template v-else-if="step.kind === 'choice'">
        <p class="tour-badge">Core tour complete</p>
        <h2 id="tour-title" class="tour-title">You've got the basics!<br>Want to see more?</h2>
        <p id="tour-body" class="tour-body">{{ step.body }}</p>
        <div class="tour-buttons"><button type="button" class="tour-btn" @click="finish">I'm done</button><button type="button" class="tour-btn tour-primary" @click="more">Show me more</button></div>
      </template>

      <template v-else>
        <div class="tour-dots" aria-hidden="true"><i v-for="d in dots.total" :key="d" :class="{ on: d - 1 <= dots.at }"></i></div>
        <p class="tour-count">{{ counter }}</p>
        <p v-if="step.hint" class="tour-hint">{{ step.hint }}</p>
        <h2 id="tour-title" class="tour-title">{{ step.title }}</h2>
        <p id="tour-body" class="tour-body">{{ step.body }}</p>
        <div class="tour-foot">
          <button v-if="step.last !== 'Finish'" type="button" class="tour-skip" @click="skip">Skip tour</button><span v-else></span>
          <span class="tour-foot-btns"><button type="button" class="tour-btn tour-ghost" @click="back">Back</button><button type="button" class="tour-btn tour-primary" @click="next">{{ step.last || 'Next' }}</button></span>
        </div>
      </template>

      <label v-if="step.remember" class="tour-check"><input type="checkbox" v-model="dontShow"> Don't show again</label>
      <p v-if="step.kind === 'choice'" class="tour-note">You can replay this anytime from the tour icon in the corner.</p>
    </div>
  </template>
</div>
</template>
