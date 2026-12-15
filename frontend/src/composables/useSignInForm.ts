import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'

/**
 * What the sign-in and sign-up pages share: where to go once signed in, whether sign-up is
 * open, and Cloudflare Turnstile's check.
 */
export function useSignInForm() {
  const auth = useAuthStore()
  const router = useRouter()
  const route = useRoute()

  const loaded = ref(false)
  const signupOpen = ref(false)
  const siteKey = ref<string | null>(null)
  const turnstileToken = ref('')

  /** What to say while Turnstile's check is still to pass, if there is one. */
  const turnstileError = computed(() =>
    siteKey.value !== null && turnstileToken.value === ''
      ? "Wait for the check that you're not a bot, then try again."
      : '',
  )

  /** Back where the sign-in link was, if it was on this site. */
  function leave() {
    const target = route.query.redirect
    const isOurs = typeof target === 'string' && target.startsWith('/') && !target.startsWith('//')
    void router.replace(isOurs ? target : '/')
  }

  if (auth.isSignedIn) {
    leave()
  }

  onMounted(async () => {
    const config = await auth.loadConfig().catch(() => null)
    // Where the server can't be asked, the sign-up form still shows, and sending it says why.
    signupOpen.value = config?.signupOpen ?? true
    siteKey.value = config?.turnstileSiteKey ?? null
    loaded.value = true
  })

  return { loaded, signupOpen, siteKey, turnstileToken, turnstileError, leave }
}
