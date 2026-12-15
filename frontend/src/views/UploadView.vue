<script setup lang="ts">
import { ref, computed } from 'vue'
import {
  KitAlert,
  KitButton,
  KitCheckbox,
  KitFileField,
  KitFormField,
  KitIconButton,
  KitPageHeader,
  KitPagePanel,
  useToast,
} from '@jwill89/shared-components-vue'
import type { KitFileFieldWords, KitFileKind } from '@jwill89/shared-components-vue'
import { useApi, getErrorMessage } from '../composables/useApi'
import { useGalleryStore } from '../stores/gallery'
import { endpoints } from '../api/endpoints'
import { UPLOAD_LIMITS, planUploadBatches } from '../constants/uploads'
import type { TagImportStatus, UploadSummary } from '../types'
import SignInGate from '../components/SignInGate.vue'

const api = useApi()
const store = useGalleryStore()
const toast = useToast()

// Upload state
const fetchTags = ref(false)
const uploading = ref(false)

/** A file's result as the page shows it: the API's, with its states before and after. */
interface UploadResult {
  fileName: string
  status: 'success' | 'error' | 'duplicate' | 'pending'
  id?: number
  existingId?: number
  hash?: string
  message?: string
  /**
   * Where the file's Danbooru lookup stands: queued by the upload, then as
   * GET /media/tag-imports reports it once the queue has run it.
   */
  tagsStatus?: 'queued' | 'applied' | 'not_found' | 'failed'
  tagsApplied?: number
  /** Why the file has no Danbooru tags: not set up on the server, or the lookup failed. */
  tagsError?: string
}

/** How often to ask how the queued Danbooru lookups went, and for how long at most. */
const TAG_POLL_INTERVAL_MS = 2000
const TAG_POLL_TIMEOUT_MS = 5 * 60 * 1000
/** The most items one GET /media/tag-imports asks about (the API's limit). */
const TAG_POLL_BATCH = 200

/** A file on the page's list, with how its upload is going once one starts. */
interface QueuedFile {
  file: File
  result?: UploadResult
}

const queue = ref<QueuedFile[]>([])
/**
 * Every file's result from the last upload. Only the failed files stay on the
 * list afterwards, so the list alone can't say what happened to the rest.
 */
const lastUploadResults = ref<UploadResult[]>([])
/** True while the last upload's Danbooru lookups are still being waited on. */
const fetchingTags = ref(false)
/** Which upload is the latest; a poll for an earlier one leaves the summary alone. */
let uploadRun = 0

/** "1 file", "3 files". */
function fileCount(n: number): string {
  return `${n.toLocaleString()} file${n === 1 ? '' : 's'}`
}

const IMAGE_EXTENSIONS = [
  '.jpg',
  '.jpeg',
  '.png',
  '.gif',
  '.webp',
  '.bmp',
  '.tiff',
  '.tif',
  '.avif',
]
const VIDEO_EXTENSIONS = ['.mp4', '.webm', '.mov', '.avi', '.mkv', '.flv', '.wmv', '.m4v']
const KINDS: KitFileKind[] = [...IMAGE_EXTENSIONS, ...VIDEO_EXTENSIONS].map((extension) => ({
  type: extension,
  name: extension.slice(1).toUpperCase(),
}))
/** The file field's own words list every kind, which are too many to read. */
const FILE_WORDS: Partial<KitFileFieldWords> = {
  limits: ({ size }) => `Images, GIFs and videos, up to ${size} each.`,
  wrongKind: (name) => `${name} isn't a kind of image or video the gallery takes.`,
}

/**
 * Persistent summary of the last upload, shown beneath the per-file list.
 *
 * The toasts report the same counts as they happen and then leave; this stays
 * so the outcome is still on screen once they have gone. It does not require
 * an empty file list — failed files stay selected for retry, so a summary that
 * waited for one would be hidden in exactly the case worth summarizing.
 */
