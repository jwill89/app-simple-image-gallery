<script setup lang="ts">
import { KitIconButton } from '@jwill89/shared-components-vue'
import TagTermSearch from './TagTermSearch.vue'

/**
 * The navbar's search: its tags by name, as the address holds them, `-name` leaving one out, or
 * `untagged` for the media with no tags, each a chip in the box with the Search button joined
 * to its end. The button that clears the search follows it, then the page's own (its default
 * slot).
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
      <KitIconButton
        v-if="modelValue.length > 0"
        label="Clear search"
        variant="secondary"
        @click="emit('reset')"
      >
        <font-awesome-icon icon="fa-solid fa-xmark" />
      </KitIconButton>
      <slot />
    </template>
  </TagTermSearch>
</template>
