<script setup lang="ts">
import { onMounted, reactive, ref, useTemplateRef } from 'vue'
import { useRoute } from 'vue-router'
import {
  KitAlert,
  KitButton,
  KitCheckbox,
  KitFormField,
  KitPageHeader,
  KitPagePanel,
  KitTextField,
  KitTurnstileWidget,
  passkeyFailure,
  usePasskeys,
} from '@jwill89/shared-components-vue'
import type { PublicKeyCredentialRequestOptionsJSON } from '@simplewebauthn/browser'
import { getErrorCode, getErrorMessage, useApi } from '../composables/useApi'
import { useSignInForm } from '../composables/useSignInForm'
import { endpoints } from '../api/endpoints'
import { useAuthStore } from '../stores/auth'
import type { SignInResponse } from '../types'

const api = useApi()
const auth = useAuthStore()
const route = useRoute()
const { loaded, signupOpen, siteKey, turnstileToken, turnstileError, leave } = useSignInForm()
const turnstile = useTemplateRef<InstanceType<typeof KitTurnstileWidget>>('turnstile')

const username = ref('')
const password = ref('')
const remember = ref(false)
const errors = reactive({ username: '', password: '', signIn: '' })
const busy = ref(false)

async function signIn() {
  if (busy.value) {
    return
  }
  errors.username = username.value === '' ? 'Enter your username.' : ''
  errors.password = password.value === '' ? 'Enter your password.' : ''
  errors.signIn = errors.username || errors.password ? '' : turnstileError.value
  if (errors.username || errors.password || errors.signIn) {
    return
  }

  busy.value = true
  try {
    await auth.signIn({
      username: username.value,
      password: password.value,
      remember: remember.value,
      turnstileToken: turnstileToken.value || undefined,
    })
    leave()
  } catch (e) {
    errors.signIn = getErrorMessage(e, 'Could not sign in. Please try again.')
    password.value = ''
    // A Turnstile token passes once; the next try needs a new one.
    turnstile.value?.reset()
  } finally {
    busy.value = false
  }
}

// ── Passkeys ─────────────────────────────────────────────────────────
const passkeys = usePasskeys()
const passkeyBusy = ref(false)
/** Whether the username field offers saved passkeys, as this browser can. */
let autofills = false

onMounted(async () => {
  autofills = passkeys.supported && (await passkeys.autofillSupported())
  if (autofills) {
    void offerPasskeys()
  }
})

/**
 * Signs in with a passkey, and says whether it did: the browser's prompt may be closed. With
 * autofill, the request waits for the person to pick one from the username field's suggestions,
 * so "keep me signed in" is read when the answer comes.
 */
async function askForPasskey(autofill: boolean): Promise<boolean> {
  const result = await passkeys.signIn({
    autofill,
    options: async () => {
      const options = await api.post<PublicKeyCredentialRequestOptionsJSON>(
        endpoints.auth.passkeyOptions,
        {},
      )
      if (!options) {
        throw new Error('The server sent no passkey options.')
      }
      return options
    },
    verify: (credential) =>
      api.post<SignInResponse>(endpoints.auth.passkey, { credential, remember: remember.value }),
  })
  if (!result) {
    return false
  }
  await auth.signedIn(result)
  leave()
  return true
}

function passkeyMessage(e: unknown): string {
  return passkeyFailure(e) === undefined
    ? getErrorMessage(e, 'Could not sign in with that passkey.')
    : "This device or browser couldn't use a passkey."
}

/**
 * Offers saved passkeys in the username field's autofill. A passkey the server turned down (or
 * one answering a challenge more than five minutes old) is reported, and the offer made again;
 * any other failure ends it.
 */
async function offerPasskeys() {
  try {
    await askForPasskey(true)
  } catch (e) {
    errors.signIn = passkeyMessage(e)
    if (['PasskeyExpired', 'PasskeyNotAccepted'].includes(getErrorCode(e))) {
      void offerPasskeys()
    }
  }
}

async function signInWithPasskey() {
  if (passkeyBusy.value) {
    return
  }
  passkeyBusy.value = true
  errors.signIn = ''
  let isDone = false
  try {
    isDone = await askForPasskey(false)
  } catch (e) {
    errors.signIn = passkeyMessage(e)
  } finally {
    passkeyBusy.value = false
  }
  // Asking here ended the autofill offer; make it again.
  if (autofills && !isDone) {
    void offerPasskeys()
  }
}
</script>

<template>
  <div>
    <KitPageHeader title="Sign in" />
    <KitPagePanel>
      <form class="stack" novalidate @submit.prevent="signIn">
        <KitFormField v-slot="field" label="Username" :error="errors.username">
          <!-- eslint-disable vuejs-accessibility/no-autofocus -- the first field: focusing it is what arriving at a sign-in page is for -->
          <KitTextField
            v-model="username"
            v-bind="field"
            autocomplete="username webauthn"
            autocapitalize="none"
            spellcheck="false"
            autofocus
          />
          <!-- eslint-enable vuejs-accessibility/no-autofocus -->
        </KitFormField>
        <KitFormField v-slot="field" label="Password" :error="errors.password">
          <KitTextField
            v-model="password"
            v-bind="field"
            type="password"
            revealable
            autocomplete="current-password"
          />
        </KitFormField>
        <KitCheckbox v-model="remember">Keep me signed in for 30 days</KitCheckbox>
        <KitTurnstileWidget
          v-if="siteKey"
          ref="turnstile"
          v-model="turnstileToken"
          :site-key="siteKey"
          action="login"
        />
        <KitAlert v-if="errors.signIn" tone="error" live>{{ errors.signIn }}</KitAlert>
        <KitButton type="submit" variant="primary" :loading="busy">Sign in</KitButton>
        <template v-if="passkeys.supported">
          <p class="or" aria-hidden="true">or</p>
          <KitButton :loading="passkeyBusy" @click="signInWithPasskey">
            <template #icon><font-awesome-icon icon="fa-solid fa-key" /></template>
            Sign in with a passkey
          </KitButton>
        </template>
        <p v-if="loaded && signupOpen">
          No account?
          <router-link :to="{ name: 'register', query: route.query }">Create one</router-link>
        </p>
      </form>
    </KitPagePanel>
  </div>
</template>

<style scoped>
.or {
  display: flex;
  align-items: center;
  gap: var(--sp-3);
  color: var(--text-2);
  font-size: var(--t-sm);
}

.or::before,
.or::after {
  content: '';
  flex: 1;
  border-top: 1px solid var(--border);
}
</style>
