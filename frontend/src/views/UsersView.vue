<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import {
  KitDialog,
  KitErrorState,
  KitLoadingState,
  KitPageHeader,
  confirm,
  useToast,
} from '@jwill89/shared-components-vue'
import { useApi, getErrorMessage, getFieldError } from '../composables/useApi'
import { endpoints } from '../api/endpoints'
import { useAuthStore } from '../stores/auth'
import type { User } from '../types'
import SignInGate from '../components/SignInGate.vue'

const api = useApi()
const auth = useAuthStore()
const toast = useToast()

const users = ref<User[]>([])
const loading = ref(false)
const loadError = ref<string | null>(null)

async function loadUsers() {
  if (!auth.isAdmin) {
    return
  }
  loading.value = true
  loadError.value = null
  try {
    users.value = (await api.get<User[]>(endpoints.users.all)) ?? []
  } catch (e) {
    loadError.value = getErrorMessage(e)
  } finally {
    loading.value = false
  }
}

onMounted(loadUsers)
watch(() => auth.isAdmin, loadUsers)

/** Whether this row is the signed-in admin's own, which another admin changes. */
function isYou(user: User): boolean {
  return user.id === auth.user?.id
}

function replace(user: User) {
  users.value = users.value.map((u) => (u.id === user.id ? user : u))
}

async function setAdmin(user: User, isAdmin: boolean) {
  try {
    const updated = await api.patch<User>(endpoints.users.byId(user.id), { isAdmin })
    if (updated) {
      replace(updated)
    }
    toast.success(
      isAdmin ? `${user.username} is now an admin` : `${user.username} is no longer an admin`,
    )
  } catch (e) {
    toast.error("Couldn't change the account", getErrorMessage(e))
  }
}

// ── Set a password ───────────────────────────────────────────────────
const passwordFor = ref<User | null>(null)
const newPassword = ref('')
const passwordError = ref('')
const settingPassword = ref(false)

function askPassword(user: User) {
  passwordFor.value = user
  newPassword.value = ''
  passwordError.value = ''
}

async function setPassword() {
  const user = passwordFor.value
  if (!user) {
    return
  }
  if (newPassword.value.length < 8) {
    passwordError.value = 'At least 8 characters.'
    return
  }
  settingPassword.value = true
  try {
    await api.patch<User>(endpoints.users.byId(user.id), { password: newPassword.value })
    passwordFor.value = null
    toast.success(`${user.username} has a new password`, 'They are signed out everywhere.')
  } catch (e) {
    passwordError.value =
      getFieldError(e, 'password') || getErrorMessage(e, 'Could not set the password.')
  } finally {
    settingPassword.value = false
  }
}

// ── Delete ───────────────────────────────────────────────────────────
/** The account whose deletion is under way. */
const deleting = ref<number | null>(null)

async function deleteUser(user: User) {
  const sure = await confirm({
    title: `Delete ${user.username}'s account?`,
    message:
      "Their lists, blocked tags and saved searches go with it. The media stays. It can't be undone.",
    confirmLabel: 'Delete',
    danger: true,
  })
  if (!sure) {
    return
  }
  deleting.value = user.id
  try {
    await api.del(endpoints.users.byId(user.id))
    users.value = users.value.filter((u) => u.id !== user.id)
    toast.success(`Deleted ${user.username}'s account`)
  } catch (e) {
    toast.error("Couldn't delete the account", getErrorMessage(e))
  } finally {
    deleting.value = null
  }
}

function joined(user: User): string {
  return user.createdAt === null ? 'unknown' : new Date(user.createdAt).toLocaleDateString()
}
</script>

<template>
  <section class="section">
    <div class="container">
      <SignInGate admin>
        <KitPageHeader
          title="Users"
          :description="
            users.length === 0
              ? undefined
              : `${users.length.toLocaleString()} account${users.length === 1 ? '' : 's'}`
          "
        />
        <KitLoadingState v-if="loading && users.length === 0" class="page-loading" />
        <KitErrorState
          v-else-if="loadError !== null"
          title="Couldn't load the accounts"
          :message="loadError"
          @retry="loadUsers"
        />
        <div v-else class="table-container">
          <table class="table is-fullwidth is-hoverable">
            <thead>
              <tr>
                <th>Username</th>
                <th>Role</th>
                <th>Joined</th>
                <th><span class="is-sr-only">Actions</span></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="user in users" :key="user.id">
                <td>
                  {{ user.username }}
                  <span v-if="isYou(user)" class="tag is-small ml-1">you</span>
                </td>
                <td>{{ user.isAdmin ? 'Admin' : 'Member' }}</td>
                <td>{{ joined(user) }}</td>
                <td class="actions">
                  <button
                    v-if="!isYou(user)"
                    type="button"
                    class="button is-small"
                    @click="setAdmin(user, !user.isAdmin)"
                  >
                    {{ user.isAdmin ? 'Remove admin' : 'Make admin' }}
                  </button>
                  <button type="button" class="button is-small" @click="askPassword(user)">
                    Set password
                  </button>
                  <button
                    v-if="!isYou(user)"
                    type="button"
                    class="button is-small is-danger is-outlined"
                    :class="{ 'is-loading': deleting === user.id }"
                    :disabled="deleting === user.id"
                    @click="deleteUser(user)"
                  >
                    Delete
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
          <p class="help">
            An admin can't remove their own admin role or delete their own account. Another admin
            does either from here.
          </p>
        </div>

        <KitDialog
          :open="passwordFor !== null"
          :title="`New password for ${passwordFor?.username ?? ''}`"
          description="They'll be signed out everywhere, and sign in with this one."
          submit-label="Set password"
          :busy="settingPassword"
          @update:open="passwordFor = null"
          @submit="setPassword"
        >
          <div>
            <input
              v-model="newPassword"
              class="input"
              type="password"
              autocomplete="new-password"
              aria-label="New password"
            />
            <p v-if="passwordError" class="help is-danger" role="alert">{{ passwordError }}</p>
          </div>
        </KitDialog>
      </SignInGate>
    </div>
  </section>
</template>

<style scoped>
.actions {
  display: flex;
  gap: var(--sp-1);
  flex-wrap: wrap;
  justify-content: flex-end;
}
</style>
