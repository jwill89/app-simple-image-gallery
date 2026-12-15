<script setup lang="ts">
import { ref, reactive, onMounted, onBeforeUnmount, watch, computed } from 'vue'
import {
  KitAlert,
  KitButton,
  KitCheckbox,
  KitDataTable,
  KitDialog,
  KitFormField,
  KitPageHeader,
  KitSelect,
  KitTextField,
  useToast,
} from '@jwill89/shared-components-vue'
import type { KitColumn } from '@jwill89/shared-components-vue'
import { useApi, getErrorMessage, getFieldError } from '../composables/useApi'
import { useListAddress } from '../composables/useListAddress'
import { useGalleryStore } from '../stores/gallery'
import { endpoints } from '../api/endpoints'
import type { Tag } from '../types'
import { getCategoryClassById, getCategoryNameById } from '../constants/categories'
import TagPicker from '../components/TagPicker.vue'
import { useAuthStore } from '../stores/auth'

/** Wait this long after a keystroke before asking the server. */
const INPUT_DELAY_MS = 150

const api = useApi()
const store = useGalleryStore()
const toast = useToast()

const auth = useAuthStore()
// Editing is an admin's.
const authenticated = computed(() => auth.isAdmin)

/** A row of the list: a tag with its counts (GET /tags?include=counts). */
type CountedTag = Tag & { mediaCount: number; implicationCount: number }

const SORTABLE = ['tagName', 'categoryName', 'mediaCount'] as const
type SortKey = (typeof SORTABLE)[number]
const PAGE_SIZES = [10, 25, 50, 100]

const columns = computed<KitColumn<CountedTag>[]>(() => [
  { key: 'tagName', label: 'Tag', rowHeader: true, sortable: true },
  {
    key: 'categoryName',
    label: 'Category',
    sortable: true,
    text: (tag) => getCategoryNameById(tag.categoryId),
  },
  { key: 'mediaCount', label: 'Media', sortable: true, align: 'end' },
  { key: 'implicationCount', label: 'Implies', align: 'end' },
  ...(authenticated.value
    ? [{ key: 'actions', label: 'Actions', hideLabel: true, align: 'end' } as const]
    : []),
])

// One page of the list, searched, sorted and paged by the server: the gallery
// has thousands of tags, too many to fetch whole and sort here.
const list = useListAddress({
  sortable: SORTABLE,
  // Most used first, which is more use on a management view than the
  // symbols-first alphabetical order.
  sort: { key: 'mediaCount', direction: 'descending' },
  pageSizes: PAGE_SIZES,
  pageSize: 25,
})
const tags = ref<CountedTag[]>([])
const total = ref(0)
const loading = ref(false)
/** Why the last load failed; undefined when it didn't. */
const loadError = ref<string>()
let loadSeq = 0

async function loadTags() {
  loading.value = true
  // Only the latest request's answer counts; an earlier one may arrive later.
  const seq = ++loadSeq
  try {
    const { data, total: count } = await api.getPage<Tag[]>(
      endpoints.tags.list({
        filter: list.search.trim(),
        sort: list.sort?.key as SortKey | undefined,
        direction: list.sort?.direction === 'descending' ? 'desc' : 'asc',
        limit: list.pageSize,
        offset: (list.page - 1) * list.pageSize,
        include: 'counts',
      }),
    )
    if (seq !== loadSeq) {
      return
    }
    tags.value = (data ?? []).map((tag) => ({
      ...tag,
      mediaCount: tag.mediaCount ?? 0,
      implicationCount: tag.implicationCount ?? 0,
    }))
    total.value = count ?? tags.value.length
    loadError.value = undefined
  } catch (e) {
    if (seq === loadSeq) {
      loadError.value = getErrorMessage(e)
      tags.value = []
    }
  } finally {
    if (seq === loadSeq) {
      loading.value = false
    }
  }
}

