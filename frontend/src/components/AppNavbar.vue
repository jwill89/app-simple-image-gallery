<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import {
  KitButton,
  KitDialog,
  KitFormField,
  KitIconButton,
  KitMenu,
  KitMenuItem,
  KitSelect,
  KitTextField,
  useToast,
} from '@jwill89/shared-components-vue'
import { useGalleryStore } from '../stores/gallery'
import { useApi, getErrorMessage, getFieldError } from '../composables/useApi'
import { useFavoritesStore } from '../stores/favorites'
import { useAuthStore } from '../stores/auth'
import { useAccountStore } from '../stores/account'
import { endpoints } from '../api/endpoints'
import { pageSize } from '../constants/paging'
import type { Media, SavedSearch } from '../types'
import TagSearchInput from './TagSearchInput.vue'
import ThemeMenu from './ThemeMenu.vue'

const router = useRouter()
const route = useRoute()
const store = useGalleryStore()
const api = useApi()
const favorites = useFavoritesStore()
const toast = useToast()
const auth = useAuthStore()
const account = useAccountStore()

/** Whether the folded links are open, below the width that shows them in the bar. */
const linksOpen = ref(false)
const selectedTags = ref<string[]>([])
const perPage = ref(40)

// The bar is opaque, so nothing shows through it — but with infinite scroll the
// media passes underneath continuously, and a flat 1px border isn't enough
// separation at the moment a bright thumbnail slides under. Elevation is added
// only once there's something to sit above.
const scrolled = ref(false)
function onWindowScroll() {
  scrolled.value = window.scrollY > 4
}
onMounted(() => {
  window.addEventListener('scroll', onWindowScroll, { passive: true })
  onWindowScroll()
})
onUnmounted(() => window.removeEventListener('scroll', onWindowScroll))

// A media detail page reached via Random lives under the `/random/media/...`
// route (name `media-random`), so it counts as the Random destination.
const isRandomActive = computed(() => route.name === 'media-random')
const isMediaActive = computed(() => {
  const name = route.name as string
  return name === 'media' || name === 'media-with-tags' || name === 'media-tags'
})
const isTagsActive = computed(() => {
  const name = route.name as string
  return (
    name === 'tags' ||
    name === 'tag-categories' ||
    name === 'danbooru-rules' ||
    name === 'tag-implications'
  )
})
const isFavoritesActive = computed(() => route.name === 'favorites')
// Upload and Duplicates have no nav items of their own — they live in the
// account menu, so there's nothing to mark as selected.

// Declared per route rather than derived from a chain of negations — a chain
// would leave the per-page select and infinite-scroll toggle live and
// clickable on /favorites (which has no pagination) and on the 404 page.
const showBlurToggle = computed(() => route.meta.showBlur === true)
const showViewMode = computed(() => route.meta.showViewMode === true)

/**
 * Items-per-page and infinite scroll express one decision, so they are one
 * control. `0` is the continuous sentinel in the select only — the store holds
 * the real boolean.
 */
const CONTINUOUS = 0
const VIEW_MODES = [
  ...[15, 30, 40, 60, 100].map((value) => ({ value, label: `${String(value)} per page` })),
  { value: CONTINUOUS, label: 'Continuous scroll' },
]
const viewMode = computed({
  get: () => (store.infiniteScroll ? CONTINUOUS : perPage.value),
  set: (value: number) => {
    const wantContinuous = value === CONTINUOUS
    if (wantContinuous !== store.infiniteScroll) {
      store.toggleInfiniteScroll()
    }
    if (!wantContinuous) {
      perPage.value = value
      onPerPageChange()
    }
  },
})

// Real hrefs make the nav links focusable and openable in a new tab. A plain
// click still goes through the handlers below, which also reset navbar state.
const mediaHref = computed(
  () => router.resolve({ name: 'media', params: { page: 1, perPage: perPage.value } }).href,
)

function navigateMedia() {
  selectedTags.value = []
  // Force a fresh top-of-list load even if the kept-alive gallery is already
  // mounted at a scrolled infinite-scroll position.
  store.resetGallery()
  void router.push({ name: 'media', params: { page: 1, perPage: perPage.value } })
  linksOpen.value = false
}

