<script setup lang="ts">
import { useRouter } from 'vue-router'
import {
  KitEmptyState,
  KitErrorState,
  KitLoadingState,
  KitPagination,
} from '@jwill89/shared-components-vue'
import type { MediaItem } from '../types'
import GalleryCard from './GalleryCard.vue'

/** What one list of favorites holds, a page of it at a time, or why it shows nothing. */
defineProps<{
  items: MediaItem[]
  loading: boolean
  loadError: string | null
  page: number
  pageCount: number
  /** Whether the list is empty, and what to say of it when it is. */
  empty: boolean
  emptyTitle: string
  emptyMessage: string
}>()

defineEmits<{
  retry: []
  'update:page': [page: number]
}>()

const router = useRouter()

function open(id: number) {
  void router.push({ name: 'media-tags', params: { id } })
}
</script>

<template>
  <KitLoadingState v-if="loading && items.length === 0" class="page-loading" />

  <KitErrorState
    v-else-if="loadError !== null"
    title="Couldn't load your favorites"
    :message="loadError"
    @retry="$emit('retry')"
  />

  <KitEmptyState v-else-if="empty" :title="emptyTitle" :message="emptyMessage">
    <template #icon><font-awesome-icon icon="fa-regular fa-heart" /></template>
  </KitEmptyState>

  <div v-else class="stack">
    <div class="media-grid">
      <GalleryCard v-for="item in items" :key="item.mediaId" :item="item" @click="open" />
    </div>
    <KitPagination
      :page="page"
      :page-count="pageCount"
      label="Pages of favorites"
      @update:page="$emit('update:page', $event)"
    />
  </div>
</template>
