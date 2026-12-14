<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import {
  KitDialog,
  KitEmptyState,
  KitErrorState,
  KitLoadingState,
  KitPageHeader,
  KitTooltip,
  confirm,
  useToast,
} from '@jwill89/shared-components-vue'
import { useApi, getErrorMessage, getErrorCode, getErrorStatus } from '../composables/useApi'
import { useTagSearch } from '../composables/useTagSearch'
import { endpoints } from '../api/endpoints'
import type { Tag, TagImplication } from '../types'
import {
  getTextClassById,
  getCategoryClassById,
  getCategoryNameById,
} from '../constants/categories'
import { useAuthStore } from '../stores/auth'

const props = defineProps<{
  tagId: number
}>()

const api = useApi()
const toast = useToast()

const auth = useAuthStore()
// Editing is an admin's.
const authenticated = computed(() => auth.isAdmin)
const loading = ref(false)
const loadError = ref<string | null>(null)

// Tag info
const tagInfo = ref<Tag | null>(null)

// All implications (filtered client-side for this tag)
const allImplications = ref<TagImplication[]>([])

// Implications where this tag is the trigger
const impliesOthers = computed(() => allImplications.value.filter((i) => i.tagId === props.tagId))

// Implications where this tag is implied by others
const impliedByOthers = computed(() =>
  allImplications.value.filter((i) => i.impliedTagId === props.tagId),
)

// Add implication modal state
const showModal = ref(false)
const impliedSearch = ref('')
const impliedTagId = ref<number | null>(null)
const implHelp = ref('')
const implHelpClass = ref('')
const implLoading = ref(false)
/** The implication whose removal is under way. */
const removing = ref<TagImplication | null>(null)

// The server's best matches for what's typed, leaving out this tag itself.
const impliedOptions = useTagSearch(impliedSearch, () => [props.tagId])

async function loadData() {
  loading.value = true
  loadError.value = null
  try {
    const [found, implications] = await Promise.all([
      api.get<Tag[]>(endpoints.tags.list({ ids: [props.tagId] })),
      api.get<TagImplication[]>(endpoints.tagImplications.list),
    ])

    allImplications.value = implications ?? []
    tagInfo.value = found?.[0] ?? null
  } catch (e) {
    loadError.value = getErrorMessage(e)
  } finally {
    loading.value = false
  }
}

function openModal() {
  impliedSearch.value = ''
  impliedTagId.value = null
  implHelp.value = ''
  implHelpClass.value = ''
  showModal.value = true
}

function selectImplied(tag: Tag) {
  impliedTagId.value = tag.tagId
  impliedSearch.value = tag.tagName
}

async function submitImplication() {
  if (!impliedTagId.value) {
    implHelp.value = 'Please select an implied tag.'
    implHelpClass.value = 'is-danger'
    return
  }

  // Check for duplicate
  const exists = impliesOthers.value.some((i) => i.impliedTagId === impliedTagId.value)
  if (exists) {
    implHelp.value = 'This implication already exists.'
    implHelpClass.value = 'is-warning'
    return
  }

  implLoading.value = true
  try {
    await api.post<TagImplication>(endpoints.tagImplications.list, {
      tagId: props.tagId,
      impliedTagId: impliedTagId.value,
    })
    allImplications.value = (await api.get<TagImplication[]>(endpoints.tagImplications.list)) ?? []
    showModal.value = false
    toast.success('Added the implication')
  } catch (e) {
    if (getErrorCode(e) === 'CycleDetected' || getErrorStatus(e) === 422) {
      implHelp.value = getErrorMessage(e, 'Cannot add this implication — it would create a cycle.')
      implHelpClass.value = 'is-danger'
    } else {
      implHelp.value = getErrorMessage(e, 'Error adding implication.')
      implHelpClass.value = 'is-danger'
    }
  } finally {
    implLoading.value = false
  }
}

async function removeImplication(impl: TagImplication) {
  const sure = await confirm({
    title: 'Remove this implication?',
    message: `"${impl.tagName}" will no longer add "${impl.impliedTagName}". Existing media keep the tags they already have.`,
    confirmLabel: 'Remove',
    danger: true,
  })
  if (!sure) {
    return
  }
  removing.value = impl
  try {
    await api.del(endpoints.tagImplications.byPair(impl.tagId, impl.impliedTagId))
    allImplications.value = (await api.get<TagImplication[]>(endpoints.tagImplications.list)) ?? []
    toast.success('Removed the implication')
  } catch (e) {
    toast.error("Couldn't remove the implication", getErrorMessage(e))
  } finally {
    removing.value = null
  }
}

onMounted(loadData)
</script>

