<script setup lang="ts">
import { ref, computed, onMounted, watch } from 'vue'
import {
  KitButton,
  KitDialog,
  KitEmptyState,
  KitErrorState,
  KitFormField,
  KitIconButton,
  KitLoadingState,
  KitPageHeader,
  KitPagePanel,
  confirm,
  useToast,
} from '@jwill89/shared-components-vue'
import { useApi, getErrorMessage } from '../composables/useApi'
import { endpoints } from '../api/endpoints'
import type { Tag, TagImplication } from '../types'
import { getCategoryNameById } from '../constants/categories'
import TagPicker from '../components/TagPicker.vue'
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

/** Both ways round: the tags this one adds, and the tags that add it. */
const sides = computed(() => [
  {
    title: 'This tag implies',
    empty: 'This tag does not imply any other tags.',
    rows: allImplications.value
      .filter((i) => i.tagId === props.tagId)
      .map((impl) => ({ impl, tagId: impl.impliedTagId, tagName: impl.impliedTagName })),
  },
  {
    title: 'Implied by',
    empty: 'No other tags imply this tag.',
    rows: allImplications.value
      .filter((i) => i.impliedTagId === props.tagId)
      .map((impl) => ({ impl, tagId: impl.tagId, tagName: impl.tagName })),
  },
])

// The dialog that adds one
const showModal = ref(false)
const impliedTagId = ref<number | null>(null)
const addError = ref('')
const adding = ref(false)
/** The implication whose removal is under way. */
const removing = ref<TagImplication | null>(null)

/** Not to be picked: the tag itself, and what it implies already. */
const taken = computed(() => [
  props.tagId,
  ...allImplications.value.filter((i) => i.tagId === props.tagId).map((i) => i.impliedTagId),
])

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
  impliedTagId.value = null
  addError.value = ''
  showModal.value = true
}

async function submitImplication() {
  if (impliedTagId.value === null) {
    addError.value = 'Choose the tag it implies.'
    return
  }

  adding.value = true
  try {
    await api.post<TagImplication>(endpoints.tagImplications.list, {
      tagId: props.tagId,
      impliedTagId: impliedTagId.value,
    })
    allImplications.value = (await api.get<TagImplication[]>(endpoints.tagImplications.list)) ?? []
    showModal.value = false
    toast.success('Added the implication')
  } catch (e) {
    // Such as a circle: the tag picked implies this one.
    addError.value = getErrorMessage(e)
  } finally {
    adding.value = false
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
// Another tag's page, from a link on this one.
watch(() => props.tagId, loadData)
</script>

<template>
  <div>
    <KitLoadingState v-if="loading" class="page-loading" />

    <KitErrorState
      v-else-if="loadError !== null"
      title="Couldn't load the tag"
      :message="loadError"
      @retry="loadData"
    />

    <KitEmptyState v-else-if="!tagInfo" title="Tag not found.">
      <template #icon><font-awesome-icon icon="fa-solid fa-link" /></template>
      <template #actions>
        <KitButton :to="{ name: 'tags' }">See all tags</KitButton>
      </template>
    </KitEmptyState>

    <template v-else>
      <KitPageHeader
        :title="tagInfo.tagName"
        :eyebrow="getCategoryNameById(tagInfo.categoryId)"
        :crumbs="[{ label: 'Tags', to: { name: 'tags' } }]"
      >
        <template #crumb-icon><font-awesome-icon icon="fa-solid fa-tags" /></template>
        <template #description>
          When this tag is added to media, all implied tags below are automatically added too.
          Implications are transitive — if this tag implies <em>A</em> and <em>A</em> implies
          <em>B</em>, then adding this tag will also add both <em>A</em> and <em>B</em>.
        </template>
        <template v-if="authenticated" #actions>
          <KitButton variant="primary" @click="openModal">
            <template #icon><font-awesome-icon icon="fa-solid fa-plus" /></template>
            Add implication
          </KitButton>
        </template>
      </KitPageHeader>

      <div class="panel-grid">
        <KitPagePanel
          v-for="side in sides"
          :key="side.title"
          :title="`${side.title} (${side.rows.length})`"
        >
          <ul v-if="side.rows.length > 0" class="row-list">
            <li v-for="row in side.rows" :key="row.tagId">
              <router-link
                class="tag-link"
                :to="{ name: 'tag-implications', params: { tagId: row.tagId } }"
              >
                <span class="tag-chip tag--neutral">{{ row.tagName }}</span>
              </router-link>
              <KitIconButton
                v-if="authenticated"
                :label="`Remove the implication of ${row.tagName}`"
                variant="plain"
                :loading="removing === row.impl"
                @click="removeImplication(row.impl)"
              >
                <font-awesome-icon icon="fa-solid fa-trash" />
              </KitIconButton>
            </li>
          </ul>
          <p v-else class="note">{{ side.empty }}</p>
        </KitPagePanel>
      </div>
    </template>

    <KitDialog
      v-model:open="showModal"
      :title="`Add an implication for &quot;${tagInfo?.tagName ?? ''}&quot;`"
      :description="`Media given &quot;${tagInfo?.tagName ?? ''}&quot; will be given the tag you choose too.`"
      submit-label="Add implication"
      :busy="adding"
      @submit="submitImplication"
    >
      <KitFormField v-slot="field" label="Implied tag" :error="addError" required>
        <TagPicker v-model="impliedTagId" v-bind="field" :leave-out="taken" />
      </KitFormField>
    </KitDialog>
  </div>
</template>

<style scoped>
.tag-link {
  display: inline-flex;
  align-items: center;
  min-width: 2.75rem;
  min-height: 2.75rem;
  text-decoration: none;
}

.tag-link:hover {
  text-decoration: underline;
}
</style>
