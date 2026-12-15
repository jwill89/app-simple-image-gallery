<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import {
  KitAlert,
  KitDialog,
  KitFormField,
  KitPagePanel,
  KitPasskeyList,
  KitTextField,
  passkeyFailure,
  usePasskeys,
  useToast,
} from '@jwill89/shared-components-vue'
import type { PublicKeyCredentialCreationOptionsJSON } from '@simplewebauthn/browser'
import { useApi, getErrorCode, getErrorMessage, getFieldError } from '../composables/useApi'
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

const list = ref<Passkey[]>([])
const listed = computed(() =>
  list.value.map((passkey) => ({ ...passkey, createdAt: passkey.createdAt ?? undefined })),
)
const loading = ref(true)
const loadError = ref<string>()

async function load() {
  loading.value = true
  loadError.value = undefined
  try {
    list.value = (await api.get<Passkey[]>(endpoints.account.passkeys)) ?? []
  } catch (e) {
    loadError.value = getErrorMessage(e)
  } finally {
    loading.value = false
  }
}
onMounted(load)

// ── Add ──────────────────────────────────────────────────────────────
const addOpen = ref(false)
const form = reactive({ password: '', name: '' })
const errors = reactive({ password: '', name: '', add: '' })
const adding = ref(false)

function openAdd() {
  Object.assign(form, { password: '', name: '' })
  Object.assign(errors, { password: '', name: '', add: '' })
  addOpen.value = true
}

/** The new passkey, or nothing when the browser's prompt was closed. */
function makePasskey(): Promise<Passkey | undefined> {
  const name = form.name.trim()
  return passkeys.add({
    options: async () => {
      const options = await api.post<PublicKeyCredentialCreationOptionsJSON>(
        endpoints.account.passkeyOptions,
        { password: form.password },
      )
      if (!options) {
        throw new Error('The server sent no passkey options.')
      }
      return options
    },
    // With no name given, the server names it after where it is kept.
    verify: (credential) =>
      api.post<Passkey>(endpoints.account.passkeys, {
        credential,
        ...(name === '' ? {} : { name }),
      }),
  })
}

async function add() {
  Object.assign(errors, {
    password: form.password === '' ? 'Enter your password.' : '',
    name: '',
    add: '',
  })
  if (errors.password) {
    return
  }
  adding.value = true
  try {
    const passkey = await makePasskey()
    if (passkey) {
      list.value.push(passkey)
      addOpen.value = false
      toast.success(`Added the passkey "${passkey.name}"`, 'You can sign in with it now.')
    }
  } catch (e) {
    const failure = passkeyFailure(e)
    if (failure === 'already-added') {
      errors.add = 'That passkey is already added to your account.'
    } else if (failure === 'device') {
      errors.add = "This device or browser couldn't make a passkey."
    } else if (getErrorCode(e) === 'IncorrectPassword') {
      errors.password = getErrorMessage(e)
    } else {
      errors.name = getFieldError(e, 'name')
      errors.add = errors.name ? '' : getErrorMessage(e)
    }
  } finally {
    adding.value = false
  }
}

// ── Rename and remove, once the list has asked about either ──────────
async function rename(id: number, name: string) {
  try {
    const renamed = await api.patch<Passkey>(endpoints.account.passkey(id), { name })
    list.value = list.value.map((p) => (p.id === id && renamed ? renamed : p))
  } catch (e) {
    toast.error("Couldn't rename the passkey", getErrorMessage(e))
  }
}

async function remove(id: number, name: string) {
  try {
    await api.del(endpoints.account.passkey(id))
    list.value = list.value.filter((p) => p.id !== id)
    toast.success(`Removed the passkey "${name}"`)
  } catch (e) {
    toast.error("Couldn't remove the passkey", getErrorMessage(e))
  }
}
</script>

<template>
  <KitPagePanel
    title="Passkeys"
    description="Sign in with your phone, computer or password manager instead of your password. A passkey works only on this site, and your password still works too."
  >
    <KitPasskeyList
      :passkeys="listed"
      :loading="loading"
      :error="loadError"
      @add="openAdd"
      @retry="load"
      @rename="(passkey, name) => rename(Number(passkey.id), name)"
      @remove="(passkey) => remove(Number(passkey.id), passkey.name)"
    >
      <template #icon><font-awesome-icon icon="fa-solid fa-key" /></template>
      <template #add-icon><font-awesome-icon icon="fa-solid fa-plus" /></template>
    </KitPasskeyList>

    <KitDialog
      v-model:open="addOpen"
      title="Add a passkey"
      submit-label="Continue"
      :busy="adding"
      @submit="add"
    >
      <!-- For the password manager, which fills in the password of the account this names. -->
      <input
        :value="auth.user?.username"
        aria-label="Username"
        autocomplete="username"
        hidden
        readonly
      />
      <KitFormField
        v-slot="field"
        label="Your password"
        hint="So that only you can add a way into your account."
        :error="errors.password"
        required
      >
        <KitTextField
          v-model="form.password"
          v-bind="field"
          type="password"
          revealable
          autocomplete="current-password"
        />
      </KitFormField>
      <KitFormField
        v-slot="field"
        label="Name"
        hint="Left empty, it is named after where it's kept."
        :error="errors.name"
      >
        <KitTextField v-model="form.name" v-bind="field" maxlength="64" autocomplete="off" />
      </KitFormField>
      <KitAlert v-if="errors.add" tone="error" title="Couldn't add the passkey" live>
        {{ errors.add }}
      </KitAlert>
    </KitDialog>
  </KitPagePanel>
</template>
