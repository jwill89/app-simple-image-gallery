<script setup lang="ts">
import { computed, nextTick, ref, useId, useTemplateRef, watch } from 'vue'
import { KitCombobox } from '@jwill89/shared-components-vue'
import { useGalleryStore, type Tag } from '../stores/gallery'
import { useTagSearch } from '../composables/useTagSearch'
import { getCategoryClassById } from '../constants/categories'
import TagBadge from './TagBadge.vue'

/**
 * A box that searches the gallery's tags and collects the ones picked, each shown as a badge.
 *
 * `modelValue` holds tag ids. With `excludable`, a negative id is a tag to leave out of a
 * search: typing `-` before a name picks it that way, and right-clicking its badge turns it
 * round. The kit's KitCombobox knows no such choice, so it is asked for one tag at a time,
 * with none chosen, and the picks are kept and drawn here.
 */
const props = withDefaults(
  defineProps<{
    modelValue: number[]
    /** What names the box where no KitFormField around it does: "Search tags". */
    label?: string
    /** The box's id and what describes it, from a KitFormField. */
    id?: string
    describedBy?: string
    invalid?: boolean
    /** Tags never offered, such as the ones an item already has. */
    excludeTagIds?: number[]
    placeholder?: string
    excludable?: boolean
  }>(),
  {
    label: undefined,
    id: undefined,
    describedBy: undefined,
    excludeTagIds: () => [],
    placeholder: 'Search tags...',
  },
)

const emit = defineEmits<{
  'update:modelValue': [ids: number[]]
  submit: []
}>()

const store = useGalleryStore()
const madeId = useId()
const boxId = computed(() => props.id ?? madeId)
const box = useTemplateRef<HTMLElement>('box')

const typed = ref('')
const negating = computed(() => props.excludable && typed.value.trimStart().startsWith('-'))

const { tags, waiting, emptyText, search, searchNow } = useTagSearch(() => [
  ...props.excludeTagIds,
  ...props.modelValue.map((id) => Math.abs(id)),
])

const options = computed(() =>
  tags.value.map((tag) => ({
    value: negating.value ? -tag.tagId : tag.tagId,
    label: negating.value ? `-${tag.tagName}` : tag.tagName,
    tag,
  })),
)

function onSearch(text: string) {
  typed.value = text
  search(negating.value ? text.trimStart().slice(1) : text)
}

/** The first matches, before anything is typed, once the box is used at all. */
function onFocus(event: FocusEvent) {
  if (event.target instanceof HTMLInputElement && typed.value === '') {
    void searchNow('')
  }
}

// A badge needs its tag's name and category: look up any not seen yet.
watch(
  () => props.modelValue.join(),
  () => void store.loadTagsById(props.modelValue.map((id) => Math.abs(id))),
  { immediate: true },
)

const chosen = computed(() =>
  props.modelValue.flatMap((id) => {
    const tag = store.tagById(Math.abs(id))
    return tag ? [{ id, tag }] : []
  }),
)

function pick(id: number | null) {
  if (id !== null) {
    emit('update:modelValue', [...props.modelValue, id])
  }
}

async function remove(id: number) {
  emit(
    'update:modelValue',
    props.modelValue.filter((other) => other !== id),
  )
  // Its button is gone, so the focus goes back to the box.
  await nextTick()
  box.value?.querySelector('input')?.focus()
}

function turnRound(id: number) {
  emit(
    'update:modelValue',
    props.modelValue.map((other) => (other === id ? -id : other)),
  )
}

function title(id: number, tag: Tag): string | undefined {
  if (!props.excludable) {
    return undefined
  }
  return id < 0
    ? `Excluding ${tag.tagName} (right-click to include it)`
    : `Including ${tag.tagName} (right-click to exclude it)`
}

function isEmptyBox(event: KeyboardEvent): boolean {
  return event.target instanceof HTMLInputElement && event.target.value === ''
}

/** Enter with an option highlighted picks it and never gets here. */
function onEnter(event: KeyboardEvent) {
  if (isEmptyBox(event) && props.modelValue.length > 0) {
    emit('submit')
  }
}

function onBackspace(event: KeyboardEvent) {
  if (isEmptyBox(event)) {
    emit('update:modelValue', props.modelValue.slice(0, -1))
  }
}
</script>

<template>
  <div class="tag-multiselect">
    <div ref="box" class="tag-multiselect-box">
      <label v-if="label" class="visually-hidden" :for="boxId">{{ label }}</label>
      <KitCombobox
        :id="boxId"
        class="tag-multiselect-input"
        :described-by="describedBy"
        :invalid="invalid"
        :model-value="null"
        :options="options"
        search
        :loading="waiting"
        :empty-text="emptyText"
        :placeholder="placeholder"
        @search="onSearch"
        @update:model-value="pick"
        @focusin="onFocus"
        @keydown.enter="onEnter"
        @keydown.backspace="onBackspace"
      >
        <template #option="{ option }">
          <span class="tag-chip" :class="getCategoryClassById(option.tag.categoryId)">
            {{ option.label }}
          </span>
        </template>
      </KitCombobox>
      <slot name="actions" />
    </div>
    <ul v-if="chosen.length > 0" class="tag-cloud" aria-label="Chosen tags">
      <li v-for="{ id: signedId, tag } in chosen" :key="tag.tagId">
        <TagBadge
          :tag-id="tag.tagId"
          :tag-name="tag.tagName"
          :category-id="tag.categoryId"
          :excluded="signedId < 0"
          :title="title(signedId, tag)"
          plain
          removable
          @remove="remove(signedId)"
          @contextmenu.prevent="excludable && turnRound(signedId)"
        />
      </li>
    </ul>
  </div>
</template>

<style scoped>
.tag-multiselect {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-2) var(--sp-3);
  min-width: 0;
}

/* The whole width, with the picks under it, unless what holds it gives it less, which lets
   them sit beside it. */
.tag-multiselect-box {
  display: flex;
  flex: 0 1 var(--tag-multiselect-width, 100%);
  gap: var(--sp-1);
  min-width: 0;
}

.tag-multiselect-input {
  flex: 1 1 0;
}
</style>
