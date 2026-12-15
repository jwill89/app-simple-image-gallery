<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import {
  KitAlert,
  KitButton,
  KitDialog,
  KitEmptyState,
  KitFormField,
  KitPageHeader,
  KitPagePanel,
  KitTextField,
  useToast,
} from '@jwill89/shared-components-vue'
import { useApi, getErrorCode, getErrorMessage, getFieldError } from '../composables/useApi'
import { endpoints } from '../api/endpoints'
import { MIN_PASSWORD, PASSWORD_REFUSED, PASSWORD_RULE } from '../constants/account'
import { useAuthStore } from '../stores/auth'
import { useAccountStore } from '../stores/account'
import { useGalleryStore } from '../stores/gallery'
import type { SavedSearch } from '../types'
import SignInGate from '../components/SignInGate.vue'
import TagTermSearch from '../components/TagTermSearch.vue'
import AccountPasskeys from '../components/AccountPasskeys.vue'

const api = useApi()
const router = useRouter()
const auth = useAuthStore()
const account = useAccountStore()
const gallery = useGalleryStore()
const toast = useToast()

// ── Password ─────────────────────────────────────────────────────────
const passwords = reactive({ current: '', next: '', repeated: '' })
const passwordErrors = reactive({ current: '', next: '', repeated: '', save: '' })
const changingPassword = ref(false)

async function changePassword() {
  Object.assign(passwordErrors, {
    current: passwords.current === '' ? 'Enter your current password.' : '',
    next: passwords.next.length < MIN_PASSWORD ? PASSWORD_REFUSED : '',
    repeated: passwords.repeated === passwords.next ? '' : "The passwords don't match.",
    save: '',
  })
  if (passwordErrors.current || passwordErrors.next || passwordErrors.repeated) {
    return
  }
  changingPassword.value = true
  try {
    await api.patch(endpoints.account.password, {
      currentPassword: passwords.current,
      password: passwords.next,
    })
    Object.assign(passwords, { current: '', next: '', repeated: '' })
    toast.success('Changed your password', 'Your other sign-ins are signed out.')
  } catch (e) {
    passwordErrors.next = getFieldError(e, 'password')
    if (getErrorCode(e) === 'IncorrectPassword') {
      passwordErrors.current = getErrorMessage(e)
    } else if (!passwordErrors.next) {
      passwordErrors.save = getErrorMessage(e)
    }
  } finally {
    changingPassword.value = false
  }
}

// ── Blocked tags ─────────────────────────────────────────────────────
// The picker's chips are the blocked tags, by name: adding one blocks it, removing one
// unblocks it.
const blockedNames = computed(() => account.blockedTags.map((t) => t.tagName))

async function onBlockedChange(names: string[]) {
  const after = new Set(names)
  try {
    for (const name of names) {
      const tag = gallery.tagByName(name)
      if (!blockedNames.value.includes(name) && tag) {
        await account.block(tag)
      }
    }
    for (const tag of [...account.blockedTags]) {
      if (!after.has(tag.tagName)) {
        await account.unblock(tag.tagId)
      }
    }
  } catch (e) {
    toast.error("Couldn't change your blocked tags", getErrorMessage(e))
  }
}

// ── Saved searches ───────────────────────────────────────────────────
const renaming = ref<SavedSearch | null>(null)
const newName = ref('')
const nameError = ref('')
const savingName = ref(false)

function searchRoute(search: SavedSearch) {
  return { name: 'media-with-tags', params: { page: 1, perPage: 40, tags: search.query } }
}

function startRename(search: SavedSearch) {
  renaming.value = search
  newName.value = search.name
  nameError.value = ''
}

async function finishRename() {
  const name = newName.value.trim()
  if (!renaming.value) {
    return
  }
  if (name === '') {
    nameError.value = 'Give the search a name.'
    return
  }
  savingName.value = true
  try {
    await account.renameSearch(renaming.value.searchId, name)
    renaming.value = null
  } catch (e) {
    nameError.value = getErrorMessage(e)
  } finally {
    savingName.value = false
  }
}

async function deleteSearch(search: SavedSearch) {
  try {
    await account.deleteSearch(search.searchId)
    toast.success(`Deleted the saved search "${search.name}"`)
  } catch (e) {
    toast.error("Couldn't delete the search", getErrorMessage(e))
  }
}

// ── Delete the account ───────────────────────────────────────────────
const deleteOpen = ref(false)
const deletePassword = ref('')
const deleteError = ref('')
const deleting = ref(false)
const deleteNote = computed(() =>
  auth.isAdmin
    ? "An admin can't delete their own account. Ask another admin to remove your admin role on the Users page, and the account can be deleted from here."
    : 'Deletes your account with its lists, blocked tags, saved searches and passkeys. The media stays in the gallery.',
)

function askDelete() {
  deletePassword.value = ''
  deleteError.value = ''
  deleteOpen.value = true
}

