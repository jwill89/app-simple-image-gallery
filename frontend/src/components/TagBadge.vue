<script setup lang="ts">
import { computed } from 'vue'
import type { RouteLocationRaw } from 'vue-router'
import { KitIconButton } from '@jwill89/shared-components-vue'
import { getCategoryClassById } from '../constants/categories'

/**
 * A tag in its category's color that can be acted on: its name leads to the media carrying
 * it, or is only words with `plain`, and `removable` adds a button that takes it away.
 */
const props = defineProps<{
  tagId: number
  tagName: string
  categoryId: number
  removable?: boolean
  plain?: boolean
  /** A tag the search leaves out: struck through, and in no category's color. */
  excluded?: boolean
}>()

const emit = defineEmits<{
  remove: [tagId: number]
}>()

// The `media-with-tags` route matches on the tag's name, the same parameter the
// navbar's search builds.
const filterRoute = computed<RouteLocationRaw>(() => ({
  name: 'media-with-tags',
  params: { page: 1, perPage: 40, tags: props.tagName },
}))
</script>

<template>
  <span
    class="tag-chip tag-badge"
    :class="excluded ? ['tag--neutral', 'is-excluded'] : getCategoryClassById(categoryId)"
  >
    <span v-if="plain" class="tag-badge-name">{{ excluded ? `-${tagName}` : tagName }}</span>
    <RouterLink v-else class="tag-badge-name tag-badge-link" :to="filterRoute">
      {{ tagName }}
    </RouterLink>
    <KitIconButton
      v-if="removable"
      :label="`Remove ${tagName}`"
      variant="plain"
      size="small"
      class="tag-badge-remove"
      @click="emit('remove', tagId)"
    >
      <font-awesome-icon icon="fa-solid fa-xmark" />
    </KitIconButton>
  </span>
</template>

<style scoped>
/* Drawn 2rem tall, and pressed over 44 px: the name and the button each reach past the
   chip's top and bottom, which the gap between rows of badges (layout.css) leaves room for. */
.tag-badge {
  --tag-badge-reach: calc((2.75rem - 2rem) / 2);

  min-height: 2rem;
  padding: 0;
  font-size: var(--t-md);
}

.tag-badge-name {
  position: relative;
  min-width: 0;
  padding-inline: 0.6em;
}

.tag-badge-link {
  min-width: 2.75rem;
  color: inherit;
  text-align: center;
  text-decoration: none;
}

.tag-badge-link::after {
  position: absolute;
  inset-block: calc((1lh - 2.75rem) / 2);
  inset-inline: 0;
  content: '';
}

.tag-badge-link:hover {
  text-decoration: underline;
}

.is-excluded .tag-badge-name {
  text-decoration: line-through;
}

/* The kit's small button is laid out 44 px square around its drawn 2rem, so it is let out of
   the chip by the difference. Its cross is the chip's own ink. */
.tag-badge-remove {
  margin: calc(-1 * var(--tag-badge-reach));
  margin-inline-start: calc(-1 * var(--tag-badge-reach) - 0.3em);
  color: inherit;
}
</style>
