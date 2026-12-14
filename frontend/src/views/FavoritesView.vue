<script setup lang="ts">
import { ref, computed, onMounted, watch } from 'vue'
import { useRouter } from 'vue-router'
import {
  KitDialog,
  KitEmptyState,
  KitErrorState,
  KitLoadingState,
  KitPageHeader,
  confirm,
  useToast,
} from '@jwill89/shared-components-vue'
import { useApi, getErrorMessage, getFieldError } from '../composables/useApi'
import { useFavoritesStore } from '../stores/favorites'
import { useGalleryStore } from '../stores/gallery'
import { endpoints } from '../api/endpoints'
import type { MediaItem } from '../types'
import GalleryCard from '../components/GalleryCard.vue'
import PaginationBar from '../components/PaginationBar.vue'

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

// ── Which list (signed in) ───────────────────────────────────────────
const selectedId = ref<number | null>(null)
const page = ref(1)
const totalPages = ref(1)
const selected = computed(
  () => favorites.lists.find((l) => l.listId === selectedId.value) ?? favorites.defaultList ?? null,
)
const isEmpty = computed(() =>
  favorites.isAccount ? (selected.value?.mediaCount ?? 0) === 0 : favorites.count === 0,
)
/** How many the list holds, under its name. */
const held = computed(() => {
  const n = favorites.isAccount ? (selected.value?.mediaCount ?? 0) : favorites.count
  return n === 0 ? undefined : `${n.toLocaleString()} saved`
})

async function load() {
  loading.value = true
  loadError.value = null
  try {
    if (favorites.isAccount) {
      await loadList()
    } else {
      await loadLocal()
    }
    // Gallery context for the detail page's previous/next.
    store.lastViewedItemIds = items.value.map((i) => i.mediaId)
  } catch (e) {
    loadError.value = getErrorMessage(e)
  } finally {
    loading.value = false
  }
}

async function loadList() {
  const list = selected.value
  if (!list) {
    items.value = []
    return
  }
  const { data, total } = await api.getPage<MediaItem[]>(
    endpoints.lists.media(list.listId, { limit: PER_PAGE, offset: (page.value - 1) * PER_PAGE }),
  )
  items.value = data ?? []
  totalPages.value = Math.max(1, Math.ceil((total ?? items.value.length) / PER_PAGE))
}

/** Signed out: this browser's favorites. */
async function loadLocal() {
  const ids = favorites.allIds()
  if (ids.length === 0) {
    items.value = []
    return
  }
  const batches = await Promise.all(
    Array.from({ length: Math.ceil(ids.length / BY_IDS_BATCH) }, (_, n) =>
      api.post<MediaItem[]>(endpoints.media.byIds, {
        ids: ids.slice(n * BY_IDS_BATCH, (n + 1) * BY_IDS_BATCH),
      }),
    ),
  )
  // Newest first, as each batch is: RFC 3339 times sort as text.
  items.value = batches
    .flatMap((batch) => batch ?? [])
    .sort((a, b) => {
      if (a.fileTime === b.fileTime) {
        return b.mediaId - a.mediaId
      }
      return a.fileTime > b.fileTime ? -1 : 1
    })
  // Drop favorites that no longer exist.
  favorites.prune(new Set(items.value.map((i) => i.mediaId)))
}

function selectList(listId: number) {
  selectedId.value = listId
  page.value = 1
  void load()
}

function onNavigate(to: number) {
  page.value = to
  void load()
}

function onCardClick(id: number) {
  void router.push({ name: 'media-tags', params: { id } })
}

