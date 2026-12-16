<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import {
  KitAlert,
  KitBreadcrumbs,
  KitButton,
  KitDescriptionItem,
  KitDescriptionList,
  KitDialog,
  KitErrorState,
  KitFormField,
  KitIconButton,
  KitLoadingState,
  KitMenu,
  KitMenuItem,
  KitRadioGroup,
  KitSpinner,
  KitTextField,
  KitTooltip,
  confirm,
  copyText,
  formatBytes,
  openLightbox,
  useToast,
} from '@jwill89/shared-components-vue'
import { useMediaTags } from '../composables/useMediaTags'
import { useGalleryStore, type PlaceCrumb } from '../stores/gallery'
import { useApi, getErrorMessage } from '../composables/useApi'
import { useFavoritesStore } from '../stores/favorites'
import { useAuthStore } from '../stores/auth'
import { useAccountStore } from '../stores/account'
import { endpoints } from '../api/endpoints'
import { takesArrows } from '../keys'
import type { DanbooruFetchResult, Media, Tag } from '../types'
import TagTermSearch from '../components/TagTermSearch.vue'
import TagBadge from '../components/TagBadge.vue'

const props = defineProps<{
  mediaId: number
}>()

const router = useRouter()
const route = useRoute()
const store = useGalleryStore()
const toast = useToast()
const api = useApi()
const favorites = useFavoritesStore()
const { tags, mediaItem, loading, loadError, fetchMediaAndTags, addTags, removeTag } =
  useMediaTags()

const auth = useAuthStore()
const account = useAccountStore()
// The overflow menu's actions (Danbooru import, delete) are an admin's.
const authenticated = computed(() => auth.isAdmin)
const mediaUrl = ref('')
const mediaReady = ref(false)
const selectedTagNames = ref<string[]>([])
const addError = ref('')

// Danbooru fetch modal
const LOOKUPS = [
  {
    value: 'auto' as const,
    label: 'By the file',
    hint: 'Looks for its MD5 hash, then for a picture that looks like it (IQDB).',
  },
  { value: 'post_id' as const, label: 'By the post you name' },
]
const showDanbooruModal = ref(false)
const danbooruMode = ref<'auto' | 'post_id'>('auto')
const danbooruPostId = ref('')
const danbooruFetching = ref(false)
const postIdError = ref('')
/**
 * Import failure — stays in the dialog that caused it, so the reason is still
 * on screen while you change the lookup method and retry. The server's messages
 * here are a sentence or two (credentials, IP allowlist, rate limit), which is
 * more than a toast should carry. Success is the opposite case: the dialog has
 * done its job, so it reports through the toast like every other action.
 */
const danbooruError = ref('')
/** How an import found the Danbooru post its tags came from. */
const FOUND_BY: Record<DanbooruFetchResult['method'], string> = {
  md5: "Matched by the file's MD5 hash.",
  iqdb: 'Matched by IQDB visual similarity.',
  post: 'Taken from the post you named.',
}

// Touch/swipe state
let touchStartX = 0
let touchStartY = 0
let touchStartTime = 0
const SWIPE_THRESHOLD = 50 // min px distance
const SWIPE_MAX_TIME = 400 // max ms for a swipe
const SWIPE_ANGLE_LIMIT = 30 // max degrees from horizontal

const appliedTagIds = computed(() => tags.value.map((t) => t.tagId))

const mediaAltText = computed(() => `Media #${props.mediaId}`)

/**
 * Group the applied tags by category so the "Current Tags" cloud reads as
 * labeled sections (Artist / Copyright / General / Meta …) instead of one flat
 * wall. Categories are ordered by their `sortOrder`; tags are alphabetized
 * within each group.
 */
