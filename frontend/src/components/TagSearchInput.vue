<script setup lang="ts">
import { KitButton } from '@jwill89/shared-components-vue'
import TagTermSearch from './TagTermSearch.vue'

/**
 * The navbar's search: its tags by name, as the address holds them, `-name` leaving one out, or
 * `untagged` for the media with no tags, each a chip in the box with the Search button joined
 * to its end. Once there is something to clear, Clear all joins on after it.
 */
defineProps<{
  modelValue: string[]
}>()

const emit = defineEmits<{
  'update:modelValue': [tags: string[]]
  search: []
  reset: []
}>()
</script>

<template>
  <TagTermSearch
    :model-value="modelValue"
    class="tag-search"
    label="Search tags"
    placeholder="Search tags..."
    excludable
    untagged
    @update:model-value="emit('update:modelValue', $event)"
    @submit="emit('search')"
  >
    <template #actions>
      <KitButton
        v-if="modelValue.length > 0"
        aria-label="Clear all"
        class="tag-search-clear"
        @click="emit('reset')"
      >
        <template #icon><font-awesome-icon icon="fa-solid fa-xmark" /></template>
        <span class="tag-search-clear-words">Clear all</span>
      </KitButton>
    </template>
  </TagTermSearch>
</template>

<style scoped>
/* Filled a step up from the box and the page, so it is seen beside the bright Search button
   without competing with it. */
.tag-search-clear {
  --kit-button-fill: var(--surface-3);
}

/* On a phone the chips need its words' room, so its cross stands for them. */
@media (width < 768px) {
  .tag-search-clear {
    padding-inline: 0;
  }

  .tag-search-clear-words {
    display: none;
  }
}
</style>