const uploadSummary = computed(() => {
  if (uploading.value || lastUploadResults.value.length === 0) {
    return null
  }

  const counts = { success: 0, duplicate: 0, error: 0, tagsFailed: 0, noPost: 0, fetching: 0 }
  for (const r of lastUploadResults.value) {
    if (r.status === 'success') {
      counts.success++
    } else if (r.status === 'duplicate') {
      counts.duplicate++
    } else if (r.status === 'error') {
      counts.error++
    }
    if (r.status === 'success' && r.tagsError) {
      counts.tagsFailed++
    }
    if (r.status === 'success' && r.tagsStatus === 'not_found') {
      counts.noPost++
    }
    if (r.status === 'success' && r.tagsStatus === 'queued' && fetchingTags.value) {
      counts.fetching++
    }
  }
  if (counts.success + counts.duplicate + counts.error === 0) {
    return null
  }

  const parts: string[] = []
  if (counts.success > 0) {
    parts.push(`${counts.success} uploaded`)
  }
  if (counts.duplicate > 0) {
    parts.push(`${counts.duplicate} skipped as duplicates`)
  }
  if (counts.error > 0) {
    parts.push(`${counts.error} failed`)
  }
  let message = `${parts.join(', ')}.`
  // Uploaded, but without the tags asked for. The reason (a Ray ID, a setting) is
  // to act on, so it stays here once the toast that gave it has gone.
  if (counts.tagsFailed > 0) {
    const reason = lastUploadResults.value.find((r) => r.tagsError)?.tagsError ?? ''
    message += ` Danbooru tags could not be fetched for ${counts.tagsFailed} of them. ${reason}`
  }
  if (counts.noPost > 0) {
    message += ` ${counts.noPost} ${counts.noPost === 1 ? 'has' : 'have'} no post on Danbooru.`
  }
  if (counts.fetching > 0) {
    message += ` Fetching Danbooru tags for ${counts.fetching} of them…`
  }

  if (counts.error > 0) {
    return { tone: 'error' as const, title: 'Upload finished with errors', message }
  }
  if (counts.tagsFailed > 0) {
    return { tone: 'warning' as const, title: 'Uploaded without some tags', message }
  }
  if (counts.duplicate > 0) {
    return { tone: 'warning' as const, title: 'Upload complete', message }
  }
  return { tone: 'success' as const, title: 'Upload complete', message }
})

const totalSize = computed(() => queue.value.reduce((sum, { file }) => sum + file.size, 0))

function formatSize(bytes: number): string {
  if (bytes < 1024) {
    return `${bytes} B`
  }
  if (bytes < 1024 * 1024) {
    return (bytes / 1024).toFixed(1) + ' KB'
  }
  if (bytes < 1024 * 1024 * 1024) {
    return (bytes / (1024 * 1024)).toFixed(1) + ' MB'
  }
  return (bytes / (1024 * 1024 * 1024)).toFixed(2) + ' GB'
}

function getFileExt(name: string): string {
  return '.' + (name.split('.').pop()?.toLowerCase() ?? '')
}

// Track which GIF files are animated (keyed by "name:size" for uniqueness)
const animatedGifs = ref(new Set<string>())

function fileKey(file: File): string {
  return `${file.name}:${file.size}`
}

/**
 * Detect whether a GIF file is animated by scanning for multiple
 * Graphic Control Extension headers (0x21 0xF9 0x04) in the binary.
 */
async function checkAnimatedGif(file: File): Promise<boolean> {
  return new Promise((resolve) => {
    const reader = new FileReader()
    reader.onload = () => {
      const arr = new Uint8Array(reader.result as ArrayBuffer)
      let frames = 0
      for (let i = 0; i < arr.length - 2; i++) {
        if (arr[i] === 0x21 && arr[i + 1] === 0xf9 && arr[i + 2] === 0x04) {
          frames++
          if (frames > 1) {
            resolve(true)
            return
          }
        }
      }
      resolve(false)
    }
    reader.onerror = () => resolve(false)
    // Read up to 5 MB — enough to find multiple frames in any realistic GIF
    reader.readAsArrayBuffer(file.slice(0, 5 * 1024 * 1024))
  })
}

