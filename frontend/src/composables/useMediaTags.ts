import { ref } from 'vue'
import { useToast } from '@jwill89/shared-components-vue'
import { useApi, getErrorMessage } from './useApi'
import { useGalleryStore } from '../stores/gallery'
import { endpoints } from '../api/endpoints'
import type { Tag, MediaItem, MediaWithTags } from '../types'

export function useMediaTags() {
  const api = useApi()
  const toast = useToast()
  const store = useGalleryStore()
  const tags = ref<Tag[]>([])
  const mediaItem = ref<MediaItem | null>(null)
  const loading = ref(false)
  /** Why the last load failed; null when it didn't. */
  const loadError = ref<string | null>(null)

  async function fetchMediaAndTags(mediaId: number) {
    loading.value = true
    loadError.value = null

    try {
      // The item and its tags in one request.
      const item = await api.get<MediaWithTags>(endpoints.media.byIdWithTags(mediaId))
      if (item) {
        const { tags: itemTags, ...media } = item
        mediaItem.value = media
        tags.value = itemTags
        store.rememberTags(itemTags)
      } else {
        mediaItem.value = null
        tags.value = []
      }
    } catch (e) {
      loadError.value = getErrorMessage(e)
    } finally {
      loading.value = false
    }
  }

  async function addTags(mediaId: number, tagIds: number[]) {
    try {
      const updatedTags = await api.patch<Tag[]>(endpoints.media.tags(mediaId), { tagIds })
      tags.value = updatedTags ?? []
      // What it implies came along: remembered, so chips can name them.
      store.rememberTags(tags.value)
    } catch (e) {
      toast.error("Couldn't add the tags", getErrorMessage(e))
    }
  }

  async function removeTag(mediaId: number, tagId: number) {
    try {
      const updatedTags = await api.del<Tag[]>(endpoints.media.removeTag(mediaId, tagId))
      tags.value = updatedTags ?? []
    } catch (e) {
      toast.error("Couldn't remove the tag", getErrorMessage(e))
    }
  }

  return { tags, mediaItem, loading, loadError, fetchMediaAndTags, addTags, removeTag }
}
