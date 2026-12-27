<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import {
  KitButton,
  KitDialog,
  KitDrawer,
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

/** Whether the panel of places is open, on a screen too narrow to show them in the bar. */
const placesOpen = ref(false)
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
const signedInAs = computed(() => `Signed in as ${auth.user?.username ?? ''}`)
const showSearchBar = computed(() => route.meta.showSearchBar === true)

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
  placesOpen.value = false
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

/**
 * The app's places, in the bar or, on a phone, in a panel at the screen's side. Media is a
 * real link that also starts the listing afresh; Random is an action, not a destination:
 * there's no address to link to until the item has been picked.
 */
const places = computed(() => [
  {
    label: 'Media',
    icon: 'fa-solid fa-images',
    href: mediaHref.value,
    current: isMediaActive.value,
    go: (event: MouseEvent) => {
      event.preventDefault()
      navigateMedia()
    },
  },
  {
    label: 'Random',
    icon: 'fa-solid fa-shuffle',
    current: isRandomActive.value,
    go: () => void navigateRandom(),
  },
  { label: 'Tags', icon: 'fa-solid fa-tags', to: { name: 'tags' }, current: isTagsActive.value },
  {
    label: 'Favorites',
    icon: 'fa-solid fa-heart',
    to: { name: 'favorites' },
    current: isFavoritesActive.value,
    count: favorites.count,
  },
])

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

function onPerPageChange() {
  if (selectedTags.value.length > 0) {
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
  placesOpen.value = false
  // The search on screen, "untagged" among its terms, is the box's.
  if (typeof to.params.tags === 'string' && to.params.tags !== '') {
    selectedTags.value = to.params.tags
      .split(',')
      .map((t) => t.trim())
      .filter(Boolean)
  } else if (!to.name?.toString().includes('with-tags')) {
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
  <header class="app-header" :class="{ 'is-scrolled': scrolled }">
    <nav class="app-nav" aria-label="main-menu">
      <!-- Too narrow for the places in the bar, they open in a panel at the screen's side. -->
      <KitDrawer v-model:open="placesOpen" title="Menu" side="start">
        <template #trigger>
          <KitIconButton label="Menu" variant="secondary" class="app-nav-burger">
            <font-awesome-icon icon="fa-solid fa-bars" />
          </KitIconButton>
        </template>
        <div class="app-nav-panel">
          <KitButton
            v-for="place in places"
            :key="place.label"
            variant="plain"
            class="app-nav-place"
            :href="place.href"
            :to="place.to"
            :aria-current="place.current ? 'page' : undefined"
            @click="place.go?.($event)"
          >
            <template #icon><font-awesome-icon :icon="place.icon" /></template>
            {{ place.label }}
            <span v-if="place.count" class="app-nav-count">{{ place.count }}</span>
          </KitButton>
        </div>
      </KitDrawer>

      <div class="app-nav-places">
        <KitButton
          v-for="place in places"
          :key="place.label"
          variant="plain"
          class="app-nav-place"
          :href="place.href"
          :to="place.to"
          :aria-current="place.current ? 'page' : undefined"
          @click="place.go?.($event)"
        >
          <template #icon><font-awesome-icon :icon="place.icon" /></template>
          {{ place.label }}
          <span v-if="place.count" class="app-nav-count">{{ place.count }}</span>
        </KitButton>
      </div>

      <!-- Blur, where the page shows pictures, then what is the reader's own. -->
      <div class="app-nav-end">
        <KitButton
          v-if="showBlurToggle"
          title="Blur thumbnails"
          :pressed="store.blurThumbnails"
          @click="store.toggleBlur()"
        >
          <template #icon="{ pressed }">
            <font-awesome-icon :icon="pressed ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye'" />
          </template>
          Blur
        </KitButton>

        <ThemeMenu />

        <!-- The account's destinations and sign-out live behind one menu, so the nav doesn't
             change shape when you sign in and Sign out isn't the loudest thing on screen. -->
        <KitMenu v-if="auth.isSignedIn" :label="signedInAs">
          <template #trigger>
            <KitIconButton :label="signedInAs" variant="secondary">
              <font-awesome-icon icon="fa-solid fa-user" />
            </KitIconButton>
          </template>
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
    </nav>

    <!-- The search bar, on the media listings alone: what it holds acts on the listing. -->
    <div v-if="showSearchBar" class="app-search-bar">
      <div role="search" class="app-search">
        <TagSearchInput
          v-model="selectedTags"
          class="app-nav-search"
          @search="searchWithTags"
          @reset="resetSearch"
        />
        <KitMenu v-if="showSearches" label="Saved searches">
          <template #trigger>
            <KitIconButton label="Saved searches" variant="secondary">
              <font-awesome-icon icon="fa-solid fa-bookmark" />
            </KitIconButton>
          </template>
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
      </div>

      <div class="app-nav-viewmode">
        <KitSelect v-model="viewMode" :options="VIEW_MODES" aria-label="How many items to show" />
      </div>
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
  </header>
</template>

<style scoped>
/* Fixed over the top of every page. App.vue measures its height, the search bar's with it on
   the media listings, into --navbar-h for what must clear it. */
.app-header {
  position: fixed;
  inset: 0 0 auto;
  z-index: 30;
  border-bottom: 1px solid var(--border);
  background: var(--surface-0);
  font-size: var(--t-md);

  /* The bars pad their controls by less than the kit's ring reaches, so here a ring hugs its
     control, covering its border, and stays inside its bar. */
  --kit-focus-ring-offset: calc(-1 * var(--kit-control-border-width));
}

/* With infinite scroll the artwork passes under these bars continuously. They are opaque —
   never translucent, because their words would sit on a backdrop whose contrast changes with
   whatever thumbnail is beneath. Separation comes from elevation instead, and only once there
   is something to sit above. */
.app-header.is-scrolled {
  border-bottom-color: var(--border-strong);
  box-shadow: var(--shadow-2);
}

/* Two bars, each with one job: the navigation bar's places and the reader's own controls, a
   gray band over the page, then on the media listings the search bar, on the page's own
   ground since it acts on the page. */
.app-nav,
.app-search-bar {
  display: flex;
  align-items: flex-start;
  gap: var(--sp-1);
  padding: var(--sp-1) var(--sp-2);
}

.app-nav {
  --kit-control-border: var(--border-bar);

  background: var(--surface-bar);
}

.app-search-bar {
  border-top: 1px solid var(--border-strong);
}

.app-nav-places {
  display: none;
  gap: var(--sp-1);
}

.app-nav-end {
  display: flex;
  flex: none;
  gap: var(--sp-1);
  margin-inline-start: auto;
}

/* A place is drawn as the bar's other buttons are, without their border. The page on screen
   is lit and underlined, so it doesn't rest on the fill alone. */
.app-nav-place[aria-current='page'] {
  --kit-button-fill: var(--surface-3);
  --kit-button-hover: var(--surface-3);

  font-weight: 550;
  text-decoration: underline;
  text-decoration-thickness: 2px;
  text-underline-offset: 4px;
}

/* On the band, the current place is a tab of the page's own color. */
.app-nav-places .app-nav-place[aria-current='page'] {
  --kit-button-fill: var(--surface-0);
  --kit-button-hover: var(--surface-0);
}

.app-nav-panel {
  display: flex;
  flex-direction: column;
  gap: var(--sp-1);
}

.app-nav-panel .app-nav-place {
  justify-content: flex-start;
}

.app-nav-count {
  padding: 0 var(--sp-2);
  border-radius: 1em;
  background: var(--surface-2);
  color: var(--text-2);
  font-size: var(--t-sm);
  font-variant-numeric: tabular-nums;
}

/* The search takes the bar's width, up to what a search needs. It gives way to the saved
   searches beside it down to 17rem, which leaves a tag room between its buttons, so on a phone
   they stay on its line; only on the narrowest do they drop under it, at the right. */
.app-search {
  display: flex;
  flex: 1 1 auto;
  flex-wrap: wrap;
  justify-content: flex-end;
  align-items: flex-start;
  gap: var(--sp-2);
  min-width: 0;
  max-width: 60rem;
}

.app-nav-search {
  flex: 1 1 17rem;
}

.app-nav-viewmode {
  display: none;
  flex: none;
  width: 11rem;
  margin-inline-start: auto;
}

@media (width >= 768px) {
  .app-nav-burger {
    display: none;
  }

  .app-nav-places {
    display: flex;
  }
}

@media (width >= 1024px) {
  .app-nav-viewmode {
    display: block;
  }
}
</style>
