<script setup lang="ts">
import { Check, Lock, AlertTriangle } from 'lucide-vue-next'
import type { FlowStep } from '../customerLanguage'
defineProps<{ steps: FlowStep[]; next?: string; detail?: string }>()
const stateLabel: Record<string, string> = { done: 'Done', current: 'In progress', blocked: 'Needs attention', locked: 'Locked', ready: 'Open' }
</script>
<template>
<ol class="step-row" data-tour="steps" aria-label="Steps for this loan file">
  <template v-for="(step, index) in steps" :key="step.id">
    <li v-if="index" class="step-link" :class="{ done: steps[index - 1]?.state === 'done' }" aria-hidden="true"></li>
    <li :data-step="step.id" class="step-card" :class="step.state" :aria-current="step.state === 'current' || step.state === 'blocked' ? 'step' : undefined" :title="step.state === 'locked' ? step.lockReason : step.summary">
      <span class="file-step-index" aria-hidden="true">
        <Check v-if="step.state === 'done'" :size="20" :stroke-width="3" />
        <Lock v-else-if="step.state === 'locked'" :size="17" :stroke-width="2.2" />
        <AlertTriangle v-else-if="step.state === 'blocked'" :size="18" :stroke-width="2.4" />
        <template v-else>{{ step.id }}</template>
      </span>
      <span class="step-row-copy">
        <strong>{{ step.label }}</strong>
        <small>{{ (step.state === 'current' || step.state === 'blocked') && next ? next : stateLabel[step.state] }}</small>
        <span class="sr-only">{{ step.state === 'locked' ? step.lockReason : ((step.state === 'current' || step.state === 'blocked') && detail ? detail : step.summary) }}</span>
      </span>
    </li>
  </template>
</ol>
</template>
