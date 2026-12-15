import { createRouter, createWebHistory } from 'vue-router'
import type { RouteLocationNormalized } from 'vue-router'
import { useGalleryStore } from '../stores/gallery'
import { pageSize } from '../constants/paging'
import { positiveNumber } from './query'

/**
 * Which of the navbar's controls a route shows.
 *
 * `showBlur`      — the page renders media, so the blur toggle does something.
 * `showSearchBar` — the page is the media listing, so the search bar under the
 *                   navigation shows: the tag search, the saved searches and how
 *                   many items to show (a page size, or continuous scrolling).
 *
 * These are declared per route rather than derived from a chain of negations in
 * the navbar, which leaves the per-page select and infinite-scroll toggle live
 * on pages where they do nothing, such as /favorites (a fixed page size) and
 * the 404 page.
 *
 * `width`       — the page's width, one of layout.css's, which App.vue gives its frame:
 *                 `narrow` for a form, `reading` for prose and settings, `wide` for an item
 *                 or the widest tables, `full` for the media. Without one, a list's.
 */
declare module 'vue-router' {
  interface RouteMeta {
    title?: string
    showBlur?: boolean
    showSearchBar?: boolean
    width?: 'narrow' | 'reading' | 'wide' | 'full'
  }
}

const isMediaGrid = (r: RouteLocationNormalized) =>
  r.name === 'media' || r.name === 'media-with-tags'

const router = createRouter({
  history: createWebHistory('/'),
  routes: [
    {
      path: '/',
      redirect: '/media/1/40',
    },
    {
      path: '/media/:page?/:perPage?',
      name: 'media',
      component: () => import('../views/GalleryView.vue'),
      meta: { title: 'Media', showBlur: true, showSearchBar: true, width: 'full' },
      props: (route) => {
        const pp = Number(route.params.perPage)
        return {
          page: Number(route.params.page) || 1,
          perPage: pageSize(pp),
        }
      },
    },
    {
      path: '/media/:page/:perPage/with-tags/:tags',
      name: 'media-with-tags',
      component: () => import('../views/GalleryView.vue'),
      meta: { title: 'Media', showBlur: true, showSearchBar: true, width: 'full' },
      props: (route) => {
        const pp = Number(route.params.perPage)
        return {
          page: Number(route.params.page) || 1,
          perPage: pageSize(pp),
          tags: route.params.tags as string,
        }
      },
    },
    {
      path: '/media/:id/tags',
      name: 'media-tags',
      component: () => import('../views/MediaTagsView.vue'),
      meta: { title: 'Media Tags', showBlur: true, width: 'wide' },
      props: (route) => ({
        mediaId: Number(route.params.id),
      }),
    },
    {
      // Same detail view, but reached via Random — the `/random/` path segment
      // (rather than a query string) records that provenance for the navbar and
      // breadcrumb.
      path: '/random/media/:id/tags',
      name: 'media-random',
      component: () => import('../views/MediaTagsView.vue'),
      meta: { title: 'Random Media', showBlur: true, width: 'wide' },
      props: (route) => ({
        mediaId: Number(route.params.id),
      }),
    },
    {
      path: '/tags',
      name: 'tags',
      meta: { title: 'Tags' },
      component: () => import('../views/TagListView.vue'),
    },
    {
      path: '/tags/categories',
      name: 'tag-categories',
      meta: { title: 'Tag Categories' },
      component: () => import('../views/TagCategoriesView.vue'),
    },
    {
      path: '/tags/danbooru-rules',
      name: 'danbooru-rules',
      meta: { title: 'Danbooru Import Rules' },
      component: () => import('../views/DanbooruRulesView.vue'),
    },
    {
      path: '/tags/:tagId',
      name: 'tag-implications',
      meta: { title: 'Tag Implications' },
      component: () => import('../views/TagImplicationsView.vue'),
      props: (route) => ({
        tagId: Number(route.params.tagId),
      }),
    },
    {
      path: '/favorites',
      name: 'favorites',
      // Renders media (so blur applies), a fixed number to a page, so no
      // items-per-page select.
      meta: { title: 'Favorites', showBlur: true, width: 'full' },
      component: () => import('../views/FavoritesView.vue'),
      props: (route) => ({
        list: positiveNumber(route.query.list),
        page: positiveNumber(route.query.page),
      }),
    },
    {
      path: '/upload',
      name: 'upload',
      meta: { title: 'Upload' },
      component: () => import('../views/UploadView.vue'),
    },
    {
      path: '/duplicates',
      name: 'duplicates',
      // Side-by-side comparison images honor `blurThumbnails`, so the blur
      // toggle shows although this is an admin page.
      meta: { title: 'Duplicates', showBlur: true },
      component: () => import('../views/DuplicatesView.vue'),
    },
    {
      path: '/login',
      name: 'login',
      meta: { title: 'Sign in', width: 'narrow' },
      component: () => import('../views/LoginView.vue'),
    },
    {
      path: '/register',
      name: 'register',
      meta: { title: 'Create an account', width: 'narrow' },
      component: () => import('../views/RegisterView.vue'),
    },
    {
      path: '/account',
      name: 'account',
      meta: { title: 'Account', width: 'reading' },
      component: () => import('../views/AccountView.vue'),
    },
    {
      path: '/users',
      name: 'users',
      meta: { title: 'Users' },
      component: () => import('../views/UsersView.vue'),
    },
    {
      path: '/privacy',
      name: 'privacy',
      meta: { title: 'Privacy', width: 'reading' },
      component: () => import('../views/PrivacyView.vue'),
    },
    {
      path: '/accessibility',
      name: 'accessibility',
      meta: { title: 'Accessibility', width: 'reading' },
      component: () => import('../views/AccessibilityView.vue'),
    },
    {
      path: '/:pathMatch(.*)*',
      name: 'not-found',
      meta: { title: 'Not Found' },
      component: () => import('../views/NotFoundView.vue'),
    },
  ],
  // `scrollBehavior` is deprecated in vue-router, but its replacement,
  // ScrollRestoration, is still in `vue-router/experimental`.
  // eslint-disable-next-line @typescript-eslint/no-deprecated -- the replacement is still experimental
  scrollBehavior(to, from, savedPosition) {
    // The infinite-scroll gallery manages its own scroll: it syncs the URL to
    // the position while scrolling and restores the position manually on return
    // (its DOM is kept alive). So never auto-scroll when landing on it.
    if (isMediaGrid(to) && useGalleryStore().infiniteScroll) {
      return false
    }
    // A list searched or sorted stays where it is; another page of it starts at the top.
    if (to.path === from.path && to.query.page === from.query.page) {
      return false
    }
    // Everywhere else: restore on back/forward, otherwise go to the top.
    if (savedPosition) {
      return savedPosition
    }
    return { top: 0, behavior: 'smooth' }
  },
})

// Set document title from route meta
router.afterEach((to) => {
  // `meta.title` is typed by the RouteMeta declaration above, so no cast.
  document.title = to.meta.title ? `${to.meta.title} - Gallery` : 'Gallery'
})

export default router