function fileIcon(file: File): string {
  const ext = getFileExt(file.name)
  if (VIDEO_EXTENSIONS.includes(ext)) {
    return 'fa-solid fa-video'
  }
  if (ext === '.gif' && animatedGifs.value.has(fileKey(file))) {
    return 'fa-solid fa-video'
  }
  return 'fa-solid fa-image'
}

/** Takes the files chosen or dropped, which the file field has checked. */
function addFiles(files: File[]) {
  const listed = new Set(queue.value.map(({ file }) => fileKey(file)))
  const added = files.filter((file) => !listed.has(fileKey(file)))
  queue.value = [...queue.value, ...added.map((file) => ({ file }))]

  // Check any new GIF files for animation in the background
  for (const file of added) {
    if (getFileExt(file.name) === '.gif') {
      void checkAnimatedGif(file).then((animated) => {
        if (animated) {
          animatedGifs.value.add(fileKey(file))
        }
      })
    }
  }
}

function removeFile(item: QueuedFile) {
  animatedGifs.value.delete(fileKey(item.file))
  queue.value = queue.value.filter((other) => other !== item)
}

function clearFiles() {
  queue.value = []
  lastUploadResults.value = []
  animatedGifs.value.clear()
}

const STATUS_ICONS: Record<UploadResult['status'], string> = {
  pending: 'fa-solid fa-spinner',
  success: 'fa-solid fa-circle-check',
  duplicate: 'fa-solid fa-clone',
  error: 'fa-solid fa-circle-xmark',
}

function statusText(result: UploadResult): string {
  switch (result.status) {
    case 'pending':
      return 'Uploading…'
    case 'duplicate':
      return 'Already in the gallery'
    case 'error':
      return result.message ?? 'Failed'
    case 'success':
      return result.tagsError ? 'Uploaded without its tags' : 'Uploaded'
  }
}

/**
 * Sends the files on the list in as many requests as the server's limits need
 * (constants/uploads.ts), one after another, and fills in each file's result
 * as its request comes back. A file the server didn't answer for fails with
 * the reason instead of going missing.
 */
async function uploadFiles() {
  if (queue.value.length === 0 || uploading.value) {
    return
  }

  uploading.value = true
  const run = ++uploadRun
  fetchingTags.value = false
  // Files added while these are sent join a new list, and wait for the next upload.
  const sending = queue.value
  const wantTags = fetchTags.value
  let queued: number[] = []
  const failWith = ({ file }: QueuedFile, message: string): UploadResult => ({
    fileName: file.name,
    status: 'error',
    message,
  })
  for (const item of sending) {
    item.result = { fileName: item.file.name, status: 'pending' }
  }

  try {
    let requestError: string | null = null
    for (const batch of planUploadBatches(
      sending.map((item) => ({ item, size: item.file.size })),
    )) {
      const formData = new FormData()
      for (const { item } of batch) {
        formData.append('files[]', item.file)
      }
      if (wantTags) {
        formData.append('fetchTags', '1')
      }

      try {
        const answer = await api.upload<UploadSummary>(endpoints.media.upload, formData)
        if (!answer) {
          throw new Error('No response from the upload request')
        }

        batch.forEach(({ item }, n) => {
          item.result = answer.results[n] ?? failWith(item, 'The server did not receive this file')
        })
      } catch (e) {
        const message = getErrorMessage(e, 'The upload request failed. Please try again.')
        requestError ??= message
        for (const { item } of batch) {
          item.result = failWith(item, message)
        }
      }
    }

    const results = sending.flatMap(({ result }) => result ?? [])
    const count = (status: UploadResult['status']) =>
      results.filter((r) => r.status === status).length
    const uploaded = count('success')
    const duplicates = count('duplicate')
    const failed = count('error')
    // Files added without the Danbooru tags asked for, because the server has
    // no Danbooru account to ask with. Queued lookups are reported as they finish.
    const tagErrors = results.flatMap((r) =>
      r.status === 'success' && r.tagsError ? [r.tagsError] : [],
    )
    queued = results.flatMap((r) =>
      wantTags && r.status === 'success' && r.tagsStatus === 'queued' && r.id !== undefined
        ? [r.id]
        : [],
    )

    // The failed files stay, with their results, for a retry, and so do files added
    // while uploading; successes and duplicates are done.
    lastUploadResults.value = results
    queue.value = queue.value.filter(({ result }) => !result || result.status === 'error')

    if (uploaded > 0) {
      toast.success(
        `Uploaded ${fileCount(uploaded)}`,
        queued.length > 0 ? 'Fetching Danbooru tags…' : undefined,
      )
    }
    if (tagErrors.length > 0) {
      toast.warning(`Couldn't fetch tags for ${fileCount(tagErrors.length)}`, tagErrors[0])
    }
    if (duplicates > 0) {
      toast.warning(`Skipped ${fileCount(duplicates)}`, 'Already in the gallery.')
    }
    if (failed > 0) {
      toast.error(
        `Couldn't upload ${fileCount(failed)}`,
        requestError ?? 'The list says why for each.',
      )
    }
    if (uploaded > 0) {
      await store.refreshTotals()
    }
  } finally {
    uploading.value = false
  }

  if (queued.length > 0) {
    await followTagImports(run, queued)
  }
}

