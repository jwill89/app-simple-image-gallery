<script setup lang="ts">
import { ref, reactive, onMounted, computed } from 'vue'
import {
  KitAlert,
  KitButton,
  KitDataTable,
  KitDialog,
  KitFormField,
  KitNumberField,
  KitPageHeader,
  KitTextField,
  KitTextarea,
  confirm,
  useToast,
} from '@jwill89/shared-components-vue'
import type { KitColumn } from '@jwill89/shared-components-vue'
import { useApi, getErrorMessage, getFieldError } from '../composables/useApi'
import { useGalleryStore } from '../stores/gallery'
import { endpoints } from '../api/endpoints'
import type { TagCategory } from '../types'
import { colorToTagClass, VALID_COLORS } from '../constants/categories'
import { useAuthStore } from '../stores/auth'

const api = useApi()
const store = useGalleryStore()
const toast = useToast()

const auth = useAuthStore()
// Editing is an admin's.
const authenticated = computed(() => auth.isAdmin)
const loading = ref(false)
const loadError = ref<string>()
const categories = ref<TagCategory[]>([])

const columns = computed<KitColumn<TagCategory>[]>(() => [
  { key: 'sortOrder', label: 'Order', align: 'end', width: '5rem' },
  { key: 'categoryName', label: 'Name', rowHeader: true },
  { key: 'description', label: 'Description' },
  { key: 'categoryId', label: 'ID', align: 'end', width: '4rem' },
  ...(authenticated.value
    ? [{ key: 'actions', label: 'Actions', hideLabel: true, align: 'end' } as const]
    : []),
])

// The dialog that makes one or edits it
const showModal = ref(false)
const editing = ref<TagCategory | null>(null)
const form = reactive<{
  name: string
  color: string
  description: string
  sortOrder: number | undefined
}>({ name: '', color: 'neutral', description: '', sortOrder: 0 })
const errors = reactive({ name: '', save: '' })
const saving = ref(false)

/** The category whose removal is under way. */
const deleting = ref<number | null>(null)

async function loadCategories() {
  loading.value = true
  try {
    categories.value = (await api.get<TagCategory[]>(endpoints.tagCategories.list)) ?? []
    loadError.value = undefined
  } catch (e) {
    loadError.value = getErrorMessage(e)
    categories.value = []
  } finally {
    loading.value = false
  }
}

function openForm(cat: TagCategory | null) {
  editing.value = cat
  Object.assign(form, {
    name: cat?.categoryName ?? '',
    color: cat?.color ?? 'neutral',
    description: cat?.description ?? '',
    // A new one goes last.
    sortOrder: cat?.sortOrder ?? Math.max(-1, ...categories.value.map((c) => c.sortOrder ?? 0)) + 1,
  })
  Object.assign(errors, { name: '', save: '' })
  showModal.value = true
}

async function submitForm() {
  const name = form.name.trim()
  Object.assign(errors, { name: name === '' ? 'Give the category a name.' : '', save: '' })
  if (errors.name) {
    return
  }

  saving.value = true
  try {
    const payload = {
      categoryName: name,
      color: form.color,
      description: form.description.trim(),
      sortOrder: form.sortOrder ?? 0,
    }

    if (editing.value) {
      await api.patch<TagCategory>(endpoints.tagCategories.byId(editing.value.categoryId), payload)
    } else {
      await api.post<TagCategory>(endpoints.tagCategories.list, payload)
    }
    showModal.value = false
    toast.success(`${editing.value ? 'Saved' : 'Created'} the category "${name}"`)
    await loadCategories()
    void store.refreshTags()
  } catch (e) {
    errors.name = getFieldError(e, 'categoryName')
    errors.save = errors.name ? '' : getErrorMessage(e)
  } finally {
    saving.value = false
  }
}

