<script setup lang="ts">
import { ref, reactive, onMounted, computed } from 'vue'
import {
  KitAlert,
  KitButton,
  KitDataTable,
  KitDialog,
  KitErrorState,
  KitFormField,
  KitLoadingState,
  KitNumberField,
  KitPageHeader,
  KitPagePanel,
  KitSelect,
  KitTextField,
  confirm,
  useToast,
} from '@jwill89/shared-components-vue'
import type { KitColumn } from '@jwill89/shared-components-vue'
import { useApi, getErrorMessage, getFieldError } from '../composables/useApi'
import { useGalleryStore } from '../stores/gallery'
import { endpoints } from '../api/endpoints'
import type { CategoryMapping, TagMapping } from '../types'
import { getCategoryClassById } from '../constants/categories'
import { useAuthStore } from '../stores/auth'

/** The column of a row's buttons, an admin's. */
const ACTIONS = { key: 'actions', label: 'Actions', hideLabel: true, align: 'end' } as const

const api = useApi()
const store = useGalleryStore()
const toast = useToast()

const auth = useAuthStore()
// Editing is an admin's.
const authenticated = computed(() => auth.isAdmin)
const loading = ref(false)
const loadError = ref<string | null>(null)
const categoryMappings = ref<CategoryMapping[]>([])
const tagMappings = ref<TagMapping[]>([])

const categoryColumns = computed<KitColumn<CategoryMapping>[]>(() => [
  { key: 'danbooruCategoryName', label: 'Danbooru category', rowHeader: true },
  { key: 'danbooruCategoryId', label: 'Danbooru ID', align: 'end', width: '8rem' },
  { key: 'galleryCategoryName', label: 'Becomes' },
  ...(authenticated.value ? [ACTIONS] : []),
])
const tagColumns = computed<KitColumn<TagMapping>[]>(() => [
  { key: 'danbooruTag', label: 'Danbooru tag', rowHeader: true },
  { key: 'galleryTag', label: 'Becomes' },
  ...(authenticated.value ? [ACTIONS] : []),
])

// ── The dialog that maps a category ────────────────────────
const showCatModal = ref(false)
const catForm = reactive({
  id: undefined as number | undefined,
  name: '',
  galleryId: undefined as number | undefined,
})
const catErrors = reactive({ id: '', name: '', gallery: '', save: '' })
const catLoading = ref(false)
const categoryOptions = computed(() =>
  store.categories.map((c) => ({ value: c.categoryId, label: c.categoryName })),
)

// ── The dialog that maps a tag's name ──────────────────────
const showTagModal = ref(false)
const editingTag = ref<TagMapping | null>(null)
const tagForm = reactive({ danbooru: '', gallery: '' })
const tagErrors = reactive({ danbooru: '', gallery: '', save: '' })
const tagLoading = ref(false)

// ── The mapping whose removal is under way ─────────────────
const removingCat = ref<number | null>(null)
const removingTag = ref<number | null>(null)

async function loadCategoryMappings() {
  categoryMappings.value =
    (await api.get<CategoryMapping[]>(endpoints.danbooru.categoryMappings)) ?? []
}

async function loadTagMappings() {
  tagMappings.value = (await api.get<TagMapping[]>(endpoints.danbooru.tagMappings)) ?? []
}

async function loadRules() {
  loading.value = true
  loadError.value = null
  try {
    await Promise.all([loadCategoryMappings(), loadTagMappings()])
  } catch (e) {
    loadError.value = getErrorMessage(e)
  } finally {
    loading.value = false
  }
}

// ── Category Mapping CRUD ──────────────────────────────────

function openCatModal() {
  Object.assign(catForm, { id: undefined, name: '', galleryId: undefined })
  Object.assign(catErrors, { id: '', name: '', gallery: '', save: '' })
  showCatModal.value = true
}

async function submitCatMapping() {
  const name = catForm.name.trim()
  Object.assign(catErrors, {
    id: catForm.id === undefined ? "Give the category's number on Danbooru." : '',
    name: name === '' ? 'Give the category a name.' : '',
    gallery: catForm.galleryId === undefined ? 'Choose a category of the gallery.' : '',
    save: '',
  })
  if (catErrors.id || catErrors.name || catErrors.gallery) {
    return
  }

  catLoading.value = true
  try {
    await api.post<CategoryMapping>(endpoints.danbooru.categoryMappings, {
      danbooruCategoryId: catForm.id,
      danbooruCategoryName: name,
      galleryCategoryId: catForm.galleryId,
    })
    showCatModal.value = false
    toast.success(`Mapped the category "${name}"`)
    await loadCategoryMappings()
  } catch (e) {
    catErrors.id = getFieldError(e, 'danbooruCategoryId')
    catErrors.name = getFieldError(e, 'danbooruCategoryName')
    catErrors.gallery = getFieldError(e, 'galleryCategoryId')
    catErrors.save = catErrors.id || catErrors.name || catErrors.gallery ? '' : getErrorMessage(e)
  } finally {
    catLoading.value = false
  }
}

