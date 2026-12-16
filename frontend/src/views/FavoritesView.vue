<script setup lang="ts">
import { ref, computed, watch } from 'vue'
import { useRouter } from 'vue-router'
import {
  KitButton,
  KitDialog,
  KitFormField,
  KitPageHeader,
  KitTabs,
  KitTextField,
  confirm,
  formatCount,
  useToast,
} from '@jwill89/shared-components-vue'
import { useApi, getErrorMessage, getFieldError } from '../composables/useApi'
import { useFavoritesStore } from '../stores/favorites'
import { useGalleryStore } from '../stores/gallery'
import { endpoints } from '../api/endpoints'
import type { MediaItem } from '../types'
import FavoriteItems from '../components/FavoriteItems.vue'

/** The list and its page, from the address: the default list's first without them. */
const props = withDefaults(
  defineProps<{
    list?: number
    page?: number
  }>(),
  { list: undefined, page: 1 },
)

const PER_PAGE = 60
/** The most ids one POST /media/by-ids may ask for. */
const BY_IDS_BATCH = 200

const router = useRouter()
const api = useApi()
const favorites = useFavoritesStore()
const store = useGalleryStore()
const toast = useToast()

const items = ref<MediaItem[]>([])
const loading = ref(false)
const loadError = ref<string | null>(null)
const pageCount = ref(1)

// ── Which list (signed in) ───────────────────────────────────────────
const selected = computed(
  () => favorites.lists.find((l) => l.listId === props.list) ?? favorites.defaultList,
)

/** The page's title: the list on screen, or Favorites. */
const title = computed(() => (favorites.isAccount && selected.value?.name) || 'Favorites')

const held = computed(() =>
  favorites.isAccount ? (selected.value?.mediaCount ?? 0) : favorites.count,
)
const tabs = computed(() =>
  favorites.lists.map((l) => ({ key: String(l.listId), label: l.name, count: l.mediaCount })),
)

/** A list of the account's own making, which says how to fill it; the heart fills the others. */
const isOwnList = computed(() => favorites.isAccount && selected.value?.isDefault === false)

const shown = computed(() => ({
  items: items.value,
  // Signed in, the lists arrive after the page opens.
  loading: loading.value || (favorites.isAccount && !selected.value),
  loadError: loadError.value,
  page: props.page,
  pageCount: pageCount.value,
  empty: held.value === 0,
  emptyTitle: isOwnList.value ? 'This list is empty.' : 'No favorites yet.',
  emptyMessage: isOwnList.value
    ? "Add media to it from a media page's list menu."
    : 'Click the heart on any thumbnail or media page to add it here.',
}))

// Only the latest load counts: another list may be picked before the first answers.
let latest = 0

async function load() {
  const turn = ++latest
  loading.value = true
  loadError.value = null
  try {
    const loaded = favorites.isAccount ? await loadList() : await loadLocal()
    if (turn === latest) {
      items.value = loaded.items
      pageCount.value = loaded.pageCount
      // Gallery context for the detail page's previous/next.
      store.lastViewedItemIds = loaded.items.map((i) => i.mediaId)
    }
  } catch (e) {
    if (turn === latest) {
      loadError.value = getErrorMessage(e)
    }
  } finally {
    if (turn === latest) {
      loading.value = false
    }
  }
  // The last item of the last page was taken out of the list.
  if (turn === latest && props.page > pageCount.value) {
    goTo(selected.value?.listId, pageCount.value)
  }
}

async function loadList(): Promise<{ items: MediaItem[]; pageCount: number }> {
  if (!selected.value) {
    return { items: [], pageCount: 1 }
  }
  const { data, total } = await api.getPage<MediaItem[]>(
    endpoints.lists.media(selected.value.listId, {
      limit: PER_PAGE,
      offset: (props.page - 1) * PER_PAGE,
    }),
  )
  const found = data ?? []
  return {
    items: found,
    pageCount: Math.max(1, Math.ceil((total ?? found.length) / PER_PAGE)),
  }
}

/** Signed out: this browser's favorites. */
async function loadLocal(): Promise<{ items: MediaItem[]; pageCount: number }> {
  const ids = favorites.allIds()
  const batches = await Promise.all(
    Array.from({ length: Math.ceil(ids.length / BY_IDS_BATCH) }, (_, n) =>
      api.post<MediaItem[]>(endpoints.media.byIds, {
        ids: ids.slice(n * BY_IDS_BATCH, (n + 1) * BY_IDS_BATCH),
      }),
    ),
  )
  // Newest first, as each batch is: RFC 3339 times sort as text.
  const found = batches
    .flatMap((batch) => batch ?? [])
    .sort((a, b) => {
      if (a.fileTime === b.fileTime) {
        return b.mediaId - a.mediaId
      }
      return a.fileTime > b.fileTime ? -1 : 1
    })
  // Drop favorites that no longer exist.
  favorites.prune(new Set(found.map((i) => i.mediaId)))
  return { items: found, pageCount: 1 }
}