async function navigateRandom() {
  try {
    if (store.totalMedia === 0) {
      toast.info('The gallery is empty', 'Upload some media first.')
      return
    }
    const item = await api.get<Media>(endpoints.media.random)
    if (!item) {
      return
    }

    // Clear gallery context so arrow keys are disabled for random access
    store.lastViewedItemIds = []
    void router.push({ name: 'media-random', params: { id: item.mediaId } })
  } catch (e) {
    toast.error("Couldn't load a random item", getErrorMessage(e))
  }
}

// Back here once signed in, unless "here" is the sign-in or sign-up page.
const signInLink = computed(() => ({
  name: 'login',
  query: route.name === 'login' || route.name === 'register' ? {} : { redirect: route.fullPath },
}))

async function signOut() {
  try {
    await auth.signOut()
    toast.success('Signed out')
  } catch (e) {
    toast.error("Couldn't sign out", getErrorMessage(e))
  }
}

// ── Saved searches ───────────────────────────────────────────────────
/** The search on screen, as a saved search keeps it ("cat,-dog", or "untagged"). */
const currentQuery = computed(() =>
  route.name === 'media-with-tags' && typeof route.params.tags === 'string'
    ? route.params.tags
    : '',
)
const showSearches = computed(
  () => auth.isSignedIn && (account.searches.length > 0 || currentQuery.value !== ''),
)
const saveOpen = ref(false)
const saveName = ref('')
const saveError = ref('')
const saving = ref(false)

function searchLink(search: SavedSearch) {
  return {
    name: 'media-with-tags',
    params: { page: 1, perPage: perPage.value, tags: search.query },
  }
}

function openSaveSearch() {
  saveName.value = currentQuery.value === 'untagged' ? 'Untagged' : currentQuery.value
  saveError.value = ''
  saveOpen.value = true
}

async function saveSearch() {
  const name = saveName.value.trim()
  if (name === '') {
    saveError.value = 'Give the search a name.'
    return
  }
  saving.value = true
  try {
    await account.saveSearch(name, currentQuery.value)
    saveOpen.value = false
    toast.success(`Saved the search "${name}"`)
  } catch (e) {
    saveError.value = getFieldError(e, 'name') || getErrorMessage(e, 'Could not save the search.')
  } finally {
    saving.value = false
  }
}

function searchWithTags() {
  if (selectedTags.value.length === 0) {
    return
  }
  void router.push({
    name: 'media-with-tags',
    params: { page: 1, perPage: perPage.value, tags: selectedTags.value.join(',') },
  })
}

function resetSearch() {
  selectedTags.value = []
  void router.push({ name: 'media', params: { page: 1, perPage: perPage.value } })
}

const isUntaggedActive = computed(() => route.params.tags === 'untagged')

function toggleUntagged() {
  if (isUntaggedActive.value) {
    resetSearch()
    return
  }
  selectedTags.value = []
  void router.push({
    name: 'media-with-tags',
    params: { page: 1, perPage: perPage.value, tags: 'untagged' },
  })
}

function onPerPageChange() {
  if (isUntaggedActive.value) {
    void router.push({
      name: 'media-with-tags',
      params: { page: 1, perPage: perPage.value, tags: 'untagged' },
    })
  } else if (selectedTags.value.length > 0) {
    void router.push({
      name: 'media-with-tags',
      params: { page: 1, perPage: perPage.value, tags: selectedTags.value.join(',') },
    })
  } else {
    void router.push({ name: 'media', params: { page: 1, perPage: perPage.value } })
  }
}

// Sync auth state and route params on navigation
router.afterEach((to) => {
  linksOpen.value = false
  if (to.params.tags && to.params.tags !== 'untagged') {
    const tagsParam = to.params.tags as string
    selectedTags.value = tagsParam
      .split(',')
      .map((t) => t.trim())
      .filter(Boolean)
  } else if (!to.name?.toString().includes('with-tags') || to.params.tags === 'untagged') {
    selectedTags.value = []
  }
  if (to.params.perPage !== '') {
    const pp = Number(to.params.perPage)
    // `0` in the URL is not a page size: infinite scroll lives in the store, and
    // `0` exists only as the select's sentinel. Falling back to 40 keeps the
    // select from rendering blank.
    perPage.value = pageSize(pp)
  }
})
</script>

