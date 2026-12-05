<script setup lang="ts">
import { ref, watch } from 'vue'
import { ChevronDown, Check, Lock, AlertTriangle } from 'lucide-vue-next'

const props = defineProps<{ title: string; hint?: string; open?: boolean; step?: number; state?: string; icon?: any; panel?: boolean }>()
const emit = defineEmits<{ toggle: [open: boolean] }>()
const expanded = ref(!!props.open)
watch(() => props.open, (value) => { if (value !== undefined) expanded.value = value })
function onToggle(event: Event) {
  const el = event.target as HTMLDetailsElement
  if (event.target !== el) return
  expanded.value = el.open
  emit('toggle', el.open)
}
</script>
<template>
<section v-if="panel" class="fold-panel" :class="state ? 'fold-' + state : ''" :data-tour="step ? 'fold-' + step : undefined" :data-panel="step" v-show="open" role="region" :aria-label="title">
  <header class="panel-head">
    <h2>{{ title }}</h2>
    <small v-if="hint" class="fold-chip">{{ hint }}</small>
  </header>
  <div class="panel-body"><slot /></div>
</section>
<details v-else class="fold" :data-tour="step ? 'fold-' + step : undefined" :class="[state ? 'fold-' + state : '', { 'fold-step': step, 'fold-secondary': !step && icon }]" :open="open" @toggle="onToggle">
  <summary :aria-expanded="expanded ? 'true' : 'false'">
    <span v-if="step || icon" class="fold-badge" aria-hidden="true">
      <Check v-if="state === 'done'" :size="17" :stroke-width="3" />
      <Lock v-else-if="state === 'locked'" :size="15" :stroke-width="2.2" />
      <AlertTriangle v-else-if="state === 'blocked'" :size="16" :stroke-width="2.4" />
      <component :is="icon" v-else-if="icon" :size="16" />
      <template v-else>{{ step }}</template>
    </span>
    <span class="fold-copy">
      <strong>{{ title }}</strong>
      <small v-if="hint" class="fold-chip">{{ hint }}</small>
    </span>
    <ChevronDown class="fold-chevron" :size="20" aria-hidden="true" />
  </summary>
  <div class="fold-body"><slot /></div>
</details>
</template>
