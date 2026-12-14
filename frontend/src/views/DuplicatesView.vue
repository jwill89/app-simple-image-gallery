<script setup lang="ts">
import { ref, onMounted, computed, watch } from 'vue'
import { useApi, getErrorMessage, getErrorStatus } from '../composables/useApi'
import { useAuthStore } from '../stores/auth'
import { useGalleryStore } from '../stores/gallery'
import { useToastStore } from '../stores/toast'
import { endpoints } from '../api/endpoints'
import type { DuplicateReport, DuplicateMatch, BulkDeleteResult } from '../types'
import LoadingSpinner from '../components/LoadingSpinner.vue'
import PageHeader from '../components/PageHeader.vue'
import EmptyState from '../components/EmptyState.vue'
import StatRow from '../components/StatRow.vue'
import AppDialog from '../components/AppDialog.vue'
import SignInGate from '../components/SignInGate.vue'

const api = useApi()
const store = useGalleryStore()
const toastStore = useToastStore()

// The page is an admin's (the report itself is public; scanning and deleting aren't).
const auth = useAuthStore()
const authenticated = computed(() => auth.isAdmin)

const report = ref<DuplicateReport | null>(null)
const loading = ref(false)
const loadFailed = ref(false)
const scanning = ref(false)
const deleting = ref(false)
const showDeleteConfirm = ref(false)
const dismissing = ref<string | null>(null)
const selectedMedia = ref<Set<number>>(new Set())

const hasSelection = computed(() => selectedMedia.value.size > 0)
const selectionCount = computed(() => selectedMedia.value.size)

async function loadReport() {
  loading.value = true
  loadFailed.value = false

  try {
    report.value = (await api.get<DuplicateReport>(endpoints.duplicates.report)) ?? null
  } catch (e) {
    const status = getErrorStatus(e)
    // A 401 has signed the account out; the gate shows the sign-in link.
    if (status === 401) {
      return
    }
    if (status === 404) {
      report.value = null
    } else {
      toastStore.error(
        getErrorMessage(e, 'Failed to load the duplicates report.'),
        6000,
        'Load Failed',
      )
      loadFailed.value = true
      report.value = null
    }
  } finally {
    loading.value = false
  }
}

async function runScan() {
  scanning.value = true

  try {
    await api.post(endpoints.duplicates.scan, {})
    toastStore.success('The duplicate scan is complete. Loading results...', 4000, 'Scan Complete')
    selectedMedia.value.clear()
    await loadReport()
  } catch (e) {
    toastStore.error(getErrorMessage(e, 'The duplicate scan failed.'), 6000, 'Scan Failed')
  } finally {
    scanning.value = false
  }
}

async function deleteSelected() {
  if (!hasSelection.value) {
    return
  }
  showDeleteConfirm.value = false
  deleting.value = true

  try {
    const ids = Array.from(selectedMedia.value)
    const result = await api.post<BulkDeleteResult>(endpoints.media.bulkDelete, { mediaIds: ids })
    toastStore.success(
      `${result?.totalDeleted ?? 0} media item(s) removed from the database.`,
      4000,
      'Media Deleted',
    )
    selectedMedia.value.clear()
    await loadReport()
    await store.refreshTotals()
  } catch (e) {
    toastStore.error(
      getErrorMessage(e, 'Failed to delete the selected media.'),
      6000,
      'Delete Failed',
    )
  } finally {
    deleting.value = false
  }
}

async function dismissPair(match: DuplicateMatch) {
  const pairKey = `${match.media1.mediaId}:${match.media2.mediaId}`
  dismissing.value = pairKey

  try {
    await api.post(endpoints.duplicates.dismissals, {
      mediaId1: match.media1.mediaId,
      mediaId2: match.media2.mediaId,
    })
    toastStore.success('This pair will no longer appear in future reports.', 4000, 'Pair Dismissed')

    // Remove from the local report immediately
    if (report.value) {
      report.value.matches = report.value.matches.filter(
        (m) =>
          !(m.media1.mediaId === match.media1.mediaId && m.media2.mediaId === match.media2.mediaId),
      )
      report.value.duplicatesFound = report.value.matches.length
    }
  } catch (e) {
    toastStore.error(getErrorMessage(e, 'Could not dismiss this pair.'), 6000, 'Dismiss Failed')
  } finally {
    dismissing.value = null
  }
}

function toggleSelect(mediaId: number) {
  const newSet = new Set(selectedMedia.value)
  if (newSet.has(mediaId)) {
    newSet.delete(mediaId)
  } else {
    newSet.add(mediaId)
  }
  selectedMedia.value = newSet
}

function isSelected(mediaId: number): boolean {
  return selectedMedia.value.has(mediaId)
}

function selectAll() {
  if (!report.value) {
    return
  }
  const newSet = new Set<number>()
  // Select the second image from each pair (likely the duplicate)
  for (const match of report.value.matches) {
    newSet.add(match.media2.mediaId)
  }
  selectedMedia.value = newSet
}

function clearSelection() {
  selectedMedia.value = new Set()
}

