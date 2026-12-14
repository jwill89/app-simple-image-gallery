<script setup lang="ts">
import { ref, onMounted, computed } from 'vue'
import {
  KitDialog,
  KitErrorState,
  KitLoadingState,
  KitPageHeader,
  KitTooltip,
  confirm,
  useToast,
} from '@jwill89/shared-components-vue'
import { useApi, getErrorMessage } from '../composables/useApi'
import { useGalleryStore } from '../stores/gallery'
import { endpoints } from '../api/endpoints'
import type { CategoryMapping, TagMapping } from '../types'
import { colorToTagClass } from '../constants/categories'
import { useAuthStore } from '../stores/auth'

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

// ── Category Mapping Modal ─────────────────────────────────
const showCatModal = ref(false)
const catDanbooruId = ref<number | string>('')
const catDanbooruName = ref('')
const catGalleryCategoryId = ref<number | string>('')
const catHelp = ref('')
const catHelpClass = ref('')
const catLoading = ref(false)

// ── Tag Mapping Modal ──────────────────────────────────────
const showTagModal = ref(false)
const tagFormMode = ref<'new' | 'edit'>('new')
const tagFormId = ref(0)
const tagDanbooru = ref('')
const tagGallery = ref('')
const tagHelp = ref('')
const tagHelpClass = ref('')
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
  catDanbooruId.value = ''
  catDanbooruName.value = ''
  catGalleryCategoryId.value = ''
  catHelp.value = ''
  catHelpClass.value = ''
  showCatModal.value = true
}

