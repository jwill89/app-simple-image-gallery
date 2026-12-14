<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import { KitDialog, KitEmptyState, KitPageHeader, useToast } from '@jwill89/shared-components-vue'
import { useApi, getErrorMessage, getFieldError } from '../composables/useApi'
import { endpoints } from '../api/endpoints'
import { useAuthStore } from '../stores/auth'
import { useAccountStore } from '../stores/account'
import { useGalleryStore } from '../stores/gallery'
import type { SavedSearch } from '../types'
import SignInGate from '../components/SignInGate.vue'
import TagMultiSelect from '../components/TagMultiSelect.vue'
import AccountPasskeys from '../components/AccountPasskeys.vue'

const api = useApi()
const router = useRouter()
const auth = useAuthStore()
const account = useAccountStore()
const gallery = useGalleryStore()
const toast = useToast()

// ── Password ─────────────────────────────────────────────────────────
const currentPassword = ref('')
const newPassword = ref('')
const confirmPassword = ref('')
const passwordError = ref('')
const changingPassword = ref(false)
const passwordReady = computed(
  () =>
    currentPassword.value !== '' &&
    newPassword.value.length >= 8 &&
    newPassword.value === confirmPassword.value,
)

async function changePassword() {
  if (!passwordReady.value) {
    return
  }
  changingPassword.value = true
  passwordError.value = ''
  try {
    await api.patch(endpoints.account.password, {
      currentPassword: currentPassword.value,
      password: newPassword.value,
    })
    currentPassword.value = newPassword.value = confirmPassword.value = ''
    toast.success('Changed your password', 'Your other sign-ins are signed out.')
  } catch (e) {
    passwordError.value =
      getFieldError(e, 'password') || getErrorMessage(e, 'Could not change the password.')
  } finally {
    changingPassword.value = false
  }
}

// ── Blocked tags ─────────────────────────────────────────────────────
// The picker's chips are the blocked tags: adding one blocks it, removing one
// unblocks it.
const blockedIds = computed(() => account.blockedTags.map((t) => t.tagId))

async function onBlockedChange(ids: number[]) {
  const before = new Set(blockedIds.value)
  const after = new Set(ids)
  try {
    for (const id of after) {
      const tag = gallery.tagById(id)
      if (!before.has(id) && tag) {
        await account.block(tag)
      }
    }
    for (const id of before) {
      if (!after.has(id)) {
        await account.unblock(id)
      }
    }
  } catch (e) {
    toast.error("Couldn't change your blocked tags", getErrorMessage(e))
  }
}

// ── Saved searches ───────────────────────────────────────────────────
const renaming = ref<number | null>(null)
const newName = ref('')

function searchRoute(search: SavedSearch) {
  return { name: 'media-with-tags', params: { page: 1, perPage: 40, tags: search.query } }
}

function startRename(search: SavedSearch) {
  renaming.value = search.searchId
  newName.value = search.name
}

