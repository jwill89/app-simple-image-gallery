<script setup lang="ts">
import { computed, watch } from 'vue'
import { KitIconButton } from '@jwill89/shared-components-vue'
import { useGalleryStore } from '../stores/gallery'
import TagMultiSelect from './TagMultiSelect.vue'

/** The navbar's search: its tags by name, as the address holds them, `-name` leaving one out. */
const props = defineProps<{
  modelValue: string[]
}>()

const emit = defineEmits<{
  'update:modelValue': [tags: string[]]
  search: []
  reset: []
}>()

const store = useGalleryStore()

// The search arrives as names (from the URL): look up any tag not seen yet.
watch(
  () => props.modelValue.join(),
  () => void store.loadTagsByName(props.modelValue.map((name) => name.replace(/^-/, ''))),
  { immediate: true },
)

const selectedIds = computed({
  get: () =>
    props.modelValue.flatMap((name) => {
      const negated = name.startsWith('-')
      const tag = store.tagByName(negated ? name.slice(1) : name)
      return tag ? [negated ? -tag.tagId : tag.tagId] : []
    }),
  set: (ids: number[]) => {
    const names = ids.flatMap((id) => {
      const tag = store.tagById(Math.abs(id))
      return tag ? [id < 0 ? `-${tag.tagName}` : tag.tagName] : []
    })
    emit('update:modelValue', names)
  },
})
</script>

<template>
  <TagMultiSelect
    v-model="selectedIds"
    class="tag-search"
    label="Search tags"
    placeholder="Search tags..."
    excludable
    @submit="emit('search')"
  >
    <template v-if="modelValue.length > 0" #actions>
      <KitIconButton label="Search" variant="primary" @click="emit('search')">
        <font-awesome-icon icon="fa-solid fa-magnifying-glass" />
      </KitIconButton>
      <KitIconButton label="Clear search" variant="plain" @click="emit('reset')">
        <font-awesome-icon icon="fa-solid fa-xmark" />
      </KitIconButton>
    </template>
  </TagMultiSelect>
</template>

<style scoped>
.tag-search {
  --tag-multiselect-width: 22rem;
}

/* On a phone the search has the rest of its row to itself. */
@media (width < 641px) {
  .tag-search {
    --tag-multiselect-width: 100%;
  }
}
</style>
