<script setup lang="ts">
import { computed } from 'vue'
import { getActivePinia } from 'pinia'
import { useAuth } from '../stores/auth'
import { displayZone, formatWhen } from '../time'

const props = defineProps<{ rows: any[] }>()
const auth = getActivePinia() ? useAuth() : null
const zone = computed(() => displayZone(auth?.org?.preferences?.timezone))
const entries = computed(() => props.rows || [])
function when(row: any) {
  return formatWhen(row.created_at, zone.value)
}
</script>

<template>
  <div class="scan-table-wrap">
    <p v-if="!entries.length" class="muted">No entries yet.</p>
    <table v-else class="scan-table">
      <thead>
        <tr><th>Status</th><th>Adapter</th><th>Created at</th></tr>
      </thead>
      <tbody>
        <tr v-for="(row, i) in entries" :key="row.id || i">
          <td>{{ row.status }}</td>
          <td>{{ row.adapter }}</td>
          <td>{{ when(row) }}</td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
