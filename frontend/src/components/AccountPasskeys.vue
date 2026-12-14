<script setup lang="ts">
import { onMounted, ref } from 'vue'
import {
  KitAlert,
  KitDialog,
  KitEmptyState,
  KitErrorState,
  confirm,
  useToast,
} from '@jwill89/shared-components-vue'
import { useApi, getErrorMessage, getFieldError } from '../composables/useApi'
import {
  passkeysSupported,
  passkeyCanceled,
  passkeyErrorMessage,
  usePasskeys,
} from '../composables/usePasskeys'
import { endpoints } from '../api/endpoints'
import { useAuthStore } from '../stores/auth'
import type { Passkey } from '../types'

/**
 * The Account page's passkeys: the ones the account signs in with, a way to
 * add another (after the password), and to rename or remove each.
 */
const api = useApi()
const passkeys = usePasskeys()
const auth = useAuthStore()
const toast = useToast()
const supported = passkeysSupported()

const list = ref<Passkey[]>([])
const loading = ref(true)
const loadError = ref<string | null>(null)

async function load() {
  loading.value = true
  loadError.value = null
  try {
    list.value = (await api.get<Passkey[]>(endpoints.account.passkeys)) ?? []
  } catch (e) {
    loadError.value = getErrorMessage(e)
  } finally {
    loading.value = false
  }
}
onMounted(load)

function when(iso: string | null): string {
  return iso === null ? 'never' : new Date(iso).toLocaleDateString()
}

// ── Add ──────────────────────────────────────────────────────────────
const addOpen = ref(false)
const addPassword = ref('')
const addName = ref('')
const addError = ref('')
const adding = ref(false)

function openAdd() {
  addPassword.value = addName.value = addError.value = ''
  addOpen.value = true
}

async function add() {
  if (adding.value) {
    return
  }
  if (addPassword.value === '') {
    addError.value = 'Enter your password.'
    return
  }
  adding.value = true
  addError.value = ''
  try {
    const passkey = await passkeys.add(addPassword.value, addName.value.trim())
    if (passkey) {
      list.value.push(passkey)
    }
    addOpen.value = false
    toast.success(
      `Added the passkey "${passkey?.name ?? 'Passkey'}"`,
      'You can sign in with it now.',
    )
  } catch (e) {
    if (!passkeyCanceled(e)) {
      addError.value =
        getFieldError(e, 'name') || passkeyErrorMessage(e, 'Could not add the passkey.')
    }
  } finally {
    adding.value = false
  }
}

// ── Rename ───────────────────────────────────────────────────────────
const renaming = ref<number | null>(null)
const newName = ref('')

function startRename(passkey: Passkey) {
  renaming.value = passkey.id
  newName.value = passkey.name
}

async function finishRename() {
  const id = renaming.value
  const name = newName.value.trim()
  renaming.value = null
  if (id === null || name === '') {
    return
  }
  try {
    const renamed = await api.patch<Passkey>(endpoints.account.passkey(id), { name })
    list.value = list.value.map((p) => (p.id === id && renamed ? renamed : p))
  } catch (e) {
    toast.error("Couldn't rename the passkey", getErrorMessage(e))
  }
}

// ── Remove ───────────────────────────────────────────────────────────
/** The passkey whose removal is under way. */
const removing = ref<number | null>(null)

async function remove(passkey: Passkey) {
  const sure = await confirm({
    title: 'Remove this passkey?',
    message: `"${passkey.name}" won't sign you in any more. Your phone or password manager keeps listing it until you delete it there too.`,
    confirmLabel: 'Remove passkey',
    danger: true,
  })
  if (!sure) {
    return
  }
  removing.value = passkey.id
  try {
    await api.del(endpoints.account.passkey(passkey.id))
    list.value = list.value.filter((p) => p.id !== passkey.id)
    toast.success(`Removed the passkey "${passkey.name}"`)
  } catch (e) {
    toast.error("Couldn't remove the passkey", getErrorMessage(e))
  } finally {
    removing.value = null
  }
}
</script>

<template>
  <div class="box">
    <h2 class="title is-5">Passkeys</h2>
    <p class="section-note">
      Sign in with your phone, computer or password manager instead of your password. A passkey
      works only on this site, and your password still works too.
    </p>

    <KitAlert v-if="!supported" class="mb-3">This browser can't use passkeys.</KitAlert>
    <KitErrorState
      v-else-if="loadError !== null"
      title="Couldn't load your passkeys"
      :message="loadError"
      @retry="load"
    />
    <template v-else-if="!loading">
      <KitEmptyState
        v-if="list.length === 0"
        title="No passkeys yet."
        message="Add one to sign in without typing your password."
      >
        <template #icon><font-awesome-icon icon="fa-solid fa-key" /></template>
      </KitEmptyState>
      <ul v-else class="passkeys">
        <li v-for="passkey in list" :key="passkey.id">
          <template v-if="renaming === passkey.id">
            <input
              v-model="newName"
              class="input is-small"
              aria-label="New name"
              maxlength="64"
              @keyup.enter="finishRename"
              @keyup.escape="renaming = null"
            />
            <button type="button" class="button is-small" @click="finishRename">Save</button>
          </template>
          <template v-else>
            <span class="icon passkey-icon"><font-awesome-icon icon="fa-solid fa-key" /></span>
            <span class="passkey-name">{{ passkey.name }}</span>
            <span class="passkey-meta">
              Added {{ when(passkey.createdAt) }} · last used {{ when(passkey.lastUsedAt) }}
            </span>
            <button type="button" class="button is-small is-text" @click="startRename(passkey)">
              Rename
            </button>
            <button
              type="button"
              class="button is-small is-text has-text-danger"
              :class="{ 'is-loading': removing === passkey.id }"
              :disabled="removing === passkey.id"
              @click="remove(passkey)"
            >
              Remove
            </button>
          </template>
        </li>
      </ul>
    </template>

    <button
      v-if="supported"
      type="button"
      class="button mt-3"
      :disabled="loading || loadError !== null"
      @click="openAdd"
    >
      <span class="icon"><font-awesome-icon icon="fa-solid fa-plus" /></span>
      <span>Add a passkey</span>
    </button>

    <KitDialog
      v-model:open="addOpen"
      title="Add a passkey"
      submit-label="Continue"
      :busy="adding"
      @submit="add"
    >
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
        <label class="label" for="passkey-password">Your password</label>
        <input
          id="passkey-password"
          v-model="addPassword"
          class="input"
          type="password"
          autocomplete="current-password"
        />
        <p class="help">So that only you can add a way into your account.</p>
      </div>
      <div class="field">
        <label class="label" for="passkey-name">Name (optional)</label>
        <input
          id="passkey-name"
          v-model="addName"
          class="input"
          type="text"
          maxlength="64"
          placeholder="Named after where it's kept, if left empty"
        />
      </div>
      <KitAlert v-if="addError" tone="error" live>{{ addError }}</KitAlert>
    </KitDialog>
  </div>
</template>

<style scoped>
.section-note {
  max-width: 70ch;
  color: var(--text-2);
  font-size: var(--t-sm);
  margin-bottom: var(--sp-3);
}

.passkeys {
  display: flex;
  flex-direction: column;
  gap: var(--sp-2);
}

.passkeys li {
  display: flex;
  align-items: center;
  gap: var(--sp-2);
  flex-wrap: wrap;
}

.passkey-icon {
  color: var(--text-2);
}

.passkey-name {
  font-weight: 600;
}

.passkey-meta {
  color: var(--text-2);
  font-size: var(--t-sm);
  margin-right: auto;
}
</style>