onMounted(load)
// Signed in or out while here, or the lists arrived after the page opened.
watch(
  () => [favorites.isAccount, favorites.defaultList?.listId],
  () => void load(),
)
// A heart clicked on this page changes what it shows.
watch(
  () => favorites.count,
  () => {
    if (!favorites.isAccount || selected.value?.isDefault) {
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

function openCreate() {
  listName.value = ''
  nameError.value = ''
  nameDialog.value = 'create'
}

function openRename() {
  listName.value = selected.value?.name ?? ''
  nameError.value = ''
  nameDialog.value = 'rename'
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
        selectList(list.listId)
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
    selectedId.value = null
    page.value = 1
    void load()
  } catch (e) {
    toast.error("Couldn't delete the list", getErrorMessage(e))
  } finally {
    deleting.value = false
  }
}
</script>

<template>
  <section class="section">
    <div class="gallery-container">
      <KitPageHeader
        :title="favorites.isAccount ? (selected?.name ?? 'Favorites') : 'Favorites'"
        :description="held"
      >
        <template v-if="favorites.isAccount" #actions>
          <button type="button" class="button is-small" @click="openCreate">
            <span class="icon"><font-awesome-icon icon="fa-solid fa-plus" /></span>
            <span>New list</span>
          </button>
          <button v-if="selected" type="button" class="button is-small" @click="openRename">
            Rename
          </button>
          <button
            v-if="selected && !selected.isDefault"
            type="button"
            class="button is-small is-danger is-outlined"
            :class="{ 'is-loading': deleting }"
            :disabled="deleting"
            @click="deleteList"
          >
            Delete
          </button>
        </template>
      </KitPageHeader>

      <div
        v-if="favorites.isAccount && favorites.lists.length > 1"
        class="list-tabs"
        role="tablist"
      >
        <button
          v-for="list in favorites.lists"
          :key="list.listId"
          type="button"
          role="tab"
          class="button is-small"
          :class="{ 'is-selected': list.listId === selected?.listId }"
          :aria-selected="list.listId === selected?.listId"
          @click="selectList(list.listId)"
        >
          <span>{{ list.name }}</span>
          <span class="list-count">{{ list.mediaCount.toLocaleString() }}</span>
        </button>
      </div>

      <p v-if="!favorites.isAccount" class="favorites-note">
        <span class="icon is-small"><font-awesome-icon icon="fa-solid fa-circle-info" /></span>
        <span>
          These favorites live in this browser only.
          <router-link :to="{ name: 'register' }">Create an account</router-link> or
          <router-link :to="{ name: 'login', query: { redirect: '/favorites' } }"
            >sign in</router-link
          >
          to keep them, in lists of your own, on any device.
        </span>
      </p>

      <KitLoadingState v-if="loading && items.length === 0" class="page-loading" />

      <KitErrorState
        v-else-if="loadError !== null"
        title="Couldn't load your favorites"
        :message="loadError"
        @retry="load"
      />

      <KitEmptyState
        v-else-if="isEmpty"
        :title="
          favorites.isAccount && !selected?.isDefault ? 'This list is empty.' : 'No favorites yet.'
        "
        :message="
          favorites.isAccount && !selected?.isDefault
            ? 'Add media to it from a media page\'s list menu.'
            : 'Click the heart on any thumbnail or media page to add it here.'
        "
      >
        <template #icon><font-awesome-icon icon="fa-regular fa-heart" /></template>
      </KitEmptyState>

      <div v-else>
        <div class="media-grid">
          <GalleryCard
            v-for="item in items"
            :key="item.mediaId"
            :item="item"
            @click="onCardClick"
          />
        </div>
        <PaginationBar
          v-if="favorites.isAccount && totalPages > 1"
          :current-page="page"
          :total-pages="totalPages"
          @navigate="onNavigate"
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
        <div class="field">
          <label class="label" for="list-name">Name</label>
          <input id="list-name" v-model="listName" class="input" maxlength="60" />
          <p v-if="nameError" class="help is-danger" role="alert">{{ nameError }}</p>
        </div>
      </KitDialog>
    </div>
  </section>
</template>

<style scoped>
/* The grid lives in style.css as `.media-grid`, shared with GalleryView. */
.favorites-note {
  max-width: 70ch;
  display: flex;
  align-items: flex-start;
  gap: var(--sp-2);
  font-size: var(--t-sm);
  color: var(--text-3);
  margin-bottom: var(--sp-4);
}

.list-tabs {
  display: flex;
  flex-wrap: wrap;
  gap: var(--sp-1);
  margin-bottom: var(--sp-4);
}

.list-tabs .button.is-selected {
  background: var(--surface-3);
  border-color: var(--border-strong);
}

.list-count {
  margin-left: var(--sp-2);
  color: var(--text-3);
}
</style>