async function deleteAccount() {
  if (deletePassword.value === '') {
    deleteError.value = 'Enter your password.'
    return
  }
  deleting.value = true
  deleteError.value = ''
  try {
    await api.del(endpoints.account.self, { password: deletePassword.value })
    deleteOpen.value = false
    toast.success('Deleted your account')
    // The server signed this browser out with it.
    auth.sessionEnded()
    void router.push('/')
  } catch (e) {
    deleteError.value = getErrorMessage(e, 'Could not delete the account.')
  } finally {
    deleting.value = false
  }
}
</script>

<template>
  <div>
    <SignInGate>
      <KitPageHeader
        :title="auth.user?.username ?? 'Account'"
        :description="auth.isAdmin ? 'Admin account' : 'Account'"
      />

      <div class="stack">
        <KitPagePanel
          title="Blocked tags"
          description="Media carrying any of these tags is left out of your listings, searches and random picks. Opening one directly asks before showing it."
        >
          <KitFormField v-slot="field" label="Block a tag">
            <TagTermSearch
              :model-value="blockedNames"
              v-bind="field"
              placeholder="Search for a tag..."
              no-submit
              @update:model-value="onBlockedChange"
            />
          </KitFormField>
        </KitPagePanel>

        <KitPagePanel title="Saved searches">
          <KitEmptyState
            v-if="account.searches.length === 0"
            title="No saved searches yet."
            message="Search by tags, then choose Save this search from the bookmark menu."
          >
            <template #icon><font-awesome-icon icon="fa-regular fa-bookmark" /></template>
          </KitEmptyState>
          <ul v-else class="row-list">
            <li v-for="search in account.searches" :key="search.searchId">
              <span class="saved-search">
                <router-link :to="searchRoute(search)">{{ search.name }}</router-link>
                <code>{{ search.query }}</code>
              </span>
              <span class="row-actions">
                <KitButton
                  variant="plain"
                  size="small"
                  :aria-label="`Rename ${search.name}`"
                  @click="startRename(search)"
                >
                  Rename
                </KitButton>
                <KitButton
                  variant="plain"
                  size="small"
                  :aria-label="`Delete ${search.name}`"
                  @click="deleteSearch(search)"
                >
                  Delete
                </KitButton>
              </span>
            </li>
          </ul>
        </KitPagePanel>

        <AccountPasskeys />

        <KitPagePanel title="Change password">
          <form class="stack" novalidate @submit.prevent="changePassword">
            <!-- For the password manager, which saves the new password under this name. -->
            <input
              :value="auth.user?.username"
              aria-label="Username"
              autocomplete="username"
              hidden
              readonly
            />
            <KitFormField
              v-slot="field"
              label="Current password"
              :error="passwordErrors.current"
              required
            >
              <KitTextField
                v-model="passwords.current"
                v-bind="field"
                type="password"
                revealable
                autocomplete="current-password"
              />
            </KitFormField>
            <KitFormField
              v-slot="field"
              label="New password"
              :hint="PASSWORD_RULE"
              :error="passwordErrors.next"
              required
            >
              <KitTextField
                v-model="passwords.next"
                v-bind="field"
                type="password"
                revealable
                autocomplete="new-password"
              />
            </KitFormField>
            <KitFormField
              v-slot="field"
              label="New password again"
              :error="passwordErrors.repeated"
              required
            >
              <KitTextField
                v-model="passwords.repeated"
                v-bind="field"
                type="password"
                revealable
                autocomplete="new-password"
              />
            </KitFormField>
            <KitAlert
              v-if="passwordErrors.save"
              tone="error"
              title="Couldn't change the password"
              live
            >
              {{ passwordErrors.save }}
            </KitAlert>
            <div>
              <KitButton type="submit" :loading="changingPassword">Change password</KitButton>
            </div>
          </form>
        </KitPagePanel>

        <KitPagePanel title="Delete account" :description="deleteNote">
          <KitButton v-if="!auth.isAdmin" variant="danger" @click="askDelete">
            Delete my account
          </KitButton>
        </KitPagePanel>
      </div>

      <KitDialog
        :open="renaming !== null"
        title="Rename this search"
        width="narrow"
        submit-label="Save"
        :busy="savingName"
        @update:open="renaming = null"
        @submit="finishRename"
      >
        <KitFormField v-slot="field" label="Name" :error="nameError" required>
          <KitTextField v-model="newName" v-bind="field" maxlength="60" autocomplete="off" />
        </KitFormField>
      </KitDialog>

      <KitDialog
        v-model:open="deleteOpen"
        title="Delete your account?"
        description="Your lists, blocked tags, saved searches and passkeys go with it. It can't be undone."
        alert
        danger
        submit-label="Delete account"
        :busy="deleting"
        @submit="deleteAccount"
      >
        <KitFormField
          v-slot="field"
          label="Your password"
          hint="So that only you can delete your account."
          :error="deleteError"
          required
        >
          <KitTextField
            v-model="deletePassword"
            v-bind="field"
            type="password"
            revealable
            autocomplete="current-password"
          />
        </KitFormField>
      </KitDialog>
    </SignInGate>
  </div>
</template>

<style scoped>
.saved-search {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 0 var(--sp-3);
  min-width: 0;
}

.saved-search a {
  display: inline-flex;
  align-items: center;
  min-width: 2.75rem;
  min-height: 2.75rem;
  font-weight: 600;
}
</style>