/** A file's result once the queue has run its Danbooru lookup. */
function settle(result: UploadResult, status: TagImportStatus): UploadResult {
  switch (status.status) {
    case 'applied':
      return { ...result, tagsStatus: 'applied', tagsApplied: status.tagsApplied }
    case 'not_found':
      return { ...result, tagsStatus: 'not_found' }
    case 'failed':
      return {
        ...result,
        tagsStatus: 'failed',
        tagsError: status.error ?? 'The Danbooru lookup failed.',
      }
    case 'queued':
      return result
    case 'none': {
      // Nothing is known of it any more, so nothing more is said about it.
      const { tagsStatus: _dropped, ...rest } = result
      return rest
    }
  }
}

/**
 * The upload only queues each file's Danbooru lookup, so its outcome comes
 * later: ask every few seconds until every lookup has finished (or a few
 * minutes have passed), keeping the summary current, then report the outcome.
 */
async function followTagImports(run: number, ids: number[]) {
  const waiting = new Set(ids)
  const settled: TagImportStatus[] = []
  const deadline = Date.now() + TAG_POLL_TIMEOUT_MS
  fetchingTags.value = true

  while (waiting.size > 0 && Date.now() < deadline) {
    await new Promise((resolve) => setTimeout(resolve, TAG_POLL_INTERVAL_MS))
    const asked = [...waiting]
    const done: TagImportStatus[] = []
    for (let i = 0; i < asked.length; i += TAG_POLL_BATCH) {
      try {
        const statuses = await api.get<TagImportStatus[]>(
          endpoints.media.tagImports(asked.slice(i, i + TAG_POLL_BATCH)),
        )
        done.push(...(statuses ?? []).filter((s) => s.status !== 'queued'))
      } catch {
        // A failed poll is asked again next time round.
      }
    }
    for (const status of done) {
      waiting.delete(status.mediaId)
      settled.push(status)
    }
    if (run === uploadRun && done.length > 0) {
      const byId = new Map(done.map((status) => [status.mediaId, status]))
      lastUploadResults.value = lastUploadResults.value.map((r) => {
        const status = r.id === undefined ? undefined : byId.get(r.id)
        return status ? settle(r, status) : r
      })
    }
  }

  if (run === uploadRun) {
    fetchingTags.value = false
  }
  reportTagImports(settled, waiting.size)
}

function reportTagImports(settled: TagImportStatus[], stillWaiting: number) {
  const applied = settled.filter((s) => s.status === 'applied')
  const failed = settled.filter((s) => s.status === 'failed')
  const notFound = settled.filter((s) => s.status === 'not_found').length

  if (applied.length > 0) {
    const tags = applied.reduce((sum, s) => sum + s.tagsApplied, 0)
    toast.success(
      `Applied ${tags.toLocaleString()} Danbooru tag${tags === 1 ? '' : 's'}`,
      `To ${fileCount(applied.length)}.`,
    )
  }
  if (failed.length > 0) {
    toast.warning(
      `Couldn't fetch tags for ${fileCount(failed.length)}`,
      failed[0]?.error ?? 'The Danbooru lookup failed.',
    )
  }
  if (notFound > 0) {
    toast.info(`No Danbooru post for ${fileCount(notFound)}`, 'Uploaded without tags.')
  }
  if (stillWaiting > 0) {
    toast.info(
      `Still fetching tags for ${fileCount(stillWaiting)}`,
      "They will show on each file's page once done.",
    )
  }
}
</script>

