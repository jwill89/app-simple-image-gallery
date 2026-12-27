<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { KitTermSearch } from '@jwill89/shared-components-vue'
import { useGalleryStore, type Tag } from '../stores/gallery'
import { useTagSearch } from '../composables/useTagSearch'
import { getCategoryClassById } from '../constants/categories'

/**
 * A box that collects tags by name as they are typed, each a chip inside it in its category's
 * colors, with a button joined to its end that acts on them (the kit's KitTermSearch). The
 * `actions` slot joins more buttons after that one, and they all read as one control.
 *
 * `modelValue` holds the tags' names. With `excludable`, a name starting with `-` is a tag to
 * leave out of a search: typing `-` before a name picks it that way, and right-clicking its
 * chip turns it round. With `untagged`, the term `untagged`, the media with no tags, is offered
 * first to what starts it, and stands alone: picking it takes the tags away, and picking a tag
 * takes it away. The address already reserves the name, so no tag of that name is offered.
 */
const props = withDefaults(
  defineProps<{
    modelValue: string[]
    /** What names the box where no KitFormField around it does: "Search tags". */
    label?: string
    /** The box's id and what describes it, from a KitFormField. */
    id?: string
    describedBy?: string
    invalid?: boolean
    /** The ids of tags never offered, such as the ones an item already has. */
    leaveOut?: number[]
    placeholder?: string
    /** The words of the button joined to the box. */
    buttonText?: string
    /** No button: the page acts on each tag picked or removed, as it changes the model. */
    noSubmit?: boolean
    excludable?: boolean
    untagged?: boolean
  }>(),
  {
    label: undefined,
    id: undefined,
    describedBy: undefined,
    leaveOut: () => [],
    placeholder: 'Search tags...',
    buttonText: 'Search',
  },
)

const emit = defineEmits<{
  'update:modelValue': [names: string[]]
  submit: []
}>()

const store = useGalleryStore()

/** The search for the media with no tags, as the address writes it. */
const UNTAGGED = 'untagged'

function isUntagged(name: string): boolean {
  return props.untagged && name === UNTAGGED
}

function isExcluded(name: string): boolean {
  return props.excludable && name.startsWith('-')
}

function tagNamed(name: string): Tag | undefined {
  return store.tagByName(isExcluded(name) ? name.slice(1) : name)
}

// A chip needs its tag's category: look up any tag not seen yet, such as one from the address.
watch(
  () => props.modelValue.join(),
  () =>
    void store.loadTagsByName(
      props.modelValue
        .filter((name) => !isUntagged(name))
        .map((name) => tagNamed(name)?.tagName ?? name.replace(/^-/, '')),
    ),
  { immediate: true },
)

const typed = ref('')
const negating = computed(() => props.excludable && typed.value.trimStart().startsWith('-'))
/** The name typed, without the `-` that leaves a tag out. */
const name = computed(() =>
  (negating.value ? typed.value.trimStart().slice(1) : typed.value).trim(),
)

const {
  tags,
  waiting: searching,
  emptyText,
  search,
} = useTagSearch(() => [
  ...props.leaveOut,
  ...props.modelValue.flatMap((chosen) => tagNamed(chosen)?.tagId ?? []),
])

/** Whether to offer `untagged`: what is typed starts it, and it isn't chosen already. */
const offersUntagged = computed(
  () =>
    props.untagged &&
    !negating.value &&
    name.value !== '' &&
    UNTAGGED.startsWith(name.value.toLowerCase()) &&
    !props.modelValue.includes(UNTAGGED),
)

/** The list opens only once a name is typed, so nothing is offered for an empty box. */
const options = computed<{ value: string; label: string; tag?: Tag }[]>(() =>
  name.value === ''
    ? []
    : [
        ...(offersUntagged.value ? [{ value: UNTAGGED, label: UNTAGGED }] : []),
        ...tags.value
          .filter((tag) => !isUntagged(tag.tagName.toLowerCase()))
          .map((tag) => {
            const value = negating.value ? `-${tag.tagName}` : tag.tagName
            return { value, label: value, tag }
          }),
      ],
)
const waiting = computed(() => name.value !== '' && searching.value)

function onSearch(text: string) {
  typed.value = text
  if (name.value !== '') {
    search(name.value)
  }
}

/** `untagged` stands alone: picked, it replaces the tags; a tag picked after it replaces it. */
function choose(names: string[]) {
  if (!props.untagged || names.length < 2 || !names.includes(UNTAGGED)) {
    emit('update:modelValue', names)
  } else if (props.modelValue.includes(UNTAGGED)) {
    emit(
      'update:modelValue',
      names.filter((other) => other !== UNTAGGED),
    )
  } else {
    emit('update:modelValue', [UNTAGGED])
  }
}

function chipClass(option: { value: string }): string[] | undefined {
  if (isUntagged(option.value)) {
    return ['tag-term', 'tag--neutral']
  }
  const tag = tagNamed(option.value)
  if (!tag) {
    return undefined
  }
  return [
    'tag-term',
    isExcluded(option.value) ? 'tag--neutral' : getCategoryClassById(tag.categoryId),
  ]
}

/** A chip's Remove button names the tag, without the `-` that leaves it out. */
function removeText(label: string): string {
  return `Remove ${isExcluded(label) ? label.slice(1) : label}`
}

