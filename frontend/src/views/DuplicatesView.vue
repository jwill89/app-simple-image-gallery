<script setup lang="ts">
import { ref, onMounted, computed, watch } from 'vue'
import {
  KitButton,
  KitCheckbox,
  KitEmptyState,
  KitErrorState,
  KitLoadingState,
  KitPageHeader,
  KitPagePanel,
  KitTooltip,
  confirm,
  formatCount,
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
/** The pairs being marked as not duplicates, by pairKey. */
const dismissing = ref(new Set<string>())
/** The media picked to be deleted, by id. */
const selected = ref(new Set<number>())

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
    selected.value.clear()
    await loadReport()
  } catch (e) {
    toast.error('The duplicate scan failed', getErrorMessage(e))
  } finally {
    scanning.value = false
  }
}

async function deleteSelected() {
  const ids = [...selected.value]
  const items = `${formatCount(ids.length)} media item${ids.length === 1 ? '' : 's'}`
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
    toast.success(`Deleted ${formatCount(deleted)} media item${deleted === 1 ? '' : 's'}`)
    selected.value.clear()
    await loadReport()
    await store.refreshTotals()
  } catch (e) {
    toast.error("Couldn't delete the selected media", getErrorMessage(e))
  } finally {
    deleting.value = false
  }
}

function pairKey(match: DuplicateMatch): string {
  return `${match.media1.mediaId}:${match.media2.mediaId}`
}

async function dismissPair(match: DuplicateMatch) {
  const key = pairKey(match)
  dismissing.value.add(key)

  try {
    await api.post(endpoints.duplicates.dismissals, {
      mediaId1: match.media1.mediaId,
      mediaId2: match.media2.mediaId,
    })
    toast.success('Marked as not a duplicate', "The pair won't appear in future reports.")

    // Remove from the local report immediately
    if (report.value) {
      report.value.matches = report.value.matches.filter((m) => pairKey(m) !== key)
      report.value.duplicatesFound = report.value.matches.length
    }
  } catch (e) {
    toast.error("Couldn't dismiss this pair", getErrorMessage(e))
  } finally {
    dismissing.value.delete(key)
  }
}

function toggle(mediaId: number) {
  if (!selected.value.delete(mediaId)) {
    selected.value.add(mediaId)
  }
}

/** Picks the second of every pair, which came later and so is likely the copy. */
function selectSeconds() {
  selected.value = new Set(report.value?.matches.map((match) => match.media2.mediaId))
}

/** How alike a pair is, as far as its report says. */
function likeness({ distance, ssim }: DuplicateMatch): string | undefined {
  const parts = [
    distance === null ? '' : `Distance ${distance}`,
    ssim === null ? '' : `SSIM ${(ssim * 100).toFixed(1)}%`,
  ]
  return parts.filter(Boolean).join(' · ') || undefined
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
  <div>
    <SignInGate admin>
      <KitPageHeader
        title="Duplicates"
        :description="
          report
            ? `${formatCount(report.duplicatesFound)} pair${report.duplicatesFound === 1 ? '' : 's'}`
            : undefined
        "
      >
        <template #actions>
          <KitButton :loading="scanning" @click="runScan">
            <template #icon><font-awesome-icon icon="fa-solid fa-magnifying-glass" /></template>
            Run New Scan
          </KitButton>
          <KitButton
            v-if="selected.size > 0"
            variant="danger"
            :loading="deleting"
            @click="deleteSelected"
          >
            <template #icon><font-awesome-icon icon="fa-solid fa-trash" /></template>
            Delete Selected ({{ selected.size }})
          </KitButton>
        </template>
      </KitPageHeader>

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

      <div v-else class="stack">
        <StatRow
          :stats="[
            { label: 'Report file', value: report.reportFile },
            { label: 'Generated', value: report.generatedAt || 'Unknown' },
            {
              label: 'Images compared',
              value: report.imagesCompared === null ? '—' : formatCount(report.imagesCompared),
            },
            { label: 'Duplicates found', value: report.duplicatesFound },
          ]"
        />

        <KitEmptyState
          v-if="report.matches.length === 0"
          title="No duplicate pairs in the latest report."
          :message="`Scanned ${report.imagesCompared === null ? '—' : formatCount(report.imagesCompared)} images.`"
        >
          <template #icon><font-awesome-icon icon="fa-solid fa-circle-check" /></template>
        </KitEmptyState>

        <div v-else class="cluster">
          <KitButton @click="selectSeconds">
            <template #icon><font-awesome-icon icon="fa-solid fa-check-double" /></template>
            Select the second of every pair
          </KitButton>
          <KitButton v-if="selected.size > 0" variant="quiet" @click="selected = new Set()">
            <template #icon><font-awesome-icon icon="fa-solid fa-xmark" /></template>
            Clear selection
          </KitButton>
        </div>

        <KitPagePanel
          v-for="match in report.matches"
          :key="pairKey(match)"
          :title="`Media #${match.media1.mediaId} and #${match.media2.mediaId}`"
          :description="likeness(match)"
        >
          <template #actions>
            <KitTooltip text="Leaves this pair out of future reports">
              <KitButton
                :loading="dismissing.has(pairKey(match))"
                :aria-label="`Not a duplicate: media #${match.media1.mediaId} and #${match.media2.mediaId}`"
                @click="dismissPair(match)"
              >
                <template #icon><font-awesome-icon icon="fa-solid fa-eye-slash" /></template>
                Not a duplicate
              </KitButton>
            </KitTooltip>
          </template>
          <div class="pair">
            <div
              v-for="media in [match.media1, match.media2]"
              :key="media.mediaId"
              class="pair-side"
              :class="{ 'is-selected': selected.has(media.mediaId) }"
            >
              <a
                class="pair-picture"
                :href="`/media/full/${media.fileName}`"
                target="_blank"
                :aria-label="`Open media #${media.mediaId} full size`"
              >
                <img
                  :src="`/media/full/${media.fileName}`"
                  alt=""
                  :class="{ 'thumb-blur': store.blurThumbnails }"
                  loading="lazy"
                />
              </a>
              <KitCheckbox
                :model-value="selected.has(media.mediaId)"
                @update:model-value="toggle(media.mediaId)"
              >
                Select media #{{ media.mediaId }}
              </KitCheckbox>
            </div>
          </div>
        </KitPagePanel>
      </div>
    </SignInGate>
  </div>
</template>

<style scoped>
.pair {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 17rem), 1fr));
  gap: var(--sp-3);
}

.pair-side {
  display: flex;
  flex-direction: column;
  gap: var(--sp-2);
  min-width: 0;
  padding: var(--sp-2);
  border: 1px solid var(--border);
  border-radius: var(--r-md);
}

/* Picked to be deleted; its checkbox says so too. */
.pair-side.is-selected {
  border-color: var(--danger);
  background: var(--danger-soft);
}

.pair-picture {
  display: flex;
  flex: 1;
  align-items: center;
  justify-content: center;
  min-height: 12rem;
  overflow: hidden;
  border-radius: var(--r-sm);
  background: var(--surface-2);
  cursor: zoom-in;
}

.pair-picture img {
  max-width: 100%;
  max-height: 30rem;
  object-fit: contain;
}
</style>
