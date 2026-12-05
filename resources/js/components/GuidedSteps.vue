<script setup lang="ts">
import { computed } from 'vue'
import { Check, Lock, AlertTriangle } from 'lucide-vue-next'
import type { FlowStep } from '../customerLanguage'
const props = defineProps<{ steps: FlowStep[]; next?: string; detail?: string; selected?: number }>()
const emit = defineEmits<{ select: [id: number] }>()
const stateLabel: Record<string, string> = { done: 'Done', current: 'In progress', blocked: 'Needs attention', locked: 'Locked', ready: 'Open' }
const active = computed(() => props.selected ?? props.steps.find(s => s.state === 'current' || s.state === 'blocked')?.id ?? 1)
function line(step: FlowStep) {
  if ((step.state === 'current' || step.state === 'blocked') && props.next) return props.next
  if (step.state === 'locked') return 'Step ' + (step.id - 1) + ' first'
  return step.summary || stateLabel[step.state]
}
</script>
<template>
<ol class="step-rail" data-tour="steps" aria-label="Steps for this loan file">
  <li v-for="step in steps" :key="step.id" class="rail-item">
    <button type="button" class="rail-step" :class="[step.state, { selected: step.id === active }]" :data-step="step.id" :data-step-nav="step.id" :aria-current="step.id === active ? 'step' : undefined" :title="step.state === 'locked' ? step.lockReason : (step.summary || undefined)" @click="emit('select', step.id)">
      <span class="file-step-index" aria-hidden="true">
        <Check v-if="step.state === 'done'" :size="16" :stroke-width="3" />
        <Lock v-else-if="step.state === 'locked'" :size="14" :stroke-width="2.2" />
        <AlertTriangle v-else-if="step.state === 'blocked'" :size="16" :stroke-width="2.4" />
        <template v-else>{{ step.id }}</template>
      </span>
      <span class="rail-copy">
        <strong>{{ step.label }}</strong>
        <small>{{ line(step) }}</small>
        <span class="sr-only">{{ step.state === 'locked' ? step.lockReason : ((step.state === 'current' || step.state === 'blocked') && detail ? detail : step.summary) }}</span>
      </span>
    </button>
  </li>
</ol>
</template>