let searchTimer: ReturnType<typeof setTimeout> | undefined
watch(
  () => [list.sort?.key, list.sort?.direction, list.page, list.pageSize, list.search] as const,
  (now, before) => {
    clearTimeout(searchTimer)
    const typed = now[4].trim() !== before[4].trim()
    searchTimer = setTimeout(() => void loadTags(), typed ? INPUT_DELAY_MS : 0)
  },
)

/** The list and the pickers' tags, after a change to one. */
function changed() {
  void loadTags()
  void store.refreshTags()
}

// ── A new tag, or an edited one ────────────────────────────

const showForm = ref(false)
const editing = ref<CountedTag | null>(null)
const form = reactive({ name: '', categoryId: undefined as number | undefined })
const errors = reactive({ name: '', category: '', save: '' })
const nameIsFree = ref(false)
const saving = ref(false)

const categoryOptions = computed(() =>
  store.categories.map((c) => ({ value: c.categoryId, label: c.categoryName })),
)

function openForm(tag: CountedTag | null) {
  editing.value = tag
  Object.assign(form, { name: tag?.tagName ?? '', categoryId: tag?.categoryId })
  Object.assign(errors, { name: '', category: '', save: '' })
  nameIsFree.value = false
  showForm.value = true
}

/** An edit sends only what changed; a field left out stays as it is. */
function changedFields(tag: CountedTag): { tagName?: string; categoryId?: number } {
  return {
    ...(form.name === tag.tagName ? {} : { tagName: form.name }),
    ...(form.categoryId === tag.categoryId ? {} : { categoryId: form.categoryId }),
  }
}

async function saveTag() {
  // Strip leading hyphens — they conflict with the negative-tag search prefix convention
  form.name = form.name.replace(/^-+/, '').trim()
  Object.assign(errors, {
    name: form.name === '' ? 'Give the tag a name.' : '',
    category: form.categoryId === undefined ? 'Choose a category.' : '',
    save: '',
  })
  if (errors.name || errors.category) {
    return
  }

  saving.value = true
  try {
    if (editing.value) {
      const changes = changedFields(editing.value)
      if (Object.keys(changes).length > 0) {
        await api.patch<Tag>(endpoints.tags.byId(editing.value.tagId), changes)
      }
      toast.success(`Saved the tag "${form.name}"`)
    } else {
      await api.post<Tag>(endpoints.tags.create, {
        tagName: form.name,
        categoryId: form.categoryId,
      })
      toast.success(`Created the tag "${form.name}"`)
    }
    showForm.value = false
    changed()
  } catch (e) {
    // The server says which field it refused (a taken name, say) and why.
    errors.name = getFieldError(e, 'tagName')
    errors.category = getFieldError(e, 'categoryId')
    errors.save = errors.name || errors.category ? '' : getErrorMessage(e)
  } finally {
    saving.value = false
  }
}

let nameTimer: ReturnType<typeof setTimeout> | undefined
let nameSeq = 0
watch(
  () => form.name,
  () => {
    clearTimeout(nameTimer)
    nameIsFree.value = false
    errors.name = ''
    if (showForm.value && !editing.value) {
      nameTimer = setTimeout(() => void checkName(), INPUT_DELAY_MS)
    }
  },
)

/** Whether the typed name is free, asked of the server (names compare without case). */
async function checkName() {
  const name = form.name.trim()
  const seq = ++nameSeq
  if (name === '') {
    return
  }
  try {
    const found = (await api.get<Tag[]>(endpoints.tags.list({ names: [name] }))) ?? []
    if (seq === nameSeq && !editing.value && form.name.trim() === name) {
      nameIsFree.value = found.length === 0
      errors.name = found.length > 0 ? 'There is a tag with this name already.' : ''
    }
  } catch {
    // Saving says so if the name is taken; no hint is better than a wrong one.
  }
}

onBeforeUnmount(() => {
  clearTimeout(searchTimer)
  clearTimeout(nameTimer)
})

// ── Moving a tag's media to another tag ────────────────────

