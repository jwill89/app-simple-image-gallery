<script setup lang="ts">
import { ref, onErrorCaptured } from 'vue'
import { KitErrorState } from '@jwill89/shared-components-vue'
import { getErrorMessage } from '../composables/useApi'

/** Stands in for a page that broke, saying why, until it is tried again. */
const error = ref<string | null>(null)

onErrorCaptured((err) => {
  console.error('A page failed:', err)
  error.value = getErrorMessage(err, 'An unexpected error occurred.')
  return false
})
</script>

<template>
  <slot v-if="error === null" />
  <div v-else class="page">
    <KitErrorState title="Something went wrong" :message="error" @retry="error = null" />
  </div>
</template>
