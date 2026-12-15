<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import {
  KitButton,
  KitDataTable,
  KitDialog,
  KitFormField,
  KitPageHeader,
  KitTextField,
  confirm,
  useToast,
} from '@jwill89/shared-components-vue'
import type { KitColumn } from '@jwill89/shared-components-vue'
import { useApi, getErrorMessage, getFieldError } from '../composables/useApi'
import { endpoints } from '../api/endpoints'
import { MIN_PASSWORD, PASSWORD_REFUSED, PASSWORD_RULE } from '../constants/account'
import { useAuthStore } from '../stores/auth'
import type { User } from '../types'
import SignInGate from '../components/SignInGate.vue'

const api = useApi()
const auth = useAuthStore()
const toast = useToast()

const COLUMNS: KitColumn<User>[] = [
  { key: 'username', label: 'Username', rowHeader: true, sortable: true },
  {
    key: 'role',
    label: 'Role',
    sortable: true,
    text: (user) => (user.isAdmin ? 'Admin' : 'Member'),
  },
  {
    key: 'createdAt',
    label: 'Joined',
    sortable: true,
    text: (user) =>
      user.createdAt === null ? 'Unknown' : new Date(user.createdAt).toLocaleDateString(),
    sortValue: (user) => user.createdAt ?? '',
  },
  { key: 'actions', label: 'Actions', hideLabel: true, align: 'end' },
]

const users = ref<User[]>([])
const loading = ref(false)
const loadError = ref<string>()

async function loadUsers() {
  if (!auth.isAdmin) {
    return
  }
  loading.value = true
  loadError.value = undefined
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
  if (newPassword.value.length < MIN_PASSWORD) {
    passwordError.value = PASSWORD_REFUSED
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
</script>

<template>
  <div>
    <SignInGate admin>
      <KitPageHeader
        title="Users"
        description="An admin can't remove their own admin role or delete their own account. Another admin does either from here."
      />

      <KitDataTable
        :rows="users"
        :columns="COLUMNS"
        row-key="id"
        label="Users"
        :count-text="(count) => `${count.toLocaleString()} account${count === 1 ? '' : 's'}`"
        :loading="loading"
        :error="loadError"
        error-title="Couldn't load the accounts"
        stack-below="40rem"
        @retry="loadUsers"
      >
        <template #cell-username="{ row }">
          {{ row.username }}
          <span v-if="isYou(row)" class="tag-chip tag--neutral">you</span>
        </template>
        <template #cell-actions="{ row }">
          <div class="row-actions">
            <KitButton
              v-if="!isYou(row)"
              variant="plain"
              size="small"
              :aria-label="
                row.isAdmin ? `Remove admin from ${row.username}` : `Make admin: ${row.username}`
              "
              @click="setAdmin(row, !row.isAdmin)"
            >
              {{ row.isAdmin ? 'Remove admin' : 'Make admin' }}
            </KitButton>
            <KitButton
              variant="plain"
              size="small"
              :aria-label="`Set password for ${row.username}`"
              @click="askPassword(row)"
            >
              Set password
            </KitButton>
            <KitButton
              v-if="!isYou(row)"
              variant="plain"
              size="small"
              :loading="deleting === row.id"
              :aria-label="`Delete ${row.username}`"
              @click="deleteUser(row)"
            >
              Delete
            </KitButton>
          </div>
        </template>
      </KitDataTable>

      <KitDialog
        :open="passwordFor !== null"
        :title="`New password for ${passwordFor?.username ?? ''}`"
        description="They'll be signed out everywhere, and sign in with this one."
        submit-label="Set password"
        :busy="settingPassword"
        @update:open="passwordFor = null"
        @submit="setPassword"
      >
        <KitFormField
          v-slot="field"
          label="New password"
          :hint="PASSWORD_RULE"
          :error="passwordError"
          required
        >
          <KitTextField
            v-model="newPassword"
            v-bind="field"
            type="password"
            revealable
            autocomplete="new-password"
          />
        </KitFormField>
      </KitDialog>
    </SignInGate>
  </div>
</template>