/** Opens one item, its breadcrumb leading back to this page of this list. */
function open(id: number) {
  const here = router.currentRoute.value.fullPath
  store.openedFrom = [{ label: title.value, to: here, icon: 'fa-solid fa-heart' }]
  void router.push({ name: 'media-tags', params: { id } })
}

function goTo(listId: number | undefined, page: number) {
  const isDefault = listId === undefined || listId === favorites.defaultList?.listId
  void router.push({
    name: 'favorites',
    query: { ...(isDefault ? {} : { list: listId }), ...(page > 1 ? { page } : {}) },
  })
}

// Signed in or out while here, the lists arrived, or another list was picked: nothing of the
// one before stays on screen.
watch(
  () => [favorites.isAccount, selected.value?.listId],
  () => {
    items.value = []
    void load()
  },
  { immediate: true },
)
watch(
  () => props.page,
  () => void load(),
)
// A heart clicked on this page changes what it shows.
watch(
  () => favorites.count,
  () => {
    if (!isOwnList.value) {
      void load()
    }
  },
)

// ── Managing lists ───────────────────────────────────────────────────
const nameDialog = ref<'create' | 'rename' | null>(null)
const listName = ref('')
const nameError = ref('')
const savingName = ref(false)
const deleting = ref(false)

function openName(dialog: 'create' | 'rename') {
  listName.value = dialog === 'rename' ? (selected.value?.name ?? '') : ''
  nameError.value = ''
  nameDialog.value = dialog
}

async function saveName() {
  const name = listName.value.trim()
  if (name === '') {
    nameError.value = 'Give the list a name.'
    return
  }
  savingName.value = true
  try {
    if (nameDialog.value === 'create') {
      const list = await favorites.createList(name)
      if (list) {
        goTo(list.listId, 1)
      }
    } else if (selected.value) {
      await favorites.renameList(selected.value.listId, name)
    }
    nameDialog.value = null
  } catch (e) {
    nameError.value = getFieldError(e, 'name') || getErrorMessage(e, 'Could not save the list.')
  } finally {
    savingName.value = false
  }
}

async function deleteList() {
  const list = selected.value
  if (!list) {
    return
  }
  const sure = await confirm({
    title: `Delete the list "${list.name}"?`,
    message: 'The list goes; the media in it stays in the gallery.',
    confirmLabel: 'Delete list',
    danger: true,
  })
  if (!sure) {
    return
  }
  deleting.value = true
  try {
    await favorites.deleteList(list.listId)
    toast.success(`Deleted the list "${list.name}"`)
    goTo(undefined, 1)
  } catch (e) {
    toast.error("Couldn't delete the list", getErrorMessage(e))
  } finally {
    deleting.value = false
  }
}
</script>

<template>
  <div>
    <KitPageHeader
      :title="title"
      :description="held > 0 ? `${formatCount(held)} saved` : undefined"
    >
      <template v-if="favorites.isAccount" #actions>
        <KitButton @click="openName('create')">
          <template #icon><font-awesome-icon icon="fa-solid fa-plus" /></template>
          New list
        </KitButton>
        <KitButton v-if="selected" @click="openName('rename')">Rename</KitButton>
        <KitButton v-if="isOwnList" variant="danger" :loading="deleting" @click="deleteList">
          Delete
        </KitButton>
      </template>
    </KitPageHeader>

    <KitTabs
      v-if="favorites.isAccount && tabs.length > 1"
      :model-value="String(selected?.listId)"
      :tabs="tabs"
      label="Lists"
      @update:model-value="goTo(Number($event), 1)"
    >
      <template v-for="tab in tabs" :key="tab.key" #[tab.key]>
        <FavoriteItems
          v-bind="shown"
          @retry="load"
          @update:page="goTo(selected?.listId, $event)"
          @open="open"
        />
      </template>
    </KitTabs>

    <div v-else class="stack">
      <p v-if="!favorites.isAccount" class="note">
        These favorites live in this browser only.
        <router-link :to="{ name: 'register' }">Create an account</router-link> or
        <router-link :to="{ name: 'login', query: { redirect: '/favorites' } }"
          >sign in</router-link
        >
        to keep them, in lists of your own, on any device.
      </p>
      <FavoriteItems
        v-bind="shown"
        @retry="load"
        @update:page="goTo(selected?.listId, $event)"
        @open="open"
      />
    </div>

    <KitDialog
      :open="nameDialog !== null"
      :title="nameDialog === 'create' ? 'New list' : 'Rename the list'"
      width="narrow"
      submit-label="Save"
      :busy="savingName"
      @update:open="nameDialog = null"
      @submit="saveName"
    >
      <KitFormField v-slot="field" label="Name" :error="nameError" required>
        <KitTextField v-model="listName" v-bind="field" maxlength="60" />
      </KitFormField>
    </KitDialog>
  </div>
</template>