async function removeCatMapping(m: CategoryMapping) {
  const sure = await confirm({
    title: `Remove the mapping for "${m.danbooruCategoryName}"?`,
    message: `Danbooru imports will no longer apply tags of this category (ID ${m.danbooruCategoryId}).`,
    confirmLabel: 'Remove',
    danger: true,
  })
  if (!sure) {
    return
  }
  removingCat.value = m.danbooruCategoryId
  try {
    await api.del(endpoints.danbooru.categoryMapping(m.danbooruCategoryId))
    await loadCategoryMappings()
    toast.success('Removed the category mapping')
  } catch (e) {
    toast.error("Couldn't remove the mapping", getErrorMessage(e))
  } finally {
    removingCat.value = null
  }
}

// ── Tag Name Mapping CRUD ──────────────────────────────────

function openTagModal(m: TagMapping | null) {
  editingTag.value = m
  Object.assign(tagForm, { danbooru: m?.danbooruTag ?? '', gallery: m?.galleryTag ?? '' })
  Object.assign(tagErrors, { danbooru: '', gallery: '', save: '' })
  showTagModal.value = true
}

async function submitTagMapping() {
  const payload = { danbooruTag: tagForm.danbooru.trim(), galleryTag: tagForm.gallery.trim() }
  Object.assign(tagErrors, {
    danbooru: payload.danbooruTag === '' ? 'Give the tag as Danbooru writes it.' : '',
    gallery: payload.galleryTag === '' ? 'Give the name the gallery uses.' : '',
    save: '',
  })
  if (tagErrors.danbooru || tagErrors.gallery) {
    return
  }

  tagLoading.value = true
  try {
    if (editingTag.value) {
      await api.patch<TagMapping>(endpoints.danbooru.tagMapping(editingTag.value.id), payload)
    } else {
      await api.post<TagMapping>(endpoints.danbooru.tagMappings, payload)
    }
    showTagModal.value = false
    toast.success(`Mapped the tag "${payload.danbooruTag}"`)
    await loadTagMappings()
  } catch (e) {
    tagErrors.danbooru = getFieldError(e, 'danbooruTag')
    tagErrors.gallery = getFieldError(e, 'galleryTag')
    tagErrors.save = tagErrors.danbooru || tagErrors.gallery ? '' : getErrorMessage(e)
  } finally {
    tagLoading.value = false
  }
}

async function removeTagMapping(m: TagMapping) {
  const sure = await confirm({
    title: 'Remove this tag mapping?',
    message: `"${m.danbooruTag}" will no longer come in as "${m.galleryTag}". Future imports of it only get their underscores replaced with spaces.`,
    confirmLabel: 'Remove',
    danger: true,
  })
  if (!sure) {
    return
  }
  removingTag.value = m.id
  try {
    await api.del(endpoints.danbooru.tagMapping(m.id))
    await loadTagMappings()
    toast.success('Removed the tag mapping')
  } catch (e) {
    toast.error("Couldn't remove the mapping", getErrorMessage(e))
  } finally {
    removingTag.value = null
  }
}

onMounted(loadRules)
</script>

