<script setup lang="ts">
import { ref, onMounted, onUnmounted, useTemplateRef } from 'vue'
import { START_LOCATION, useRouter } from 'vue-router'
import { ConfigProvider, TooltipProvider } from 'reka-ui'
import {
  KitConfirmHost,
  KitLightboxHost,
  KitSkipLink,
  KitToastHost,
} from '@jwill89/shared-components-vue'
import { cspNonce } from './csp'
import { useGalleryStore } from './stores/gallery'
import { useAuthStore } from './stores/auth'
import AppNavbar from './components/AppNavbar.vue'
import AppFooter from './components/AppFooter.vue'
import ErrorBoundary from './components/ErrorBoundary.vue'

const store = useGalleryStore()
const auth = useAuthStore()
// The style elements Reka adds (a combobox's viewport) carry the page's nonce, or the
// Content-Security-Policy refuses them.
const nonce = cspNonce()
let resizeObserver: ResizeObserver | null = null
const navbar = useTemplateRef('navbar')

// Pages fade from one to the next, but the first page appears as it is: there
// is no page before it to fade from, and fading it in from nothing would leave
// its text washed out (failing contrast) for its first quarter-second.
const fade = ref(false)
const stopFadeWatch = useRouter().afterEach((_to, from) => {
  fade.value = from !== START_LOCATION
})

// The link that started a navigation may leave with the old page, or hide in the
// folded menu, which drops focus to <body>. A new page puts it on <main>, so Tab and
// a screen reader carry on from there. Not on the first load, where the reader
// starts at the top, nor when a page only changes its own URL (another page of the
// gallery, or infinite scroll keeping its place in the address).
const main = useTemplateRef<HTMLElement>('main')
const stopFocusOnNav = useRouter().afterEach((to, from, failure) => {
  if (!failure && from !== START_LOCATION && to.name !== from.name) {
    main.value?.focus({ preventScroll: true })
  }
})

onMounted(() => {
  void store.initialize()
  // Signed in from an earlier visit: who, and their lists and settings.
  void auth.restore()

  // The navbar is fixed over the page, and grows with the search bar on the media
  // listings and with the tags chosen there, so its height is measured for what must
  // clear it: the page itself, the toasts, and an element scrolled into view.
  const bar: unknown = navbar.value?.$el
  if (bar instanceof HTMLElement) {
    resizeObserver = new ResizeObserver(() => {
      document.documentElement.style.setProperty('--navbar-h', `${String(bar.offsetHeight)}px`)
    })
    resizeObserver.observe(bar)
  }
})

onUnmounted(() => {
  resizeObserver?.disconnect()
  stopFadeWatch()
  stopFocusOnNav()
})
</script>

<template>
  <!-- Every KitTooltip needs a TooltipProvider above it — without one the
       injection throws during setup and takes the whole surrounding subtree
       down with it, silently. One provider at the root covers the app and
       shares the open/close delay across every tooltip. -->
  <ConfigProvider :nonce="nonce">
    <TooltipProvider :delay-duration="350" :skip-delay-duration="300">
      <div class="app-shell">
        <KitSkipLink>Skip to content</KitSkipLink>
        <AppNavbar ref="navbar" />
        <main id="main-content" ref="main" class="app-main" tabindex="-1">
          <ErrorBoundary>
            <router-view v-slot="{ Component, route }">
              <Transition name="page-fade" mode="out-in" :css="fade">
                <KeepAlive :include="['GalleryView']">
                  <component
                    :is="Component"
                    class="page"
                    :class="route.meta.width && `page-${route.meta.width}`"
                  />
                </KeepAlive>
              </Transition>
            </router-view>
          </ErrorBoundary>
        </main>
        <AppFooter />
        <!-- The component kit's confirm dialog, lightbox and toasts, each drawn here for
             any page that calls for one. -->
        <KitConfirmHost />
        <KitLightboxHost />
        <KitToastHost />
      </div>
    </TooltipProvider>
  </ConfigProvider>
</template>
