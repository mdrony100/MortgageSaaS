<script setup lang="ts">
import { computed } from 'vue'
import { getActivePinia } from 'pinia'
import DataPanel from './DataPanel.vue'
import { useAuth } from '../stores/auth'
import { displayZone, formatWhen } from '../time'

defineProps<{
  file: any
  activity: any[]
  history: any[]
  note: string
  visibility: string
  busy: boolean
  error?: string
  success?: string
}>()

const emit = defineEmits<{
  'update:note': [string]
  'update:visibility': [string]
  save: []
}>()

const auth = getActivePinia() ? useAuth() : null
const zone = computed(() => displayZone(auth?.org?.preferences?.timezone))
function stamped(n: any) {
  const when = formatWhen(n.created_at, zone.value)
  return `Member ${n.user_id}${when ? ' · ' + when : ''}`
}
</script>

<template>
  <div class="notes-audit">
    <p v-if="error" role="alert" class="alert error">{{ error }}</p>
    <p v-if="success" role="status" class="alert success">{{ success }}</p>
    <article v-for="n in file.notes" :key="n.id || n.created_at" class="note-card">
      <span class="badge">{{ n.visibility }}</span>
      <p>{{ n.body }}</p>
      <small>{{ stamped(n) }}</small>
    </article>
    <p v-if="!file.notes?.length">No shared file notes yet.</p>
    <form v-if="auth?.membership?.role !== 'viewer'" class="form-stack" @submit.prevent="emit('save')">
      <label>Shared file note
        <textarea :value="note" maxlength="5000" required @input="emit('update:note', ($event.target as HTMLTextAreaElement).value)" />
      </label>
      <label v-if="file.permissions?.review">Visibility
        <select :value="visibility" @change="emit('update:visibility', ($event.target as HTMLSelectElement).value)">
          <option value="shared">Shared with authorized file users</option>
          <option value="internal">Internal reviewers only</option>
        </select>
      </label>
      <button :disabled="busy">Save file note</button>
    </form>
    <h3>Authorized file activity</h3>
    <DataPanel :data="activity" />
    <template v-if="file.permissions?.review">
      <h3>Reviewer history</h3>
      <DataPanel :data="history" />
    </template>
  </div>
</template>