async function submitCatMapping() {
  const dcid = Number(catDanbooruId.value)
  if (isNaN(dcid) || dcid < 0) {
    catHelp.value = 'Danbooru category ID must be a non-negative integer.'
    catHelpClass.value = 'is-danger'
    return
  }
  if (!catDanbooruName.value.trim()) {
    catHelp.value = 'Danbooru category name is required.'
    catHelpClass.value = 'is-danger'
    return
  }
  if (!catGalleryCategoryId.value) {
    catHelp.value = 'Select a gallery category.'
    catHelpClass.value = 'is-danger'
    return
  }

  catLoading.value = true
  try {
    await api.post<CategoryMapping>(endpoints.danbooru.categoryMappings, {
      danbooruCategoryId: dcid,
      danbooruCategoryName: catDanbooruName.value.trim(),
      galleryCategoryId: Number(catGalleryCategoryId.value),
    })
    await loadCategoryMappings()
    showCatModal.value = false
    toast.success('Saved the category mapping')
  } catch (e) {
    catHelp.value = getErrorMessage(e, 'Error saving mapping.')
    catHelpClass.value = 'is-danger'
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

function openNewTagMapping() {
  tagFormMode.value = 'new'
  tagFormId.value = 0
  tagDanbooru.value = ''
  tagGallery.value = ''
  tagHelp.value = ''
  tagHelpClass.value = ''
  showTagModal.value = true
}

function openEditTagMapping(m: TagMapping) {
  tagFormMode.value = 'edit'
  tagFormId.value = m.id
  tagDanbooru.value = m.danbooruTag
  tagGallery.value = m.galleryTag
  tagHelp.value = ''
  tagHelpClass.value = ''
  showTagModal.value = true
}

async function submitTagMapping() {
  if (!tagDanbooru.value.trim()) {
    tagHelp.value = 'Danbooru tag name is required.'
    tagHelpClass.value = 'is-danger'
    return
  }
  if (!tagGallery.value.trim()) {
    tagHelp.value = 'Gallery tag name is required.'
    tagHelpClass.value = 'is-danger'
    return
  }

  tagLoading.value = true
  try {
    if (tagFormMode.value === 'edit') {
      await api.patch<TagMapping>(endpoints.danbooru.tagMapping(tagFormId.value), {
        danbooruTag: tagDanbooru.value.trim(),
        galleryTag: tagGallery.value.trim(),
      })
    } else {
      await api.post<TagMapping>(endpoints.danbooru.tagMappings, {
        danbooruTag: tagDanbooru.value.trim(),
        galleryTag: tagGallery.value.trim(),
      })
    }
    await loadTagMappings()
    showTagModal.value = false
    toast.success(
      tagFormMode.value === 'edit' ? 'Updated the tag mapping' : 'Added the tag mapping',
    )
  } catch (e) {
    tagHelp.value = getErrorMessage(e, 'Error saving tag mapping.')
    tagHelpClass.value = 'is-danger'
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
  <section class="section">
    <div class="container is-wide">
      <KitLoadingState v-if="loading" class="page-loading" />

      <KitErrorState
        v-else-if="loadError !== null"
        title="Couldn't load the Danbooru import rules"
        :message="loadError"
        @retry="loadRules"
      />

      <template v-else>
        <KitPageHeader
          title="Danbooru Import Rules"
          :crumbs="[{ label: 'Tags', to: { name: 'tags' } }]"
          description="Configure how tags are imported from Danbooru. Category mappings control which Danbooru category maps to which gallery category. Tag name mappings rename specific Danbooru tags to more readable gallery names (unmapped tags have underscores replaced with spaces automatically)."
        />

        <!-- ═══════ Category Mappings ═══════ -->
        <div class="level mb-3">
          <div class="level-left">
            <h2 class="title is-5 mb-0">
              <span class="icon"><font-awesome-icon icon="fa-solid fa-layer-group" /></span>
              <span>Category Mappings</span>
            </h2>
          </div>
          <div v-if="authenticated" class="level-right">
            <button type="button" class="button is-primary is-small" @click="openCatModal">
              <span class="icon"><font-awesome-icon icon="fa-solid fa-plus" /></span>
              <span>Add Mapping</span>
            </button>
          </div>
        </div>

        <div class="table-container mb-6">
          <table class="table is-striped is-hoverable is-fullwidth">
            <thead>
              <tr>
                <th>Danbooru ID</th>
                <th>Danbooru Category</th>
                <th><span class="is-sr-only">Maps to</span></th>
                <th>Gallery Category</th>
                <th v-if="authenticated" class="col-actions has-text-right">Actions</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="m in categoryMappings" :key="m.danbooruCategoryId">
                <td>
                  <code>{{ m.danbooruCategoryId }}</code>
                </td>
                <td>{{ m.danbooruCategoryName }}</td>
                <td class="has-text-centered has-text-grey">
                  <font-awesome-icon icon="fa-solid fa-arrow-right" />
                </td>
                <td>
                  <span
                    v-if="m.galleryCategoryName"
                    class="tag is-medium"
                    :class="
                      colorToTagClass(
                        store.categories.find((c) => c.categoryId === m.galleryCategoryId)?.color ||
                          'white',
                      )
                    "
                  >
                    {{ m.galleryCategoryName }}
                  </span>
                  <span v-else class="has-text-danger">Missing (ID {{ m.galleryCategoryId }})</span>
                </td>
                <td v-if="authenticated" class="has-text-right">
                  <KitTooltip text="Remove mapping">
                    <button
                      type="button"
                      class="button is-small is-danger"
                      :class="{ 'is-loading': removingCat === m.danbooruCategoryId }"
                      :disabled="removingCat === m.danbooruCategoryId"
                      aria-label="Remove category mapping"
                      @click="removeCatMapping(m)"
                    >
                      <span class="icon"><font-awesome-icon icon="fa-solid fa-trash" /></span>
                    </button>
                  </KitTooltip>
                </td>
              </tr>
              <tr v-if="categoryMappings.length === 0">
                <td :colspan="authenticated ? 5 : 4" class="has-text-centered has-text-grey">
                  No category mappings configured. Danbooru imports will skip all tags.
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <hr />

        <!-- ═══════ Tag Name Mappings ═══════ -->
        <div class="level mb-3">
          <div class="level-left">
            <h2 class="title is-5 mb-0">
              <span class="icon"><font-awesome-icon icon="fa-solid fa-right-left" /></span>
              <span>Tag Name Mappings</span>
            </h2>
          </div>
          <div v-if="authenticated" class="level-right">
            <button type="button" class="button is-primary is-small" @click="openNewTagMapping">
              <span class="icon"><font-awesome-icon icon="fa-solid fa-plus" /></span>
              <span>Add Mapping</span>
            </button>
          </div>
        </div>

        <div class="table-container">
          <table class="table is-striped is-hoverable is-fullwidth">
            <thead>
              <tr>
                <th>Danbooru Tag</th>
                <th><span class="is-sr-only">Maps to</span></th>
                <th>Gallery Tag</th>
                <th v-if="authenticated" class="col-actions is-wide has-text-right">Actions</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="m in tagMappings" :key="m.id">
                <td>
                  <code>{{ m.danbooruTag }}</code>
                </td>
                <td class="has-text-centered has-text-grey">
                  <font-awesome-icon icon="fa-solid fa-arrow-right" />
                </td>
                <td>{{ m.galleryTag }}</td>
                <td v-if="authenticated" class="has-text-right">
                  <div class="buttons are-small is-right">
                    <KitTooltip text="Edit mapping">
                      <button
                        type="button"
                        class="button"
                        aria-label="Edit tag mapping"
                        @click="openEditTagMapping(m)"
                      >
                        <span class="icon"><font-awesome-icon icon="fa-solid fa-pen" /></span>
                      </button>
                    </KitTooltip>
                    <KitTooltip text="Remove mapping">
                      <button
                        type="button"
                        class="button is-danger"
                        :class="{ 'is-loading': removingTag === m.id }"
                        :disabled="removingTag === m.id"
                        aria-label="Remove tag mapping"
                        @click="removeTagMapping(m)"
                      >
                        <span class="icon"><font-awesome-icon icon="fa-solid fa-trash" /></span>
                      </button>
                    </KitTooltip>
                  </div>
                </td>
              </tr>
              <tr v-if="tagMappings.length === 0">
                <td :colspan="authenticated ? 4 : 3" class="has-text-centered has-text-grey">
                  No tag name mappings configured. Danbooru tags will be imported with underscores
                  replaced by spaces.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </template>

      <KitDialog
        v-model:open="showCatModal"
        title="Add Category Mapping"
        submit-label="Save Mapping"
        :busy="catLoading"
        @submit="submitCatMapping"
      >
        <div class="field">
          <label class="label" for="cat-danbooru-id">Danbooru Category ID</label>
          <div class="control">
            <input
              id="cat-danbooru-id"
              v-model="catDanbooruId"
              class="input"
              type="number"
              min="0"
              placeholder="e.g. 0"
            />
          </div>
          <p class="help">
            The numeric category ID used by the Danbooru API (0=General, 1=Artist, 3=Copyright,
            4=Character, 5=Meta).
          </p>
        </div>
        <div class="field">
          <label class="label" for="cat-danbooru-name">Danbooru Category Name</label>
          <div class="control">
            <input
              id="cat-danbooru-name"
              v-model="catDanbooruName"
              class="input"
              type="text"
              placeholder="e.g. General"
            />
          </div>
          <p class="help">A label for this mapping (for your reference only).</p>
        </div>
        <div class="field">
          <label class="label" for="cat-gallery-category">Gallery Category</label>
          <div class="control">
            <div class="select is-fullwidth">
              <select id="cat-gallery-category" v-model="catGalleryCategoryId">
                <option value="">Select a category</option>
                <option
                  v-for="cat in store.categories"
                  :key="cat.categoryId"
                  :value="cat.categoryId"
                >
                  {{ cat.categoryName }}
                </option>
              </select>
            </div>
          </div>
        </div>
        <p v-if="catHelp" class="help" :class="catHelpClass">
          {{ catHelp }}
        </p>
      </KitDialog>

      <KitDialog
        v-model:open="showTagModal"
        :title="tagFormMode === 'edit' ? 'Edit Tag Mapping' : 'Add Tag Mapping'"
        :submit-label="tagFormMode === 'edit' ? 'Save Changes' : 'Add Mapping'"
        :busy="tagLoading"
        @submit="submitTagMapping"
      >
        <div class="field">
          <label class="label" for="tag-danbooru">Danbooru Tag</label>
          <div class="control">
            <input
              id="tag-danbooru"
              v-model="tagDanbooru"
              class="input"
              type="text"
              placeholder="e.g. 1girl"
            />
          </div>
          <p class="help">The exact tag name as it appears on Danbooru.</p>
        </div>
        <div class="field">
          <label class="label" for="tag-gallery">Gallery Tag</label>
          <div class="control">
            <input
              id="tag-gallery"
              v-model="tagGallery"
              class="input"
              type="text"
              placeholder="e.g. one woman"
            />
          </div>
          <p class="help">The name this tag should appear as in your gallery.</p>
        </div>
        <p v-if="tagHelp" class="help" :class="tagHelpClass">
          {{ tagHelp }}
        </p>
      </KitDialog>
    </div>
  </section>
</template>