<template>
  <nav class="app-nav" :class="{ 'is-scrolled': scrolled }" aria-label="main-menu">
    <KitIconButton
      label="Menu"
      variant="plain"
      class="app-nav-burger"
      :aria-expanded="linksOpen"
      aria-controls="app-nav-links"
      @click="linksOpen = !linksOpen"
    >
      <font-awesome-icon :icon="linksOpen ? 'fa-solid fa-xmark' : 'fa-solid fa-bars'" />
    </KitIconButton>

    <!-- Only the destinations fold behind the menu button. -->
    <div id="app-nav-links" class="app-nav-links" :class="{ 'is-open': linksOpen }">
      <a
        :href="mediaHref"
        class="app-nav-link"
        :aria-current="isMediaActive ? 'page' : undefined"
        @click.prevent="navigateMedia"
      >
        <font-awesome-icon icon="fa-solid fa-images" />
        Media
      </a>

      <!-- An action, not a destination: there's no URL to link to until the
           random item has been fetched. -->
      <button
        type="button"
        class="app-nav-link"
        :class="{ 'is-current': isRandomActive }"
        @click="navigateRandom"
      >
        <font-awesome-icon icon="fa-solid fa-shuffle" />
        Random
      </button>

      <RouterLink
        :to="{ name: 'tags' }"
        class="app-nav-link"
        :aria-current="isTagsActive ? 'page' : undefined"
      >
        <font-awesome-icon icon="fa-solid fa-tags" />
        Tags
      </RouterLink>

      <RouterLink
        :to="{ name: 'favorites' }"
        class="app-nav-link"
        :aria-current="isFavoritesActive ? 'page' : undefined"
      >
        <font-awesome-icon icon="fa-solid fa-heart" />
        Favorites
        <span v-if="favorites.count > 0" class="app-nav-count">{{ favorites.count }}</span>
      </RouterLink>
    </div>

    <TagSearchInput
      v-model="selectedTags"
      class="app-nav-search"
      @search="searchWithTags"
      @reset="resetSearch"
    />

    <div class="app-nav-tools">
      <KitIconButton
        label="Show untagged media"
        variant="plain"
        :pressed="isUntaggedActive"
        @click="toggleUntagged"
      >
        <font-awesome-icon icon="fa-solid fa-ban" />
      </KitIconButton>

      <!-- In the bar at every width: it's the one control you reach for in a hurry. -->
      <KitIconButton
        v-if="showBlurToggle"
        label="Blur thumbnails"
        variant="plain"
        :pressed="store.blurThumbnails"
        @click="store.toggleBlur()"
      >
        <template #default="{ pressed }">
          <font-awesome-icon :icon="pressed ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye'" />
        </template>
      </KitIconButton>

      <div v-if="showViewMode" class="app-nav-viewmode">
        <KitSelect v-model="viewMode" :options="VIEW_MODES" aria-label="How many items to show" />
      </div>

      <KitMenu v-if="showSearches" label="Saved searches">
        <template #trigger-icon><font-awesome-icon icon="fa-solid fa-bookmark" /></template>
        <KitMenuItem
          v-for="search in account.searches"
          :key="search.searchId"
          :to="searchLink(search)"
        >
          <template #icon><font-awesome-icon icon="fa-solid fa-magnifying-glass" /></template>
          {{ search.name }}
        </KitMenuItem>
        <KitMenuItem v-if="currentQuery" @select="openSaveSearch">
          <template #icon><font-awesome-icon icon="fa-regular fa-bookmark" /></template>
          Save this search…
        </KitMenuItem>
      </KitMenu>

      <ThemeMenu />

      <!-- The account's destinations and sign-out live behind one menu, so the nav doesn't
           change shape when you sign in and Sign out isn't the loudest thing on screen. -->
      <KitMenu v-if="auth.isSignedIn" :label="`Signed in as ${auth.user?.username ?? ''}`">
        <template #trigger-icon><font-awesome-icon icon="fa-solid fa-user" /></template>
        <KitMenuItem :to="{ name: 'account' }">
          <template #icon><font-awesome-icon icon="fa-solid fa-user-gear" /></template>
          Account
        </KitMenuItem>
        <template v-if="auth.isAdmin">
          <KitMenuItem :to="{ name: 'upload' }">
            <template #icon><font-awesome-icon icon="fa-solid fa-cloud-arrow-up" /></template>
            Upload
          </KitMenuItem>
          <KitMenuItem :to="{ name: 'duplicates' }">
            <template #icon><font-awesome-icon icon="fa-solid fa-clone" /></template>
            Duplicates
          </KitMenuItem>
          <KitMenuItem :to="{ name: 'users' }">
            <template #icon><font-awesome-icon icon="fa-solid fa-users" /></template>
            Users
          </KitMenuItem>
        </template>
        <KitMenuItem @select="signOut">
          <template #icon><font-awesome-icon icon="fa-solid fa-right-from-bracket" /></template>
          Sign out
        </KitMenuItem>
      </KitMenu>
      <KitButton v-else :to="signInLink">
        <template #icon><font-awesome-icon icon="fa-solid fa-right-to-bracket" /></template>
        Sign in
      </KitButton>
    </div>

    <KitDialog
      v-model:open="saveOpen"
      title="Save this search"
      width="narrow"
      submit-label="Save"
      :busy="saving"
      @submit="saveSearch"
    >
      <KitFormField
        v-slot="field"
        label="Name"
        :hint="`Searches for: ${currentQuery}`"
        :error="saveError"
        required
      >
        <KitTextField v-model="saveName" v-bind="field" maxlength="60" />
      </KitFormField>
    </KitDialog>
  </nav>
