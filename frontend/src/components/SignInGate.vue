<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import { KitEmptyState } from '@jwill89/shared-components-vue'
import { useAuthStore } from '../stores/auth'

/**
 * Shows its content to a signed-in account (an admin's, with `admin`), and
 * otherwise says what is needed, with a sign-in link that comes back here.
 */
const props = withDefaults(defineProps<{ admin?: boolean }>(), { admin: false })

const auth = useAuthStore()
const route = useRoute()

const allowed = computed(() => (props.admin ? auth.isAdmin : auth.isSignedIn))
const signInLink = computed(() => ({ name: 'login', query: { redirect: route.fullPath } }))
</script>

<template>
  <slot v-if="allowed" />
  <KitEmptyState
    v-else-if="auth.isSignedIn"
    title="This page is for admins."
    message="Your account isn't an admin. An admin can make it one from the Users page."
  >
    <template #icon><font-awesome-icon icon="fa-solid fa-lock" /></template>
  </KitEmptyState>
  <KitEmptyState
    v-else
    title="Sign in to see this page."
    :message="admin ? 'It needs an admin account.' : undefined"
  >
    <template #icon><font-awesome-icon icon="fa-solid fa-lock" /></template>
    <template #actions>
      <router-link :to="signInLink" class="button">
        <span class="icon"><font-awesome-icon icon="fa-solid fa-right-to-bracket" /></span>
        <span>Sign in</span>
      </router-link>
    </template>
  </KitEmptyState>
</template>