function fullUrl(fileName: string): string {
  return `/media/full/${fileName}`
}

function ssimLabel(ssim: number | null): string {
  if (ssim === null) {
    return 'N/A'
  }
  const pct = (ssim * 100).toFixed(1)
  return `${pct}%`
}

function ssimClass(ssim: number | null): string {
  if (ssim === null) {
    return 'has-text-grey'
  }
  if (ssim >= 0.95) {
    return 'has-text-danger'
  }
  if (ssim >= 0.85) {
    return 'has-text-warning'
  }
  return 'has-text-info'
}

onMounted(() => {
  if (authenticated.value) {
    void loadReport()
  }
})
// Signed in as an admin after the page opened (the account loads at start-up).
watch(authenticated, (isAdmin) => {
  if (isAdmin) {
    void loadReport()
  }
})
</script>

<template>
  <section class="section">
    <div class="container">
      <SignInGate admin>
        <PageHeader title="Duplicates" :meta="report ? `${report.duplicatesFound} pairs` : ''">
          <template #actions>
            <button
              type="button"
              class="button"
              :class="{ 'is-loading': scanning }"
              :disabled="scanning"
              @click="runScan"
            >
              <span class="icon"><font-awesome-icon icon="fa-solid fa-magnifying-glass" /></span>
              <span>Run New Scan</span>
            </button>
            <button
              v-if="hasSelection"
              type="button"
              class="button is-danger"
              :class="{ 'is-loading': deleting }"
              :disabled="deleting"
              @click="showDeleteConfirm = true"
            >
              <span class="icon"><font-awesome-icon icon="fa-solid fa-trash" /></span>
              <span>Delete Selected ({{ selectionCount }})</span>
            </button>
          </template>
        </PageHeader>

        <!-- Loading -->
        <LoadingSpinner v-if="loading" message="Loading duplicates report..." />

        <EmptyState
          v-else-if="loadFailed"
          icon="fa-solid fa-triangle-exclamation"
          title="Could not load the duplicates report."
        >
          <button type="button" class="button" @click="loadReport">
            <span class="icon"><font-awesome-icon icon="fa-solid fa-rotate-right" /></span>
            <span>Retry</span>
          </button>
        </EmptyState>

        <EmptyState
          v-else-if="!report"
          icon="fa-solid fa-magnifying-glass"
          title="No duplicate report yet."
          hint="Run a scan to generate one."
        />

        <!-- Report Content -->
        <template v-else>
          <StatRow
            :stats="[
              { label: 'Report file', value: report.reportFile },
              { label: 'Generated', value: report.generatedAt || 'Unknown' },
              { label: 'Images compared', value: report.imagesCompared?.toLocaleString() || '—' },
              { label: 'Duplicates found', value: report.duplicatesFound },
            ]"
          />

          <!-- Selection Controls -->
          <div v-if="report.matches.length > 0" class="buttons mb-4">
            <button type="button" class="button is-small is-warning" @click="selectAll">
              <span class="icon"><font-awesome-icon icon="fa-solid fa-check-double" /></span>
              <span>Select All Duplicates (Right Column)</span>
            </button>
            <button
              v-if="hasSelection"
              type="button"
              class="button is-small"
              @click="clearSelection"
            >
              <span class="icon"><font-awesome-icon icon="fa-solid fa-xmark" /></span>
              <span>Clear Selection</span>
            </button>
          </div>

          <EmptyState
            v-if="report.matches.length === 0"
            icon="fa-solid fa-circle-check"
            title="No duplicate pairs in the latest report."
            :hint="`Scanned ${report.imagesCompared?.toLocaleString() || '—'} images.`"
          />

          <!-- Duplicate Pairs -->
          <div v-for="(match, index) in report.matches" :key="index" class="box mb-5">
            <!-- Images side by side -->
            <div class="columns">
              <!-- Image 1 -->
              <div class="column is-6">
                <div
                  class="card"
                  :class="{ 'has-background-danger-light': isSelected(match.media1.mediaId) }"
                >
                  <div
                    class="card-content has-text-centered has-background-grey-darker dupe-image-container"
                  >
                    <a
                      :href="fullUrl(match.media1.fileName)"
                      target="_blank"
                      :aria-label="`Open media #${match.media1.mediaId} full size`"
                    >
                      <img
                        :src="fullUrl(match.media1.fileName)"
                        alt=""
                        :class="['dupe-image', { 'thumb-blur': store.blurThumbnails }]"
                        loading="lazy"
                      />
                    </a>
                  </div>
                  <footer class="card-footer">
                    <div class="card-footer-item">
                      <label class="checkbox">
                        <input
                          type="checkbox"
                          :checked="isSelected(match.media1.mediaId)"
                          :aria-label="`Select media #${match.media1.mediaId}`"
                          @change="toggleSelect(match.media1.mediaId)"
                        />
                        &nbsp;Select
                      </label>
                    </div>
                    <div class="card-footer-item">
                      <span class="is-size-7">ID: {{ match.media1.mediaId }}</span>
                    </div>
                    <a
                      class="card-footer-item"
                      :href="fullUrl(match.media1.fileName)"
                      target="_blank"
                      :aria-label="`Open media #${match.media1.mediaId} full size`"
                    >
                      <span class="icon has-text-info-dark"
                        ><font-awesome-icon icon="fa-solid fa-up-right-from-square"
                      /></span>
                    </a>
                  </footer>
                </div>
              </div>

              <!-- Image 2 -->
              <div class="column is-6">
                <div
                  class="card"
                  :class="{ 'has-background-danger-light': isSelected(match.media2.mediaId) }"
                >
                  <div
                    class="card-content has-text-centered has-background-grey-darker dupe-image-container"
                  >
                    <a
                      :href="fullUrl(match.media2.fileName)"
                      target="_blank"
                      :aria-label="`Open media #${match.media2.mediaId} full size`"
                    >
                      <img
                        :src="fullUrl(match.media2.fileName)"
                        alt=""
                        :class="['dupe-image', { 'thumb-blur': store.blurThumbnails }]"
                        loading="lazy"
                      />
                    </a>
                  </div>
                  <footer class="card-footer">
                    <div class="card-footer-item">
                      <label class="checkbox">
                        <input
                          type="checkbox"
                          :checked="isSelected(match.media2.mediaId)"
                          :aria-label="`Select media #${match.media2.mediaId}`"
                          @change="toggleSelect(match.media2.mediaId)"
                        />
                        &nbsp;Select
                      </label>
                    </div>
                    <div class="card-footer-item">
                      <span class="is-size-7">ID: {{ match.media2.mediaId }}</span>
                    </div>
                    <a
                      class="card-footer-item"
                      :href="fullUrl(match.media2.fileName)"
                      target="_blank"
                      :aria-label="`Open media #${match.media2.mediaId} full size`"
                    >
                      <span class="icon has-text-info-dark"
                        ><font-awesome-icon icon="fa-solid fa-up-right-from-square"
                      /></span>
                    </a>
                  </footer>
                </div>
              </div>
            </div>

            <!-- Action bar: stats + dismiss -->
            <div class="level mt-3">
              <div class="level-left">
                <div v-if="match.distance !== null" class="level-item">
                  <span class="tag is-medium is-dark">
                    <span class="icon mr-1"
                      ><font-awesome-icon icon="fa-solid fa-arrows-left-right"
                    /></span>
                    Distance: {{ match.distance }}
                  </span>
                </div>
                <div v-if="match.ssim !== null" class="level-item">
                  <span class="tag is-medium" :class="ssimClass(match.ssim)">
                    SSIM: {{ ssimLabel(match.ssim) }}
                  </span>
                </div>
              </div>
              <div class="level-right">
                <div class="level-item">
                  <button
                    type="button"
                    class="button is-warning is-outlined"
                    :class="{
                      'is-loading':
                        dismissing === `${match.media1.mediaId}:${match.media2.mediaId}`,
                    }"
                    :disabled="dismissing !== null"
                    :aria-label="`Not a Duplicate: media #${match.media1.mediaId} and #${match.media2.mediaId}`"
                    title="Mark as not a duplicate — hides this pair from future reports"
                    @click="dismissPair(match)"
                  >
                    <span class="icon"><font-awesome-icon icon="fa-solid fa-eye-slash" /></span>
                    <span>Not a Duplicate</span>
                  </button>
                </div>
              </div>
            </div>
          </div>
        </template>
      </SignInGate>

      <!-- Bulk deletion is the most destructive action in the app, so it asks in
           a destructive dialog, not a native confirm(), which can't be styled,
           can't be focus-trapped and can't be tested. -->
      <AppDialog
        :open="showDeleteConfirm"
        :title="`Delete ${selectionCount} media item${selectionCount === 1 ? '' : 's'}?`"
        destructive
        @update:open="showDeleteConfirm = $event"
      >
        <p>
          This removes {{ selectionCount }} selected item{{ selectionCount === 1 ? '' : 's' }} from
          the database.
        </p>
        <p class="has-text-danger mt-2">
          <span class="icon"><font-awesome-icon icon="fa-solid fa-triangle-exclamation" /></span>
          This action cannot be undone.
        </p>

        <template #footer>
          <button
            type="button"
            class="button is-danger"
            :class="{ 'is-loading': deleting }"
            :disabled="deleting"
            @click="deleteSelected"
          >
            <span class="icon"><font-awesome-icon icon="fa-solid fa-trash" /></span>
            <span>Delete {{ selectionCount }}</span>
          </button>
          <button
            type="button"
            class="button is-ghost"
            :disabled="deleting"
            @click="showDeleteConfirm = false"
          >
            Cancel
          </button>
        </template>
      </AppDialog>
    </div>
  </section>
</template>

<style scoped>
.dupe-image-container {
  display: flex;
  align-items: center;
  justify-content: center;
  min-height: 200px;
  max-height: 500px;
  overflow: hidden;
}

.dupe-image {
  max-width: 100%;
  max-height: 480px;
  object-fit: contain;
  border-radius: 4px;
}
</style>
