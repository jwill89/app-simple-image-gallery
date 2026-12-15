<script setup lang="ts">
import { KitCombobox } from '@jwill89/shared-components-vue'
import { computed } from 'vue'
import { useTagSearch } from '../composables/useTagSearch'
import { getCategoryClassById, getCategoryNameById } from '../constants/categories'

/** One of the gallery's tags, searched for by name, inside a KitFormField. */
const props = withDefaults(
  defineProps<{
    id?: string
    describedBy?: string
    invalid?: boolean
    /** Tags never offered, such as the one being migrated. */
    leaveOut?: number[]
  }>(),
  {
    id: undefined,
    describedBy: undefined,
    leaveOut: () => [],
  },
)

const picked = defineModel<number | null>({ required: true })

const { tags, waiting, emptyText, search, searchNow } = useTagSearch(() => props.leaveOut)
const options = computed(() =>
  tags.value.map((tag) => ({ value: tag.tagId, label: tag.tagName, tag })),
)
</script>

<template>
  <KitCombobox
    :id="id"
    v-model="picked"
    :options="options"
    :described-by="describedBy"
    :invalid="invalid"
    search
    :loading="waiting"
    :empty-text="emptyText"
    placeholder="Search for a tag..."
    @search="search"
    @focusin.once="searchNow('')"
  >
    <template #option="{ option }">
      <span class="cluster">
        <span class="tag-chip" :class="getCategoryClassById(option.tag.categoryId)">
          {{ option.label }}
        </span>
        <span>{{ getCategoryNameById(option.tag.categoryId) }}</span>
      </span>
    </template>
  </KitCombobox>
</template>