async function deleteCategory(cat: TagCategory) {
  const sure = await confirm({
    title: `Delete the category "${cat.categoryName}"?`,
    message: "It can be deleted only when no tags are in it. It can't be undone.",
    confirmLabel: 'Delete',
    danger: true,
  })
  if (!sure) {
    return
  }
  deleting.value = cat.categoryId
  try {
    await api.del(endpoints.tagCategories.byId(cat.categoryId))
    await loadCategories()
    void store.refreshTags()
    toast.success(`Deleted the category "${cat.categoryName}"`)
  } catch (e) {
    toast.error("Couldn't delete the category", getErrorMessage(e))
  } finally {
    deleting.value = null
  }
}

onMounted(loadCategories)
</script>

<template>
  <div>
    <KitPageHeader
      title="Tag Categories"
      :crumbs="[{ label: 'Tags', to: { name: 'tags' } }]"
      description="Every tag is in one category, which gives it its color wherever it appears."
    >
      <template #crumb-icon><font-awesome-icon icon="fa-solid fa-tags" /></template>
      <template v-if="authenticated" #actions>
        <KitButton variant="primary" @click="openForm(null)">
          <template #icon><font-awesome-icon icon="fa-solid fa-plus" /></template>
          New category
        </KitButton>
      </template>
    </KitPageHeader>

    <KitDataTable
      :rows="categories"
      :columns="columns"
      row-key="categoryId"
      label="Tag categories"
      :loading="loading"
      :error="loadError"
      error-title="Couldn't load the categories"
      empty-title="No categories yet"
      stack-below="40rem"
      @retry="loadCategories"
    >
      <template #cell-categoryName="{ row }">
        <span class="tag-chip" :class="colorToTagClass(row.color)">{{ row.categoryName }}</span>
      </template>
      <template #cell-actions="{ row }">
        <div class="row-actions">
          <KitButton variant="plain" size="small" @click="openForm(row)">
            Edit <span class="visually-hidden">{{ row.categoryName }}</span>
          </KitButton>
          <KitButton
            variant="plain"
            size="small"
            :loading="deleting === row.categoryId"
            @click="deleteCategory(row)"
          >
            Delete <span class="visually-hidden">{{ row.categoryName }}</span>
          </KitButton>
        </div>
      </template>
    </KitDataTable>

    <KitDialog
      v-model:open="showModal"
      :title="editing ? 'Edit category' : 'New category'"
      :submit-label="editing ? 'Save' : 'Create category'"
      :busy="saving"
      @submit="submitForm"
    >
      <KitFormField v-slot="field" label="Name" :error="errors.name" required>
        <KitTextField v-model="form.name" v-bind="field" autocomplete="off" />
      </KitFormField>
      <KitFormField v-slot="field" label="Color" group>
        <div :id="field.id" class="cluster" role="radiogroup" :aria-labelledby="field.labelledBy">
          <label
            v-for="color in VALID_COLORS"
            :key="color"
            class="tag-chip color-choice"
            :class="colorToTagClass(color)"
          >
            <input v-model="form.color" type="radio" name="category-color" :value="color" />
            {{ color }}
          </label>
        </div>
      </KitFormField>
      <KitFormField
        v-slot="field"
        label="Description"
        hint="Shown beside the category in the guide to the tag colors."
      >
        <KitTextarea v-model="form.description" v-bind="field" :rows="2" />
      </KitFormField>
      <KitFormField
        v-slot="field"
        label="Place in the order"
        hint="Categories and their tags are listed lowest first."
      >
        <KitNumberField v-model="form.sortOrder" v-bind="field" :min="0" />
      </KitFormField>
      <KitAlert v-if="errors.save" tone="error" title="Couldn't save the category" live>
        {{ errors.save }}
      </KitAlert>
    </KitDialog>
  </div>
</template>

<style scoped>
/* Each color as a tag would wear it, with its radio button in it: the kit's own choices
   show words alone. */
.color-choice {
  gap: var(--sp-2);
  min-height: 2.75rem;
  padding-inline: var(--sp-3);
  font-size: var(--t-md);
  text-transform: capitalize;
  cursor: pointer;
}

.color-choice input {
  width: 1rem;
  height: 1rem;
  margin: 0;
  accent-color: currentcolor;
}
</style>