</template>

<style scoped>
/* Fixed over the top of every page. App.vue measures its height, which grows with a second
   row on a narrow screen, into --navbar-h for what must clear it. */
.app-nav {
  position: fixed;
  inset: 0 0 auto;
  z-index: 30;
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  gap: var(--sp-1) var(--sp-2);
  padding: var(--sp-1) var(--sp-2);
  border-bottom: 1px solid var(--border);
  background: var(--surface-1);
  font-size: var(--t-md);
}

/* With infinite scroll the artwork passes under this bar continuously. The bar
   is opaque — never translucent, because nav labels would sit on a backdrop
   whose contrast changes with whatever thumbnail is beneath. Separation comes
   from elevation instead, and only once there is something to sit above. */
.app-nav.is-scrolled {
  border-bottom-color: var(--border-strong);
  box-shadow: var(--shadow-2);
}

/* Folded, the links take a row of their own between the menu button and the search. */
.app-nav-links {
  display: none;
  flex-basis: 100%;
  flex-direction: column;
}

.app-nav-links.is-open {
  display: flex;
}

.app-nav-link {
  box-sizing: border-box;
  display: flex;
  align-items: center;
  gap: var(--sp-2);
  min-height: 2.75rem;
  padding: 0 var(--sp-3);
  border: 0;
  border-radius: var(--r-md);
  background: transparent;
  color: var(--text-2);
  font: inherit;
  text-decoration: none;
  cursor: pointer;
}

.app-nav-link:hover {
  background: var(--surface-2);
  color: var(--text-1);
}

/* The current page is underlined as well as lit, so it doesn't rest on the
   fill alone. */
.app-nav-link[aria-current='page'],
.app-nav-link.is-current {
  background: var(--surface-3);
  color: var(--text-1);
  font-weight: 550;
  text-decoration: underline;
  text-decoration-thickness: 2px;
  text-underline-offset: 4px;
}

.app-nav-count {
  padding: 0 var(--sp-2);
  border-radius: 1em;
  background: var(--surface-2);
  color: var(--text-2);
  font-size: var(--t-sm);
  font-variant-numeric: tabular-nums;
}

/* The search takes the room the rest leaves, so the tags picked sit beside its box where
   there is some, and under it where there isn't. */
.app-nav-search {
  flex: 1 1 14rem;
}

.app-nav-tools {
  display: flex;
  flex: none;
  gap: var(--sp-1);
  align-items: center;
  margin-inline-start: auto;
}

.app-nav-viewmode {
  display: none;
  width: 11rem;
}

@media (width >= 1024px) {
  .app-nav-burger {
    display: none;
  }

  .app-nav-links {
    display: flex;
    flex: none;
    flex-direction: row;
  }

  .app-nav-viewmode {
    display: block;
  }
}
</style>