function title(chosen: string): string | undefined {
  if (isUntagged(chosen)) {
    return 'The media with no tags'
  }
  if (!props.excludable) {
    return undefined
  }
  const tagName = chosen.replace(/^-/, '')
  return isExcluded(chosen)
    ? `Excluding ${tagName} (right-click to include it)`
    : `Including ${tagName} (right-click to exclude it)`
}

function turnRound(chosen: string) {
  if (!props.excludable || isUntagged(chosen)) {
    return
  }
  const turned = isExcluded(chosen) ? chosen.slice(1) : `-${chosen}`
  emit(
    'update:modelValue',
    props.modelValue.map((other) => (other === chosen ? turned : other)),
  )
}
</script>

<template>
  <KitTermSearch
    :id="id"
    :model-value="modelValue"
    class="tag-terms"
    :label="label"
    :described-by="describedBy"
    :invalid="invalid"
    :options="options"
    :loading="waiting"
    :empty-text="emptyText"
    :placeholder="placeholder"
    :search-text="buttonText"
    :no-submit="noSubmit"
    :chip-class="chipClass"
    :remove-text="removeText"
    @update:model-value="choose"
    @search="onSearch"
    @submit="emit('submit')"
  >
    <template #chip="{ option }">
      <!-- Right-click is a shortcut: typing a leading `-` leaves a tag out from the keyboard. -->
      <!-- eslint-disable-next-line vuejs-accessibility/no-static-element-interactions -- right-click is only a shortcut; the keyboard route is the leading `-` -->
      <span
        :class="{ 'is-excluded': isExcluded(option.value) }"
        :title="title(option.value)"
        @contextmenu.prevent="turnRound(option.value)"
        >{{ option.label }}</span
      >
    </template>
    <template #option="{ option }">
      <span v-if="option.tag" class="tag-chip" :class="getCategoryClassById(option.tag.categoryId)">
        {{ option.label }}
      </span>
      <template v-else>
        <span class="tag-chip tag--neutral">{{ option.label }}</span>
        <span class="tag-terms-note">media with no tags</span>
      </template>
    </template>
    <template #search-icon>
      <slot name="button-icon">
        <font-awesome-icon icon="fa-solid fa-magnifying-glass" />
      </slot>
    </template>
    <template v-if="$slots.actions" #actions>
      <slot name="actions" />
    </template>
  </KitTermSearch>
</template>

<style scoped>
/* The box and the buttons at its end are one control, with one outline: no gaps between them,
   each as tall as the box however many rows its chips take, and a focus ring round them all.
   The kit rings the box alone, which draws the ring's end over the button beside it. */
.tag-terms {
  flex-wrap: nowrap;
  align-items: stretch;
  gap: 0;
  border-radius: var(--kit-radius-md);
}

.tag-terms :deep(.kit-term-search__field) {
  flex: 1 1 auto;
}

.tag-terms :deep(.kit-term-search__actions) {
  flex-wrap: nowrap;
  gap: 0;
}

.tag-terms:has(.kit-term-search__box:focus-within) {
  outline: var(--kit-focus-ring-width) solid var(--kit-focus-ring);
  outline-offset: var(--kit-focus-ring-offset);
}

.tag-terms :deep(.kit-term-search__box:focus-within) {
  outline: none;
}

/* An empty box keeps its text as far from its edge as the other fields do. */
.tag-terms :deep(.kit-term-search__input:first-child) {
  padding-inline-start: var(--sp-2);
}

/* With no tag chosen there is nothing to act on, so the button is a quiet end to the box. The
   kit fades its bright fill instead, a gray slab that shows what is behind it. */
.tag-terms :deep(.kit-term-search__submit:disabled) {
  --kit-button-fill: var(--surface-2);
  --kit-button-ink: var(--text-3);
  --kit-button-edge: var(--kit-control-border);

  opacity: 1;
}

.tag-terms :deep(.kit-term-search__actions > .kit-button) {
  margin-inline-start: calc(-1 * var(--kit-control-border-width));
  border-start-start-radius: 0;
  border-end-start-radius: 0;
}

/* Only the last button rounds the strip's end. */
.tag-terms:has(.kit-term-search__actions > .kit-button) :deep(.kit-term-search__submit),
.tag-terms :deep(.kit-term-search__actions > .kit-button:not(:last-child)) {
  border-start-end-radius: 0;
  border-end-end-radius: 0;
}

/* A joined button's own ring hugs it, over its neighbors' edges rather than under them. */
.tag-terms :deep(.kit-term-search__submit:focus-visible),
.tag-terms :deep(.kit-term-search__actions > .kit-button:focus-visible) {
  position: relative;
  z-index: 1;
  outline-offset: calc(-1 * var(--kit-control-border-width));
}

/* A chip in its tag's category's colors, as a badge is. The category's class (style.css) sits
   in a layer under the kit's, so it can't paint the kit's chip itself: it sets the colors, and
   this rule, in no layer, paints them. */
.tag-terms :deep(.tag-term) {
  border-color: var(--tag-edge, var(--tag-fill));
  background: var(--tag-fill);
  color: var(--tag-on-fill, var(--tag-ink));
}

/* Its Remove button in the chip's own ink. */
.tag-terms :deep(.tag-term .kit-button) {
  color: inherit;
}

.is-excluded {
  text-decoration: line-through;
}

.tag-terms-note {
  margin-inline-start: var(--sp-2);
  color: var(--text-2);
  font-size: var(--t-sm);
}
</style>
