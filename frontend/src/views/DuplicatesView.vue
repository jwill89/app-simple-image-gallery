<script setup lang="ts">
import { ref, onMounted, computed, watch } from 'vue'
import {
  KitEmptyState,
  KitErrorState,
  KitLoadingState,
  KitPageHeader,
  confirm,
  useToast,
} from '@jwill89/shared-components-vue'
import { useApi, getErrorMessage, getErrorStatus } from '../composables/useApi'
import { useAuthStore } from '../stores/auth'
import { useGalleryStore } from '../stores/gallery'
import { endpoints } from '../api/endpoints'
import type { DuplicateReport, DuplicateMatch, BulkDeleteResult } from '../types'
import StatRow from '../components/StatRow.vue'
import SignInGate from '../components/SignInGate.vue'

const api = useApi()
const store = useGalleryStore()
const toast = useToast()

// The page is an admin's (the report itself is public; scanning and deleting aren't).
const auth = useAuthStore()
const authenticated = computed(() => auth.isAdmin)

const report = ref<DuplicateReport | null>(null)
const loading = ref(false)
const loadError = ref<string | null>(null)
const scanning = ref(false)
const deleting = ref(false)
const dismissing = ref<string | null>(null)
const selectedMedia = ref<Set<number>>(new Set())

const hasSelection = computed(() => selectedMedia.value.size > 0)
const selectionCount = computed(() => selectedMedia.value.size)

async function loadReport() {
  loading.value = true
  loadError.value = null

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
      loadError.value = getErrorMessage(e)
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
    toast.success('The duplicate scan is complete')
    selectedMedia.value.clear()
    await loadReport()
  } catch (e) {
    toast.error('The duplicate scan failed', getErrorMessage(e))
  } finally {
    scanning.value = false
  }
}

async function deleteSelected() {
  const ids = Array.from(selectedMedia.value)
  const items = `${ids.length.toLocaleString()} media item${ids.length === 1 ? '' : 's'}`
  const sure = await confirm({
    title: `Delete ${items}?`,
    message: `This removes the selected ${ids.length === 1 ? 'file and its tags' : 'files and their tags'} for good. It can't be undone.`,
    confirmLabel: 'Delete',
    danger: true,
  })
  if (!sure) {
    return
  }
  deleting.value = true

  try {
    const result = await api.post<BulkDeleteResult>(endpoints.media.bulkDelete, { mediaIds: ids })
    const deleted = result?.totalDeleted ?? 0
    toast.success(`Deleted ${deleted.toLocaleString()} media item${deleted === 1 ? '' : 's'}`)
    selectedMedia.value.clear()
    await loadReport()
    await store.refreshTotals()
  } catch (e) {
    toast.error("Couldn't delete the selected media", getErrorMessage(e))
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
    toast.success('Marked as not a duplicate', "The pair won't appear in future reports.")

    // Remove from the local report immediately
    if (report.value) {
      report.value.matches = report.value.matches.filter(
        (m) =>
          !(m.media1.mediaId === match.media1.mediaId && m.media2.mediaId === match.media2.mediaId),
      )
      report.value.duplicatesFound = report.value.matches.length
    }
  } catch (e) {
    toast.error("Couldn't dismiss this pair", getErrorMessage(e))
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
        <KitPageHeader
          title="Duplicates"
          :description="
            report
              ? `${report.duplicatesFound.toLocaleString()} pair${report.duplicatesFound === 1 ? '' : 's'}`
              : undefined
          "
        >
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
              @click="deleteSelected"
            >
              <span class="icon"><font-awesome-icon icon="fa-solid fa-trash" /></span>
              <span>Delete Selected ({{ selectionCount }})</span>
            </button>
          </template>
        </KitPageHeader>

        <!-- Loading -->
        <KitLoadingState v-if="loading" class="page-loading" label="Loading the report…" />

        <KitErrorState
          v-else-if="loadError !== null"
          title="Couldn't load the duplicates report"
          :message="loadError"
          @retry="loadReport"
        />

        <KitEmptyState
          v-else-if="!report"
          title="No duplicate report yet."
          message="Run a scan to generate one."
        >
          <template #icon><font-awesome-icon icon="fa-solid fa-magnifying-glass" /></template>
        </KitEmptyState>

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

          <KitEmptyState
            v-if="report.matches.length === 0"
            title="No duplicate pairs in the latest report."
            :message="`Scanned ${report.imagesCompared?.toLocaleString() || '—'} images.`"
          >
            <template #icon><font-awesome-icon icon="fa-solid fa-circle-check" /></template>
          </KitEmptyState>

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