async function finishRename() {
  const id = renaming.value
  const name = newName.value.trim()
  renaming.value = null
  if (id === null || name === '') {
    return
  }
  try {
    await account.renameSearch(id, name)
  } catch (e) {
    toast.error("Couldn't rename the search", getErrorMessage(e))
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
  <section class="section">
    <div class="container account-page">
      <SignInGate>
        <KitPageHeader
          :title="auth.user?.username ?? 'Account'"
          :description="auth.isAdmin ? 'Admin account' : 'Account'"
        />

        <div class="box">
          <h2 class="title is-5">Blocked tags</h2>
          <p class="section-note">
            Media carrying any of these tags is left out of your listings, searches and random
            picks. Opening one directly asks before showing it.
          </p>
          <TagMultiSelect
            :model-value="blockedIds"
            placeholder="Add a tag to block..."
            @update:model-value="onBlockedChange"
          />
        </div>

        <div class="box">
          <h2 class="title is-5">Saved searches</h2>
          <KitEmptyState
            v-if="account.searches.length === 0"
            title="No saved searches yet."
            message="Search by tags, then choose Save this search from the bookmark menu."
          >
            <template #icon><font-awesome-icon icon="fa-regular fa-bookmark" /></template>
          </KitEmptyState>
          <ul v-else class="saved-searches">
            <li v-for="search in account.searches" :key="search.searchId">
              <template v-if="renaming === search.searchId">
                <input
                  v-model="newName"
                  class="input is-small"
                  aria-label="New name"
                  maxlength="60"
                  @keyup.enter="finishRename"
                  @keyup.escape="renaming = null"
                />
                <button type="button" class="button is-small" @click="finishRename">Save</button>
              </template>
              <template v-else>
                <router-link :to="searchRoute(search)" class="search-name">{{
                  search.name
                }}</router-link>
                <code class="search-query">{{ search.query }}</code>
                <button type="button" class="button is-small is-text" @click="startRename(search)">
                  Rename
                </button>
                <button
                  type="button"
                  class="button is-small is-text has-text-danger"
                  @click="deleteSearch(search)"
                >
                  Delete
                </button>
              </template>
            </li>
          </ul>
        </div>

        <AccountPasskeys />

        <form class="box" @submit.prevent="changePassword">
          <h2 class="title is-5">Change password</h2>
          <input
            :value="auth.user?.username"
            type="text"
            autocomplete="username"
            class="is-hidden"
            aria-hidden="true"
            tabindex="-1"
            readonly
          />
          <div class="field">
            <label class="label" for="current-password">Current password</label>
            <input
              id="current-password"
              v-model="currentPassword"
              class="input"
              type="password"
              autocomplete="current-password"
            />
          </div>
          <div class="field">
            <label class="label" for="new-password">New password</label>
            <input
              id="new-password"
              v-model="newPassword"
              class="input"
              type="password"
              autocomplete="new-password"
            />
            <p v-if="newPassword && newPassword.length < 8" class="help is-danger">
              At least 8 characters.
            </p>
          </div>
          <div class="field">
            <label class="label" for="confirm-password">New password again</label>
            <input
              id="confirm-password"
              v-model="confirmPassword"
              class="input"
              type="password"
              autocomplete="new-password"
            />
            <p v-if="confirmPassword && confirmPassword !== newPassword" class="help is-danger">
              The passwords don't match.
            </p>
          </div>
          <p v-if="passwordError" class="help is-danger mb-3" role="alert">{{ passwordError }}</p>
          <button
            type="submit"
            class="button"
            :class="{ 'is-loading': changingPassword }"
            :disabled="!passwordReady"
          >
            Change password
          </button>
        </form>

        <div class="box">
          <h2 class="title is-5">Delete account</h2>
          <p v-if="auth.isAdmin" class="section-note">
            An admin can't delete their own account. Ask another admin to remove your admin role on
            the Users page, and the account can be deleted from here.
          </p>
          <template v-else>
            <p class="section-note">
              Deletes your account with its lists, blocked tags, saved searches and passkeys. The
              media stays in the gallery.
            </p>
            <button type="button" class="button is-danger is-outlined" @click="askDelete">
              Delete my account
            </button>
          </template>
        </div>

        <KitDialog
          v-model:open="deleteOpen"
          title="Delete your account?"
          description="Your lists, blocked tags, saved searches and passkeys go with it. It can't be undone. Enter your password to confirm."
          alert
          danger
          submit-label="Delete account"
          :busy="deleting"
          @submit="deleteAccount"
        >
          <div>
            <input
              v-model="deletePassword"
              class="input"
              type="password"
              autocomplete="current-password"
              aria-label="Password"
            />
            <p v-if="deleteError" class="help is-danger" role="alert">{{ deleteError }}</p>
          </div>
        </KitDialog>
      </SignInGate>
    </div>
  </section>
</template>

<style scoped>
/* In Bulma's layer, where its container's own widths still win from 1216px up, as they
   always have on this page. */
@layer base {
  .account-page {
    max-width: 48rem;
  }
}

.section-note {
  max-width: 70ch;
  color: var(--text-2);
  font-size: var(--t-sm);
  margin-bottom: var(--sp-3);
}

.saved-searches {
  display: flex;
  flex-direction: column;
  gap: var(--sp-2);
}

.saved-searches li {
  display: flex;
  align-items: center;
  gap: var(--sp-2);
  flex-wrap: wrap;
}

.search-name {
  font-weight: 600;
}

.search-query {
  color: var(--text-2);
  font-size: var(--t-sm);
  margin-right: auto;
}
</style>