const showMigrate = ref(false)
const migrating = ref<CountedTag | null>(null)
const migrateTo = ref<number | null>(null)
const migrateError = ref('')
const migrateBusy = ref(false)

function openMigrate(tag: CountedTag) {
  migrating.value = tag
  migrateTo.value = null
  migrateError.value = ''
  showMigrate.value = true
}

async function migrateTag() {
  if (!migrating.value) {
    return
  }
  if (migrateTo.value === null) {
    migrateError.value = 'Choose the tag to move the media to.'
    return
  }

  migrateBusy.value = true
  try {
    await api.post(endpoints.tags.migrate(migrating.value.tagId), {
      targetTagId: migrateTo.value,
    })
    showMigrate.value = false
    toast.success(`Migrated the tag "${migrating.value.tagName}"`)
    changed()
  } catch (e) {
    migrateError.value = getErrorMessage(e)
  } finally {
    migrateBusy.value = false
  }
}

// ── Deleting a tag ─────────────────────────────────────────

const showDelete = ref(false)
const removing = ref<CountedTag | null>(null)
const moveFirst = ref(false)
const moveTo = ref<number | null>(null)
const moveError = ref('')
const deleteError = ref('')
const deleteBusy = ref(false)
/** What deleting the tag takes away. */
const deleteDescription = computed(() => {
  const count = removing.value?.mediaCount ?? 0
  const items = `${count.toLocaleString()} media item${count === 1 ? '' : 's'}`
  return `${count === 0 ? 'No media has it.' : `It comes off ${items}.`} It can't be undone.`
})

function openDelete(tag: CountedTag) {
  removing.value = tag
  moveFirst.value = false
  moveTo.value = null
  moveError.value = ''
  deleteError.value = ''
  showDelete.value = true
}

async function deleteTag() {
  if (!removing.value) {
    return
  }
  deleteError.value = ''
  moveError.value =
    moveFirst.value && moveTo.value === null ? 'Choose the tag to move the media to.' : ''
  if (moveError.value) {
    return
  }

  deleteBusy.value = true
  try {
    const { tagId } = removing.value
    await api.del(
      moveFirst.value && moveTo.value !== null
        ? endpoints.tags.deleteMigrateTo(tagId, moveTo.value)
        : endpoints.tags.byId(tagId),
    )
    showDelete.value = false
    toast.success(`Deleted the tag "${removing.value.tagName}"`)
    changed()
  } catch (e) {
    deleteError.value = getErrorMessage(e)
  } finally {
    deleteBusy.value = false
  }
}

onMounted(loadTags)
</script>