const groupedTags = computed(() => {
  const sortOrderById = new Map(store.categories.map((c) => [c.categoryId, c.sortOrder]))
  const nameById = new Map(store.categories.map((c) => [c.categoryId, c.categoryName]))
  const groups = new Map<number, { name: string; sortOrder: number; tags: Tag[] }>()

  for (const tag of tags.value) {
    let group = groups.get(tag.categoryId)
    if (!group) {
      group = {
        name: nameById.get(tag.categoryId) ?? 'Other',
        sortOrder: sortOrderById.get(tag.categoryId) ?? Number.MAX_SAFE_INTEGER,
        tags: [],
      }
      groups.set(tag.categoryId, group)
    }
    group.tags.push(tag)
  }

  return [...groups.values()]
    .map((g) => ({
      ...g,
      tags: [...g.tags].sort((a, b) => a.tagName.localeCompare(b.tagName)),
    }))
    .sort((a, b) => a.sortOrder - b.sortOrder || a.name.localeCompare(b.name))
})

/**
 * Short enough to sit on the metadata line without truncating. The full
 * timestamp — weekday, seconds and timezone included — is in the `title`, so
 * the precision is there on demand rather than clipped off the edge.
 */
const formattedDate = computed(() => {
  if (!mediaItem.value?.fileTime) {
    return ''
  }
  return new Date(mediaItem.value.fileTime).toLocaleString(undefined, {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
})

const fullDate = computed(() => {
  if (!mediaItem.value?.fileTime) {
    return ''
  }
  return new Date(mediaItem.value.fileTime).toLocaleString(undefined, {
    weekday: 'long',
    year: 'numeric',
    month: 'long',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    timeZoneName: 'short',
  })
})

const fullPath = computed(() => {
  if (!mediaItem.value) {
    return ''
  }
  return `/media/full/${mediaItem.value.fileName}`
})

const isVideoItem = computed(() => mediaItem.value?.mediaType === 'video')

const dimensions = computed(() => {
  const w = mediaItem.value?.width ?? 0
  const h = mediaItem.value?.height ?? 0
  return w > 0 && h > 0 ? `${w} × ${h}` : ''
})

const formattedDuration = computed(() => {
  const secs = mediaItem.value?.duration ?? 0
  if (!secs || secs <= 0) {
    return ''
  }
  const total = Math.round(secs)
  const h = Math.floor(total / 3600)
  const m = Math.floor((total % 3600) / 60)
  const s = total % 60
  const pad = (n: number) => String(n).padStart(2, '0')
  return h > 0 ? `${h}:${pad(m)}:${pad(s)}` : `${m}:${pad(s)}`
})

const formattedFileSize = computed(() => {
  const bytes = mediaItem.value?.fileSize ?? 0
  return bytes > 0 ? formatBytes(bytes) : ''
})

onMounted(load)
watch(() => props.mediaId, load)

// ── Blocked tags ─────────────────────────────────────────────────────
// Listings leave out what the account blocks; reached directly (a link, the
// arrows), the item asks before showing.
const blockingTags = computed(() => tags.value.filter((t) => account.blockedIds.has(t.tagId)))
const revealed = ref(false)
watch(
  () => props.mediaId,
  () => {
    revealed.value = false
  },
)
const hidden = computed(() => blockingTags.value.length > 0 && !revealed.value)

// ── Lists ────────────────────────────────────────────────────────────
// The heart is the default list; the menu beside it holds the others.
const otherLists = computed(() => favorites.lists.filter((l) => !l.isDefault))
const holding = ref(new Set<number>())

async function loadHolding() {
  holding.value = new Set()
  if (!auth.isSignedIn) {
    return
  }
  try {
    holding.value = new Set((await api.get<number[]>(endpoints.lists.holding(props.mediaId))) ?? [])
  } catch {
    // Only the menu's ticks depend on it.
  }
}
watch([() => props.mediaId, () => auth.isSignedIn], loadHolding, { immediate: true })

async function toggleInList(listId: number) {
  const present = !holding.value.has(listId)
  await favorites.setInList(listId, props.mediaId, present)
  const next = new Set(holding.value)
  if (present) {
    next.add(listId)
  } else {
    next.delete(listId)
  }
  holding.value = next
}

async function load() {
  mediaUrl.value = ''
  mediaReady.value = false
  await fetchMediaAndTags(props.mediaId)
  if (mediaItem.value) {
    mediaUrl.value = `/media/full/${mediaItem.value.fileName}`
  }
}

// This page was reached via the Random action when served under the
// `/random/media/...` route; in that mode we offer a "New Random Media" jump
// instead of a Back button.
const isRandomView = computed(() => route.name === 'media-random')

/** The way back to the listing this item was opened from; from Random or a link, Media. */
const crumbs = computed<PlaceCrumb[]>(() =>
  !isRandomView.value && store.openedFrom.length > 0
    ? store.openedFrom
    : [{ label: 'Media', to: { name: 'media' }, icon: 'fa-solid fa-images' }],
)

function crumbIcon(index: number): string {
  return crumbs.value[index]?.icon ?? 'fa-solid fa-images'
}

function backToGallery() {
  router.back()
}

async function newRandom() {
  try {
    if (store.totalMedia === 0) {
      toast.info('The gallery is empty', 'Upload some media first.')
      return
    }
    const item = await api.get<Media>(endpoints.media.random)
    if (!item) {
      return
    }
    // Clear gallery context (no prev/next for random access) and stay under the
    // `/random/media/...` route so the navbar/breadcrumb keep showing Random.
    store.lastViewedItemIds = []
    void router.replace({ name: 'media-random', params: { id: item.mediaId } })
  } catch (e) {
    toast.error("Couldn't load a random item", getErrorMessage(e))
  }
}

/** The image over the whole screen, which its own click or press asks for. */
function enlarge() {
  openLightbox([
    {
      src: mediaUrl.value,
      alt: mediaAltText.value,
      caption: dimensions.value,
      href: fullPath.value,
    },
  ])
}

async function onAddTags() {
  const ids = selectedTagNames.value.flatMap((name) => store.tagByName(name)?.tagId ?? [])
  if (ids.length === 0) {
    addError.value = 'Pick a tag to add first.'
    return
  }
  await addTags(props.mediaId, ids)
  selectedTagNames.value = []
}
watch([selectedTagNames, () => props.mediaId], () => {
  addError.value = ''
})

// Removing a tag is trivially reversible, so skip a blocking confirm and offer an
// Undo toast instead — far less friction when cleaning up a list. A run of removals
// shares one toast: each stays until it is used or dismissed, and a stack of them
// would cover the tags still to go.
let removedTags: Tag[] = []
let undoToast: string | null = null

function dropUndo() {
  if (undoToast !== null) {
    toast.dismiss(undoToast)
  }
  undoToast = null
  removedTags = []
}

async function onRemoveTag(tagId: number) {
  const { mediaId } = props
  const removed = tags.value.find((t) => t.tagId === tagId)
  await removeTag(mediaId, tagId)
  // Still there when the server refused, which has its own toast.
  if (!removed || appliedTagIds.value.includes(tagId) || mediaId !== props.mediaId) {
    return
  }
  const run = [...removedTags, removed]
  dropUndo()
  removedTags = run
  undoToast = toast.info(
    run.length === 1 ? `Removed the tag "${removed.tagName}"` : `Removed ${run.length} tags`,
    run.length === 1 ? undefined : run.map((t) => t.tagName).join(', '),
    {
      action: {
        label: 'Undo',
        onClick: () => {
          dropUndo()
          void addTags(
            mediaId,
            run.map((t) => t.tagId),
          )
        },
      },
    },
  )
}

// The offer is about the item on screen, so it goes with it.
watch(() => props.mediaId, dropUndo)
onUnmounted(dropUndo)

async function copyHash() {
  const hash = mediaItem.value?.hash
  if (!hash) {
    return
  }
  if (await copyText(hash)) {
    toast.success('Copied the MD5 hash')
  } else {
    toast.error("Couldn't copy the hash", 'The browser refused to use the clipboard.')
  }
}

/** True while the item is being deleted, so a second deletion can't start. */
let deleting = false

async function onDeleteClick() {
  if (deleting) {
    return
  }
  const sure = await confirm({
    title: 'Delete this media item?',
    message: "This removes the file and its tags for good. It can't be undone.",
    confirmLabel: 'Delete',
    danger: true,
  })
  if (sure) {
    deleting = true
    await deleteMedia()
    deleting = false
  }
}

const isVideo = (url: string) => {
  const ext = url.split('.').pop()?.toLowerCase()
  return ext && ['mp4', 'webm', 'mov', 'avi', 'mkv'].includes(ext)
}

const hasGalleryContext = computed(
  () => store.lastViewedItemIds.length > 0 && currentIndex.value >= 0,
)
const currentIndex = computed(() => {
  return store.lastViewedItemIds.indexOf(props.mediaId)
})
const prevId = computed(() => {
  const idx = currentIndex.value
  return idx > 0 ? store.lastViewedItemIds[idx - 1] : null
})
const nextId = computed(() => {
  const idx = currentIndex.value
  return idx >= 0 && idx < store.lastViewedItemIds.length - 1
    ? store.lastViewedItemIds[idx + 1]
    : null
})

function navigatePrev() {
  if (prevId.value != null) {
    void router.replace({ name: 'media-tags', params: { id: prevId.value } })
  }
}

function navigateNext() {
  if (nextId.value != null) {
    void router.replace({ name: 'media-tags', params: { id: nextId.value } })
  }
}

async function deleteMedia() {
  try {
    await api.del(endpoints.media.byId(props.mediaId))
    toast.success(`Deleted media #${props.mediaId}`)

    // Remove from the gallery navigation list so arrow keys don't land on a dead item
    const idx = store.lastViewedItemIds.indexOf(props.mediaId)
    if (idx >= 0) {
      store.lastViewedItemIds.splice(idx, 1)
    }

    // Refresh totals since we removed an item
    await store.refreshTotals()

    // Navigate to the next item if available, otherwise go back
    if (nextId.value != null) {
      void router.replace({ name: 'media-tags', params: { id: nextId.value } })
    } else if (prevId.value != null) {
      void router.replace({ name: 'media-tags', params: { id: prevId.value } })
    } else {
      router.back()
    }
  } catch (e) {
    toast.error("Couldn't delete the media item", getErrorMessage(e))
  }
}

function openDanbooruModal() {
  danbooruMode.value = 'auto'
  danbooruPostId.value = ''
  postIdError.value = ''
  danbooruError.value = ''
  showDanbooruModal.value = true
}

async function fetchDanbooruTags() {
  danbooruFetching.value = true
  postIdError.value = ''
  danbooruError.value = ''

  try {
    const payload: Record<string, number> = {}
    if (danbooruMode.value === 'post_id') {
      const id = parseInt(danbooruPostId.value.trim(), 10)
      if (!id || id <= 0) {
        postIdError.value = 'Give the number of a Danbooru post.'
        danbooruFetching.value = false
        return
      }
      payload.danbooruPostId = id
    }

    const data = await api.post<DanbooruFetchResult>(
      endpoints.media.danbooruTags(props.mediaId),
      payload,
    )
    if (!data) {
      throw new Error('No response from Danbooru import')
    }

    tags.value = data.tags
    store.rememberTags(data.tags)
    const created = data.tagsCreated > 0 ? ` ${data.tagsCreated} of them are new.` : ''
    toast.success(
      `Applied ${data.tagsApplied} tag${data.tagsApplied === 1 ? '' : 's'} from Danbooru`,
      `${FOUND_BY[data.method]}${created}`,
    )
  } catch (e) {
    // Reported in the dialog, not as a toast — one message, in the place you
    // can act on it.
    danbooruError.value = getErrorMessage(e, 'Failed to fetch tags from Danbooru.')
  } finally {
    danbooruFetching.value = false
  }
}

// ── Keyboard navigation ────────────────────────────────────

function onGlobalKeydown(e: KeyboardEvent) {
  if (takesArrows(e)) {
    return
  }
  if (e.key === 'ArrowLeft') {
    navigatePrev()
  } else if (e.key === 'ArrowRight') {
    navigateNext()
  }
}

onMounted(() => {
  window.addEventListener('keydown', onGlobalKeydown)
})
onUnmounted(() => {
  window.removeEventListener('keydown', onGlobalKeydown)
})

// ── Touch/swipe navigation for mobile ──────────────────────

function onTouchStart(e: TouchEvent) {
  const touch = e.touches.item(0)
  if (e.touches.length !== 1 || !touch) {
    return
  }
  touchStartX = touch.clientX
  touchStartY = touch.clientY
  touchStartTime = Date.now()
}

function onTouchEnd(e: TouchEvent) {
  const touch = e.changedTouches.item(0)
  if (e.changedTouches.length !== 1 || !touch) {
    return
  }

  const dx = touch.clientX - touchStartX
  const dy = touch.clientY - touchStartY
  const elapsed = Date.now() - touchStartTime

  // Must be fast enough and far enough horizontally
  if (elapsed > SWIPE_MAX_TIME || Math.abs(dx) < SWIPE_THRESHOLD) {
    return
  }

  // Must be mostly horizontal (not a scroll gesture)
  const angle = Math.abs(Math.atan2(dy, dx) * (180 / Math.PI))
  if (angle > SWIPE_ANGLE_LIMIT && angle < 180 - SWIPE_ANGLE_LIMIT) {
    return
  }

  if (dx < 0) {
    navigateNext() // swipe left → next
  } else {
    navigatePrev() // swipe right → prev
  }
}
</script>

<template>
  <div>
    <KitBreadcrumbs :crumbs="crumbs">
      <template #crumb-icon="{ index }"><font-awesome-icon :icon="crumbIcon(index)" /></template>
    </KitBreadcrumbs>
    <h1 class="visually-hidden">{{ mediaAltText }}</h1>
    <KitLoadingState v-if="loading && !mediaItem" class="page-loading" />
    <div v-else-if="loadError !== null && !mediaItem" class="stack">
      <KitErrorState title="Couldn't load this media item" :message="loadError" @retry="load" />
      <div class="cluster cluster-center">
        <KitButton @click="backToGallery">
          <template #icon><font-awesome-icon icon="fa-solid fa-backward" /></template>
          Back to the gallery
        </KitButton>
      </div>
    </div>
    <div v-else class="media-page">
      <div class="media-page-item">
        <KitAlert v-if="hidden" tone="warning" title="Hidden by your blocked tags" live>
          It's tagged
          {{ blockingTags.map((t) => t.tagName).join(', ') }}, which you block.
          <template #actions>
            <KitButton size="small" @click="revealed = true">Show it anyway</KitButton>
          </template>
        </KitAlert>
        <figure
          v-else
          class="media-figure"
          @touchstart.passive="onTouchStart"
          @touchend.passive="onTouchEnd"
        >
          <div v-if="!mediaReady" class="media-placeholder"><KitSpinner /></div>
          <!-- eslint-disable-next-line vuejs-accessibility/media-has-caption -- uploaded videos come without caption files, so there is no track to offer -->
          <video
            v-if="mediaUrl && isVideo(mediaUrl)"
            controls
            :src="mediaUrl"
            :class="['media-fade', { 'is-loaded': mediaReady, 'thumb-blur': store.blurThumbnails }]"
            @loadeddata="mediaReady = true"
          />
          <!-- Enlarging the media is the primary verb on this page, so the
               image itself is the control. Videos keep their own controls,
               so only images open the lightbox. -->
          <button
            v-else-if="mediaUrl"
            type="button"
            class="media-enlarge"
            :aria-label="`Enlarge ${mediaAltText}`"
            @click="enlarge"
          >
            <img
              :src="mediaUrl"
              :alt="mediaAltText"
              :class="[
                'media-fade',
                { 'is-loaded': mediaReady, 'thumb-blur': store.blurThumbnails },
              ]"
              @load="mediaReady = true"
            />
          </button>
        </figure>
      </div>

      <div class="stack stack-loose">
        <!-- Toolbar: navigation on the left, actions on the right -->
        <div class="cluster cluster-spread">
          <div class="cluster">
            <KitButton v-if="isRandomView" @click="newRandom">
              <template #icon><font-awesome-icon icon="fa-solid fa-shuffle" /></template>
              New random media
            </KitButton>
            <KitButton v-else @click="backToGallery">
              <template #icon><font-awesome-icon icon="fa-solid fa-backward" /></template>
              Back
            </KitButton>
            <template v-if="hasGalleryContext">
              <KitTooltip text="← or swipe right">
                <KitIconButton
                  label="Previous media"
                  variant="secondary"
                  :disabled="prevId == null"
                  @click="navigatePrev"
                >
                  <font-awesome-icon icon="fa-solid fa-arrow-left" />
                </KitIconButton>
              </KitTooltip>
              <KitTooltip text="→ or swipe left">
                <KitIconButton
                  label="Next media"
                  variant="secondary"
                  :disabled="nextId == null"
                  @click="navigateNext"
                >
                  <font-awesome-icon icon="fa-solid fa-arrow-right" />
                </KitIconButton>
              </KitTooltip>
            </template>
          </div>
          <div class="cluster">
            <KitButton
              class="media-favorite"
              :pressed="favorites.isFavorite(mediaId)"
              @click="favorites.toggle(mediaId)"
            >
              <template #icon="{ pressed }">
                <font-awesome-icon :icon="pressed ? 'fa-solid fa-heart' : 'fa-regular fa-heart'" />
              </template>
              Favorite
            </KitButton>

            <KitMenu v-if="auth.isSignedIn" label="Add to a list">
              <template #trigger-icon><font-awesome-icon icon="fa-solid fa-list-check" /></template>
              <KitMenuItem
                v-for="list in otherLists"
                :key="list.listId"
                @select="toggleInList(list.listId)"
              >
                <template #icon>
                  <font-awesome-icon
                    :icon="
                      holding.has(list.listId) ? 'fa-solid fa-square-check' : 'fa-regular fa-square'
                    "
                  />
                </template>
                {{ list.name
                }}<span v-if="holding.has(list.listId)" class="visually-hidden"> (in it)</span>
              </KitMenuItem>
              <KitMenuItem :to="{ name: 'favorites' }">
                <template #icon><font-awesome-icon icon="fa-solid fa-folder-plus" /></template>
                {{ otherLists.length === 0 ? 'Make a list…' : 'Manage lists…' }}
              </KitMenuItem>
            </KitMenu>

            <!-- Less-used / destructive admin actions live behind an overflow
                 menu so they're not one stray click away. -->
            <KitMenu v-if="authenticated" label="More actions">
              <KitMenuItem @select="openDanbooruModal">
                <template #icon><font-awesome-icon icon="fa-solid fa-cloud-arrow-down" /></template>
                Fetch tags…
              </KitMenuItem>
              <KitMenuItem danger @select="onDeleteClick">
                <template #icon><font-awesome-icon icon="fa-solid fa-trash" /></template>
                Delete media…
              </KitMenuItem>
            </KitMenu>
          </div>
        </div>

        <KitDescriptionList class="media-facts">
          <KitDescriptionItem v-if="dimensions" term="Dimensions">{{
            dimensions
          }}</KitDescriptionItem>
          <KitDescriptionItem v-if="formattedDuration" term="Duration">{{
            formattedDuration
          }}</KitDescriptionItem>
          <KitDescriptionItem v-if="formattedFileSize" term="Size">{{
            formattedFileSize
          }}</KitDescriptionItem>
          <KitDescriptionItem term="Added">
            <span :title="fullDate">{{ formattedDate }}</span>
          </KitDescriptionItem>
          <KitDescriptionItem term="MD5">
            <code>{{ mediaItem?.hash }}</code>
            <KitIconButton
              label="Copy MD5 hash"
              variant="plain"
              size="small"
              class="media-copy"
              @click="copyHash"
            >
              <font-awesome-icon icon="fa-regular fa-copy" />
            </KitIconButton>
          </KitDescriptionItem>
          <KitDescriptionItem term="File">
            <a :href="fullPath" target="_blank"
              >Open the full {{ isVideoItem ? 'video' : 'image' }}
              <font-awesome-icon icon="fa-solid fa-up-right-from-square" size="xs"
            /></a>
          </KitDescriptionItem>
        </KitDescriptionList>

        <KitFormField v-slot="field" label="Add tags" hint="As many as you like." :error="addError">
          <TagTermSearch
            v-model="selectedTagNames"
            v-bind="field"
            :leave-out="appliedTagIds"
            placeholder="Search tags to add..."
            button-text="Add"
            @submit="onAddTags"
          >
            <template #button-icon><font-awesome-icon icon="fa-solid fa-plus" /></template>
          </TagTermSearch>
        </KitFormField>

        <section class="stack" aria-labelledby="current-tags">
          <h2 id="current-tags" class="section-title">Current Tags</h2>
          <p v-if="tags.length === 0" class="note">No tags applied yet.</p>
          <div v-for="group in groupedTags" v-else :key="group.name" class="stack stack-tight">
            <h3 class="eyebrow">{{ group.name }}</h3>
            <ul class="tag-cloud">
              <li v-for="tag in group.tags" :key="tag.tagId">
                <TagBadge
                  :tag-id="tag.tagId"
                  :tag-name="tag.tagName"
                  :category-id="tag.categoryId"
                  :removable="authenticated"
                  @remove="onRemoveTag"
                />
              </li>
            </ul>
          </div>
        </section>
      </div>
    </div>

    <KitDialog
      v-model:open="showDanbooruModal"
      title="Fetch tags from Danbooru"
      submit-label="Fetch tags"
      cancel-label="Close"
      :busy="danbooruFetching"
      @submit="fetchDanbooruTags"
    >
      <KitFormField v-slot="field" label="How to find the post" group>
        <KitRadioGroup
          v-model="danbooruMode"
          v-bind="field"
          :options="LOOKUPS"
          :disabled="danbooruFetching"
        />
      </KitFormField>

      <KitFormField
        v-if="danbooruMode === 'post_id'"
        v-slot="field"
        label="Post number"
        :error="postIdError"
        hint="The number at the end of the post's address: danbooru.donmai.us/posts/1234567."
        required
      >
        <KitTextField
          v-model="danbooruPostId"
          v-bind="field"
          inputmode="numeric"
          :disabled="danbooruFetching"
        />
      </KitFormField>

      <KitAlert v-if="danbooruError" tone="error" title="Import failed" live>
        {{ danbooruError }}
      </KitAlert>

      <template #submit-icon>
        <font-awesome-icon icon="fa-solid fa-cloud-arrow-down" />
      </template>
    </KitDialog>
  </div>
</template>

<style scoped>
/* The item and what is known of it, side by side where there is room. */
.media-page {
  display: grid;
  gap: var(--sp-5);
}

@media (width >= 769px) {
  .media-page {
    grid-template-columns: minmax(0, 3fr) minmax(0, 2fr);
  }
}

.media-page-item {
  min-width: 0;
}

/* As large as it is, up to the width of its column. */
.media-figure {
  width: fit-content;
  max-width: 100%;
  margin: 0;
  filter: drop-shadow(0 4px 12px rgb(0 0 0 / 45%));
}

.media-figure img,
.media-figure video {
  display: block;
  max-width: 100%;
  height: auto;
}

.media-enlarge {
  display: block;
  max-width: 100%;
  padding: 0;
  border: 0;
  background: none;
  cursor: zoom-in;
}

.media-enlarge:focus-visible {
  outline-offset: 3px;
}

.media-placeholder {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 20rem;
  max-width: 100%;
  min-height: 300px;
  border-radius: 6px;
  background: rgb(255 255 255 / 3%);
  color: var(--text-2);
  font-size: var(--t-xl);
}

.media-fade {
  opacity: 0;
  transition: opacity 0.3s ease;
}

.media-fade.is-loaded {
  opacity: 1;
}

@media (prefers-reduced-motion: reduce) {
  .media-fade {
    transition: none;
  }
}

/* A favorite's heart is its own color, not a state's. */
.media-favorite {
  --kit-button-hover: color-mix(in srgb, var(--fav) 12%, var(--surface-2));
}

.media-favorite[aria-pressed='true'] {
  --kit-button-fill: transparent;
  --kit-button-edge: color-mix(in srgb, var(--fav) 45%, transparent);

  color: var(--fav);
}

.media-facts {
  font-size: var(--t-md);
  font-variant-numeric: tabular-nums;
}

/* Pressed over 44 px, which would push the rows apart. */
.media-copy {
  margin-block: -0.75rem;
  vertical-align: middle;
}
</style>
