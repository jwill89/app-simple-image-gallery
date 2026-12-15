<script setup lang="ts">
import { reactive, ref, useTemplateRef } from 'vue'
import { useRoute } from 'vue-router'
import {
  KitAlert,
  KitButton,
  KitCheckbox,
  KitEmptyState,
  KitFormField,
  KitPageHeader,
  KitPagePanel,
  KitTextField,
  KitTurnstileWidget,
} from '@jwill89/shared-components-vue'
import { getErrorMessage, getFieldError } from '../composables/useApi'
import { useSignInForm } from '../composables/useSignInForm'
import {
  MIN_PASSWORD,
  PASSWORD_REFUSED,
  PASSWORD_RULE,
  USERNAME_PATTERN,
  USERNAME_REFUSED,
  USERNAME_RULE,
} from '../constants/account'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()
const route = useRoute()
const { loaded, signupOpen, siteKey, turnstileToken, turnstileError, leave } = useSignInForm()
const turnstile = useTemplateRef<InstanceType<typeof KitTurnstileWidget>>('turnstile')

const username = ref('')
const password = ref('')
const repeated = ref('')
const remember = ref(false)
const errors = reactive({ username: '', password: '', repeated: '', register: '' })
const busy = ref(false)

async function register() {
  if (busy.value) {
    return
  }
  errors.username = USERNAME_PATTERN.test(username.value) ? '' : USERNAME_REFUSED
  errors.password = password.value.length < MIN_PASSWORD ? PASSWORD_REFUSED : ''
  errors.repeated = repeated.value === password.value ? '' : "The passwords don't match."
  errors.register =
    errors.username || errors.password || errors.repeated ? '' : turnstileError.value
  if (Object.values(errors).some((error) => error !== '')) {
    return
  }

  busy.value = true
  try {
    await auth.register({
      username: username.value,
      password: password.value,
      remember: remember.value,
      turnstileToken: turnstileToken.value || undefined,
    })
    leave()
  } catch (e) {
    errors.username = getFieldError(e, 'username')
    errors.password = getFieldError(e, 'password')
    if (!errors.username && !errors.password) {
      errors.register = getErrorMessage(e, 'Could not create the account. Please try again.')
    }
    // A Turnstile token passes once; the next try needs a new one.
    turnstile.value?.reset()
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div>
    <KitEmptyState
      v-if="loaded && !signupOpen"
      title="New accounts aren't being accepted."
      message="If you already have one, sign in."
    >
      <template #icon><font-awesome-icon icon="fa-solid fa-user-lock" /></template>
      <template #actions>
        <KitButton :to="{ name: 'login', query: route.query }">Sign in</KitButton>
      </template>
    </KitEmptyState>
    <template v-else>
      <KitPageHeader
        title="Create an account"
        description="An account keeps your favorites and lists on the server, hides the tags you block, and saves your searches."
      />
      <KitPagePanel>
        <form class="stack" novalidate @submit.prevent="register">
          <p class="note">Every field is needed.</p>
          <KitFormField
            v-slot="field"
            label="Username"
            :hint="USERNAME_RULE"
            :error="errors.username"
          >
            <!-- eslint-disable vuejs-accessibility/no-autofocus -- the first field: focusing it is what arriving at a sign-up page is for -->
            <KitTextField
              v-model="username"
              v-bind="field"
              autocomplete="username"
              autocapitalize="none"
              spellcheck="false"
              autofocus
            />
            <!-- eslint-enable vuejs-accessibility/no-autofocus -->
          </KitFormField>
          <KitFormField
            v-slot="field"
            label="Password"
            :hint="PASSWORD_RULE"
            :error="errors.password"
          >
            <KitTextField
              v-model="password"
              v-bind="field"
              type="password"
              revealable
              autocomplete="new-password"
            />
          </KitFormField>
          <KitFormField v-slot="field" label="Password again" :error="errors.repeated">
            <KitTextField
              v-model="repeated"
              v-bind="field"
              type="password"
              revealable
              autocomplete="new-password"
            />
          </KitFormField>
          <KitCheckbox v-model="remember">Keep me signed in for 30 days</KitCheckbox>
          <KitTurnstileWidget
            v-if="siteKey"
            ref="turnstile"
            v-model="turnstileToken"
            :site-key="siteKey"
            action="register"
          />
          <KitAlert v-if="errors.register" tone="error" live>{{ errors.register }}</KitAlert>
          <KitButton type="submit" variant="primary" :loading="busy">Create account</KitButton>
          <p>
            Have one already?
            <router-link :to="{ name: 'login', query: route.query }">Sign in</router-link>
          </p>
        </form>
      </KitPagePanel>
    </template>
  </div>
</template>