<template>
  <div>
    <KitPageHeader title="Tags">
      <template v-if="authenticated" #actions>
        <KitButton variant="primary" @click="openForm(null)">
          <template #icon><font-awesome-icon icon="fa-solid fa-plus" /></template>
          New tag
        </KitButton>
        <KitButton :to="{ name: 'tag-categories' }">
          <template #icon><font-awesome-icon icon="fa-solid fa-palette" /></template>
          Categories
        </KitButton>
        <KitButton :to="{ name: 'danbooru-rules' }">
          <template #icon><font-awesome-icon icon="fa-solid fa-file-import" /></template>
          Import rules
        </KitButton>
      </template>
    </KitPageHeader>

    <KitDataTable
      v-model:search="list.search"
      v-model:sort="list.sort"
      v-model:page="list.page"
      v-model:page-size="list.pageSize"
      :rows="tags"
      :columns="columns"
      row-key="tagId"
      label="Tags"
      :total="total"
      :page-sizes="PAGE_SIZES"
      page-size-label="Tags on a page"
      searchable
      search-label="Search tags"
      :count-text="(count) => `${count.toLocaleString()} tag${count === 1 ? '' : 's'}`"
      :loading="loading"
      :error="loadError"
      error-title="Couldn't load the tags"
      empty-title="No tags yet"
      no-match-title="No tags found"
      stack-below="40rem"
      @retry="loadTags"
    >
      <template #cell-tagName="{ row }">
        <span class="tag-chip" :class="getCategoryClassById(row.categoryId)">
          {{ row.tagName }}
        </span>
      </template>
      <template #cell-mediaCount="{ row }">
        <router-link
          v-if="row.mediaCount > 0"
          class="cell-link"
          :to="{
            name: 'media-with-tags',
            params: { page: 1, perPage: 40, tags: row.tagName },
          }"
          :aria-label="`${row.mediaCount.toLocaleString()} media tagged ${row.tagName}`"
          >{{ row.mediaCount.toLocaleString() }}</router-link
        >
        <span v-else>0</span>
      </template>
      <template #cell-implicationCount="{ row }">
        <router-link
          class="cell-link"
          :to="{ name: 'tag-implications', params: { tagId: row.tagId } }"
          :aria-label="`${row.implicationCount} implied by ${row.tagName}`"
          >{{ row.implicationCount }}</router-link
        >
      </template>
      <template #cell-actions="{ row }">
        <div class="row-actions">
          <KitButton variant="plain" size="small" @click="openForm(row)">
            Edit <span class="visually-hidden">{{ row.tagName }}</span>
          </KitButton>
          <KitButton variant="plain" size="small" @click="openMigrate(row)">
            Migrate <span class="visually-hidden">{{ row.tagName }}</span>
          </KitButton>
          <KitButton variant="plain" size="small" @click="openDelete(row)">
            Delete <span class="visually-hidden">{{ row.tagName }}</span>
          </KitButton>
        </div>
      </template>
    </KitDataTable>

    <KitDialog
      v-model:open="showForm"
      :title="editing ? 'Edit tag' : 'New tag'"
      :submit-label="editing ? 'Save' : 'Create tag'"
      :busy="saving"
      @submit="saveTag"
    >
      <KitFormField
        v-slot="field"
        label="Name"
        :hint="nameIsFree ? 'No other tag has this name.' : undefined"
        :error="errors.name"
        required
      >
        <KitTextField v-model="form.name" v-bind="field" autocomplete="off" />
      </KitFormField>
      <KitFormField v-slot="field" label="Category" :error="errors.category" required>
        <KitSelect v-model="form.categoryId" v-bind="field" :options="categoryOptions" />
      </KitFormField>
      <KitAlert v-if="errors.save" tone="error" title="Couldn't save the tag" live>
        {{ errors.save }}
      </KitAlert>
    </KitDialog>

    <KitDialog
      v-model:open="showMigrate"
      :title="`Migrate the tag &quot;${migrating?.tagName ?? ''}&quot;`"
      description="Every item with this tag gets the one you choose instead. The tag itself stays."
      submit-label="Migrate"
      :busy="migrateBusy"
      @submit="migrateTag"
    >
      <KitFormField v-slot="field" label="Move its media to" :error="migrateError" required>
        <TagPicker
          v-model="migrateTo"
          v-bind="field"
          :leave-out="migrating ? [migrating.tagId] : []"
        />
      </KitFormField>
    </KitDialog>

    <KitDialog
      v-model:open="showDelete"
      :title="`Delete the tag &quot;${removing?.tagName ?? ''}&quot;?`"
      :description="deleteDescription"
      alert
      danger
      submit-label="Delete"
      :busy="deleteBusy"
      @submit="deleteTag"
    >
      <KitCheckbox v-model="moveFirst">Give its media another tag first</KitCheckbox>
      <KitFormField
        v-if="moveFirst"
        v-slot="field"
        label="Move its media to"
        :error="moveError"
        required
      >
        <TagPicker v-model="moveTo" v-bind="field" :leave-out="removing ? [removing.tagId] : []" />
      </KitFormField>
      <KitAlert v-if="deleteError" tone="error" title="Couldn't delete the tag" live>
        {{ deleteError }}
      </KitAlert>
    </KitDialog>
  </div>
</template>