<template>
  <div>
    <KitPageHeader
      title="Danbooru Import Rules"
      :crumbs="[{ label: 'Tags', to: { name: 'tags' } }]"
      description="How a tag imported from Danbooru is named and sorted here."
    >
      <template #crumb-icon><font-awesome-icon icon="fa-solid fa-tags" /></template>
    </KitPageHeader>

    <KitLoadingState v-if="loading" class="page-loading" />

    <KitErrorState
      v-else-if="loadError !== null"
      title="Couldn't load the Danbooru import rules"
      :message="loadError"
      @retry="loadRules"
    />

    <div v-else class="stack stack-loose">
      <KitPagePanel
        title="Category mappings"
        description="The category an imported tag goes in. Tags of a Danbooru category with no mapping are left out."
      >
        <template v-if="authenticated" #actions>
          <KitButton @click="openCatModal">
            <template #icon><font-awesome-icon icon="fa-solid fa-plus" /></template>
            Add category mapping
          </KitButton>
        </template>
        <KitDataTable
          :rows="categoryMappings"
          :columns="categoryColumns"
          row-key="danbooruCategoryId"
          label="Category mappings"
          empty-title="No category mappings"
          empty-message="Danbooru imports will skip all tags."
          stack-below="40rem"
        >
          <template #cell-danbooruCategoryId="{ row }">
            <code>{{ row.danbooruCategoryId }}</code>
          </template>
          <template #cell-galleryCategoryName="{ row }">
            <span
              v-if="row.galleryCategoryName"
              class="tag-chip"
              :class="getCategoryClassById(row.galleryCategoryId)"
            >
              {{ row.galleryCategoryName }}
            </span>
            <span v-else class="text-danger">Missing (ID {{ row.galleryCategoryId }})</span>
          </template>
          <template #cell-actions="{ row }">
            <div class="row-actions">
              <KitButton
                variant="plain"
                size="small"
                :loading="removingCat === row.danbooruCategoryId"
                @click="removeCatMapping(row)"
              >
                Remove <span class="visually-hidden">{{ row.danbooruCategoryName }}</span>
              </KitButton>
            </div>
          </template>
        </KitDataTable>
      </KitPagePanel>

      <KitPagePanel
        title="Tag name mappings"
        description="Danbooru tags that go by another name here. Any other tag keeps its name, with spaces for its underscores."
      >
        <template v-if="authenticated" #actions>
          <KitButton @click="openTagModal(null)">
            <template #icon><font-awesome-icon icon="fa-solid fa-plus" /></template>
            Add tag mapping
          </KitButton>
        </template>
        <KitDataTable
          :rows="tagMappings"
          :columns="tagColumns"
          row-key="id"
          label="Tag name mappings"
          empty-title="No tag name mappings"
          stack-below="40rem"
        >
          <template #cell-danbooruTag="{ row }">
            <code>{{ row.danbooruTag }}</code>
          </template>
          <template #cell-actions="{ row }">
            <div class="row-actions">
              <KitButton variant="plain" size="small" @click="openTagModal(row)">
                Edit <span class="visually-hidden">{{ row.danbooruTag }}</span>
              </KitButton>
              <KitButton
                variant="plain"
                size="small"
                :loading="removingTag === row.id"
                @click="removeTagMapping(row)"
              >
                Remove <span class="visually-hidden">{{ row.danbooruTag }}</span>
              </KitButton>
            </div>
          </template>
        </KitDataTable>
      </KitPagePanel>
    </div>

    <KitDialog
      v-model:open="showCatModal"
      title="Add a category mapping"
      submit-label="Add mapping"
      :busy="catLoading"
      @submit="submitCatMapping"
    >
      <KitFormField
        v-slot="field"
        label="Number on Danbooru"
        hint="0 is General, 1 Artist, 3 Copyright, 4 Character and 5 Meta."
        :error="catErrors.id"
        required
      >
        <KitNumberField v-model="catForm.id" v-bind="field" :min="0" />
      </KitFormField>
      <KitFormField
        v-slot="field"
        label="Name"
        hint="For your own reference."
        :error="catErrors.name"
        required
      >
        <KitTextField v-model="catForm.name" v-bind="field" autocomplete="off" />
      </KitFormField>
      <KitFormField
        v-slot="field"
        label="Category in the gallery"
        :error="catErrors.gallery"
        required
      >
        <KitSelect v-model="catForm.galleryId" v-bind="field" :options="categoryOptions" />
      </KitFormField>
      <KitAlert v-if="catErrors.save" tone="error" title="Couldn't save the mapping" live>
        {{ catErrors.save }}
      </KitAlert>
    </KitDialog>

    <KitDialog
      v-model:open="showTagModal"
      :title="editingTag ? 'Edit the tag mapping' : 'Add a tag mapping'"
      :submit-label="editingTag ? 'Save' : 'Add mapping'"
      :busy="tagLoading"
      @submit="submitTagMapping"
    >
      <KitFormField
        v-slot="field"
        label="Danbooru tag"
        hint="Exactly as Danbooru writes it, such as 1girl."
        :error="tagErrors.danbooru"
        required
      >
        <KitTextField v-model="tagForm.danbooru" v-bind="field" autocomplete="off" />
      </KitFormField>
      <KitFormField v-slot="field" label="Name in the gallery" :error="tagErrors.gallery" required>
        <KitTextField v-model="tagForm.gallery" v-bind="field" autocomplete="off" />
      </KitFormField>
      <KitAlert v-if="tagErrors.save" tone="error" title="Couldn't save the mapping" live>
        {{ tagErrors.save }}
      </KitAlert>
    </KitDialog>
  </div>
</template>