<template>
  <section class="section">
    <div class="container">
      <KitLoadingState v-if="loading" class="page-loading" />

      <KitErrorState
        v-else-if="loadError !== null"
        title="Couldn't load the tag"
        :message="loadError"
        @retry="loadData"
      />

      <KitEmptyState v-else-if="!tagInfo" title="Tag not found.">
        <template #icon><font-awesome-icon icon="fa-solid fa-link" /></template>
      </KitEmptyState>

      <template v-else>
        <KitPageHeader
          :title="tagInfo.tagName"
          :eyebrow="getCategoryNameById(tagInfo.categoryId)"
          :crumbs="[{ label: 'Tags', to: { name: 'tags' } }]"
        >
          <template #description>
            When this tag is added to media, all implied tags below are automatically added too.
            Implications are transitive — if this tag implies <em>A</em> and <em>A</em> implies
            <em>B</em>, then adding this tag will also add both <em>A</em> and <em>B</em>.
          </template>
          <template v-if="authenticated" #actions>
            <button type="button" class="button is-primary" @click="openModal">
              <span class="icon"><font-awesome-icon icon="fa-solid fa-plus" /></span>
              <span>Add Implication</span>
            </button>
          </template>
        </KitPageHeader>

        <!-- This tag implies -->
        <h2 class="title is-5 mt-5">
          <span class="icon"><font-awesome-icon icon="fa-solid fa-arrow-right" /></span>
          <span>This tag implies ({{ impliesOthers.length }})</span>
        </h2>

        <table v-if="impliesOthers.length > 0" class="table is-striped is-hoverable is-fullwidth">
          <thead>
            <tr>
              <th>Implied Tag</th>
              <th v-if="authenticated" class="col-actions">Actions</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="impl in impliesOthers" :key="impl.impliedTagId">
              <td>
                <router-link
                  :to="{ name: 'tag-implications', params: { tagId: impl.impliedTagId } }"
                >
                  <span class="tag is-medium tag--neutral">{{ impl.impliedTagName }}</span>
                </router-link>
              </td>
              <td v-if="authenticated">
                <KitTooltip text="Remove implication">
                  <button
                    type="button"
                    class="button is-small is-danger is-outlined"
                    :class="{ 'is-loading': removing === impl }"
                    :disabled="removing === impl"
                    aria-label="Remove implication"
                    @click="removeImplication(impl)"
                  >
                    <span class="icon"><font-awesome-icon icon="fa-solid fa-trash" /></span>
                  </button>
                </KitTooltip>
              </td>
            </tr>
          </tbody>
        </table>
        <p v-else class="has-text-centered has-text-grey py-4">
          This tag does not imply any other tags.
        </p>

        <hr />

        <!-- Implied by others -->
        <h2 class="title is-5">
          <span class="icon"><font-awesome-icon icon="fa-solid fa-arrow-left" /></span>
          <span>Implied by ({{ impliedByOthers.length }})</span>
        </h2>

        <table v-if="impliedByOthers.length > 0" class="table is-striped is-hoverable is-fullwidth">
          <thead>
            <tr>
              <th>Trigger Tag</th>
              <th v-if="authenticated" class="col-actions">Actions</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="impl in impliedByOthers" :key="impl.tagId">
              <td>
                <router-link :to="{ name: 'tag-implications', params: { tagId: impl.tagId } }">
                  <span class="tag is-medium tag--neutral">{{ impl.tagName }}</span>
                </router-link>
              </td>
              <td v-if="authenticated">
                <KitTooltip text="Remove implication">
                  <button
                    type="button"
                    class="button is-small is-danger is-outlined"
                    :class="{ 'is-loading': removing === impl }"
                    :disabled="removing === impl"
                    aria-label="Remove implication"
                    @click="removeImplication(impl)"
                  >
                    <span class="icon"><font-awesome-icon icon="fa-solid fa-trash" /></span>
                  </button>
                </KitTooltip>
              </td>
            </tr>
          </tbody>
        </table>
        <p v-else class="has-text-centered has-text-grey py-4">No other tags imply this tag.</p>
      </template>

      <KitDialog
        v-model:open="showModal"
        :title="`Add Implication for ${tagInfo?.tagName ?? ''}`"
        :description="`When &quot;${tagInfo?.tagName ?? ''}&quot; is added to a media item, the selected tag will be automatically added too.`"
        submit-label="Add Implication"
        :busy="implLoading"
        @submit="submitImplication"
      >
        <div class="field">
          <label class="label" for="implied-tag-search">Implied Tag</label>
          <div class="control">
            <input
              id="implied-tag-search"
              v-model="impliedSearch"
              class="input"
              type="text"
              placeholder="Search for a tag..."
            />
          </div>
          <div v-if="impliedOptions.length > 0" class="dropdown-list">
            <button
              v-for="t in impliedOptions"
              :key="t.tagId"
              class="dropdown-item"
              :class="{ 'is-active': impliedTagId === t.tagId }"
              type="button"
              @click="selectImplied(t)"
            >
              <span :class="getTextClassById(t.categoryId)">{{ t.tagName }}</span>
              <span class="tag is-small ml-2" :class="getCategoryClassById(t.categoryId)">
                {{ getCategoryNameById(t.categoryId) }}
              </span>
            </button>
          </div>
        </div>
        <p v-if="implHelp" class="help" :class="implHelpClass">
          {{ implHelp }}
        </p>
      </KitDialog>
    </div>
  </section>
</template>

<style scoped>
.dropdown-list {
  border: 1px solid var(--border-strong);
  border-radius: var(--r-md);
  background: var(--surface-1);
  max-height: 200px;
  overflow-y: auto;
  margin-top: var(--sp-1);
}

.dropdown-item {
  border: none;
  font: inherit;
  display: flex;
  align-items: center;
  padding: var(--sp-2) var(--sp-3);
  cursor: pointer;
  font-size: var(--t-md);
  color: var(--text-1);
}

.dropdown-item:hover,
.dropdown-item.is-active {
  background-color: var(--surface-2);
}
</style>