<template>
  <div>
    <SignInGate admin>
      <KitPageHeader
        title="Upload"
        :description="`${store.totalMedia.toLocaleString()} items in gallery`"
      />

      <div class="stack">
        <KitPagePanel>
          <div class="stack">
            <KitFormField v-slot="field" label="Pictures and videos" group>
              <KitFileField
                v-bind="field"
                :accept="KINDS"
                :max-size="UPLOAD_LIMITS.bytesPerFile"
                multiple
                drop
                :words="FILE_WORDS"
                @add="addFiles"
              >
                <template #choose-icon>
                  <font-awesome-icon icon="fa-solid fa-cloud-arrow-up" size="2x" />
                </template>
              </KitFileField>
            </KitFormField>
            <KitCheckbox v-model="fetchTags" hint="Each file is looked up by its MD5 hash.">
              Fetch tags from Danbooru
            </KitCheckbox>
          </div>
        </KitPagePanel>

        <KitPagePanel
          v-if="queue.length > 0"
          :title="`${fileCount(queue.length)} to upload`"
          :description="formatSize(totalSize)"
        >
          <template #actions>
            <KitButton v-if="!uploading" variant="quiet" @click="clearFiles">
              <template #icon><font-awesome-icon icon="fa-solid fa-xmark" /></template>
              Clear all
            </KitButton>
          </template>
          <ul class="row-list">
            <li v-for="item in queue" :key="fileKey(item.file)" class="queue-file">
              <span class="queue-name">
                <font-awesome-icon :icon="fileIcon(item.file)" />
                <span>{{ item.file.name }}</span>
              </span>
              <span class="note">{{ formatSize(item.file.size) }}</span>
              <span v-if="item.result" class="queue-status" :class="`is-${item.result.status}`">
                <font-awesome-icon
                  :icon="STATUS_ICONS[item.result.status]"
                  :spin="item.result.status === 'pending'"
                />
                {{ statusText(item.result) }}
              </span>
              <KitIconButton
                v-if="!uploading"
                :label="`Remove ${item.file.name}`"
                variant="plain"
                @click="removeFile(item)"
              >
                <font-awesome-icon icon="fa-solid fa-xmark" />
              </KitIconButton>
            </li>
          </ul>
          <template #footer>
            <KitButton variant="primary" :loading="uploading" @click="uploadFiles">
              <template #icon><font-awesome-icon icon="fa-solid fa-upload" /></template>
              Upload {{ fileCount(queue.length) }}
            </KitButton>
          </template>
        </KitPagePanel>

        <KitAlert v-if="uploadSummary" :tone="uploadSummary.tone" :title="uploadSummary.title" live>
          {{ uploadSummary.message }}
        </KitAlert>
      </div>
    </SignInGate>
  </div>
</template>

<style scoped>
/* A file's name takes the room its size, its state and its Remove leave. */
.queue-name {
  display: flex;
  flex: 1 1 12rem;
  align-items: center;
  gap: var(--sp-2);
  min-width: 0;
}

.queue-name > svg {
  flex: none;
  color: var(--text-3);
}

.queue-name > span {
  overflow-wrap: anywhere;
}

.queue-status {
  color: var(--text-2);
}

.queue-status.is-success {
  color: var(--success);
}

.queue-status.is-duplicate {
  color: var(--warning);
}

.queue-status.is-error {
  color: var(--danger);
}

/* On a phone the state goes under the rest. */
@media (width < 641px) {
  .queue-name {
    flex-basis: 8rem;
  }

  .queue-status {
    flex-basis: 100%;
    order: 1;
  }
}
</style>
