<script setup lang="ts">
const open = defineModel<boolean>({ default: false })
</script>

<template>
  <button type="button" class="advanced-trigger" data-tour="advanced" :aria-expanded="open ? 'true' : 'false'" @click="open = true">Advanced</button>
  <div v-if="open" class="modal-backdrop" @click.self="open = false">
    <section class="modal advanced-modal" v-focus-trap="() => (open = false)" role="dialog" aria-modal="true" aria-labelledby="advanced-title">
      <div class="section-heading">
        <h2 id="advanced-title">Advanced</h2>
        <button type="button" @click="open = false">Close</button>
      </div>
      <div class="advanced-modal-body">
        <slot />
      </div>
    </section>
  </div>
</template>
