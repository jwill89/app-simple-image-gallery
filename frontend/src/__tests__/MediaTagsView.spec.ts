import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia, type Pinia } from 'pinia'
import { KitToastHost, dismissAllToasts } from '@jwill89/shared-components-vue'
import type * as UseApiModule from '../composables/useApi'
import { ApiError } from '../composables/useApi'
import { useAuthStore } from '../stores/auth'
import type { Tag } from '../types'
import MediaTagsView from '../views/MediaTagsView.vue'

// Taking tags off a media item, against a fake server that keeps each item's tags.

const { get, patch, del } = vi.hoisted(() => ({ get: vi.fn(), patch: vi.fn(), del: vi.fn() }))

vi.mock('../composables/useApi', async (importOriginal) => {
  const actual = await importOriginal<typeof UseApiModule>()
  return {
    ...actual,
    useApi: () => ({ get, post: vi.fn(), put: vi.fn(), patch, del, upload: vi.fn() }),
  }
})

vi.mock('vue-router', () => ({
  useRouter: () => ({ push: vi.fn(), replace: vi.fn(), back: vi.fn() }),
  useRoute: () => ({ fullPath: '/', name: 'media-tags', params: {} }),
}))

const tag = (tagId: number, tagName: string): Tag => ({ tagId, tagName, categoryId: 1 })
const ALL = [tag(1, 'cat'), tag(2, 'night'), tag(3, 'outdoors')]
/** What each item carries on the server. */
let held: Record<number, Tag[]>

let pinia: Pinia
let host: VueWrapper
let page: VueWrapper

async function openItem(mediaId: number) {
  page = mount(MediaTagsView, {
    props: { mediaId },
    global: {
      plugins: [pinia],
      stubs: {
        RouterLink: { template: '<a><slot /></a>' },
        FontAwesomeIcon: true,
        KitTooltip: { template: '<div><slot /></div>' },
        TagMultiSelect: true,
        TagCategoryLegend: true,
        AppMenu: true,
        AppLightbox: true,
        KitDialog: true,
      },
    },
  })
  await flushPromises()
}

const toasts = () => [...document.querySelectorAll('.kit-toast')].map((t) => t.textContent)
const names = () => page.findAll('.tag-badge').map((badge) => badge.text())

async function remove(tagName: string) {
  const badge = page.findAll('.tag-badge').find((b) => b.text() === tagName)
  await badge!.get('button').trigger('click')
  await flushPromises()
}

async function undo() {
  const button = [...document.querySelectorAll<HTMLButtonElement>('.kit-toast button')].find(
    (b) => b.textContent.trim() === 'Undo',
  )
  button!.click()
  await flushPromises()
}

beforeEach(() => {
  pinia = createPinia()
  setActivePinia(pinia)
  useAuthStore().user = { id: 1, username: 'admin', isAdmin: true, createdAt: '' }
  held = { 10: [...ALL], 11: [tag(1, 'cat')] }
  get.mockReset()
  get.mockImplementation((url: string) => {
    const id = Number(/^\/media\/(\d+)\?include=tags/.exec(url)?.[1])
    return Promise.resolve(
      held[id] && {
        mediaId: id,
        mediaType: 'image',
        fileName: `${id}.jpg`,
        fileTime: '2026-01-01T00:00:00Z',
        hash: 'abc',
        tags: held[id],
      },
    )
  })
  del.mockReset()
  del.mockImplementation((url: string) => {
    const [id = 0, tagId = 0] = [...url.matchAll(/\d+/g)].map(Number)
    held[id] = held[id]!.filter((t) => t.tagId !== tagId)
    return Promise.resolve(held[id])
  })
  patch.mockReset()
  patch.mockImplementation((url: string, { tagIds }: { tagIds: number[] }) => {
    const id = Number(/\d+/.exec(url)?.[0])
    held[id] = [...held[id]!, ...ALL.filter((t) => tagIds.includes(t.tagId))]
    return Promise.resolve(held[id])
  })
  host = mount(KitToastHost, { attachTo: document.body })
})

afterEach(() => {
  dismissAllToasts()
  page.unmount()
  host.unmount()
  document.body.innerHTML = ''
})

describe('MediaTagsView', () => {
  it('offers to put a removed tag back', async () => {
    await openItem(10)

    await remove('night')
    expect(names()).toEqual(['cat', 'outdoors'])
    expect(toasts()).toHaveLength(1)
    expect(toasts()[0]).toContain('Removed the tag "night"')

    await undo()
    expect(patch).toHaveBeenCalledExactlyOnceWith('/media/10/tags', { tagIds: [2] })
    expect(names()).toContain('night')
    expect(toasts()).toEqual([])
  })

  it('keeps one offer for a run of removals, which puts them all back', async () => {
    await openItem(10)

    await remove('cat')
    await remove('night')
    await remove('outdoors')
    expect(toasts()).toHaveLength(1)
    expect(toasts()[0]).toContain('Removed 3 tags')
    expect(toasts()[0]).toContain('cat, night, outdoors')

    await undo()
    expect(patch).toHaveBeenCalledExactlyOnceWith('/media/10/tags', { tagIds: [1, 2, 3] })
  })

  it('takes the offer away with the item it is about', async () => {
    await openItem(10)
    await remove('night')

    await page.setProps({ mediaId: 11 })
    await flushPromises()

    expect(names()).toEqual(['cat'])
    expect(toasts()).toEqual([])
  })

  it('says why a tag could not be removed, and offers no undo', async () => {
    del.mockRejectedValue(new ApiError(500, 'ServerError', 'The server is down.'))
    await openItem(10)

    await remove('night')

    expect(names()).toContain('night')
    expect(toasts()).toHaveLength(1)
    expect(toasts()[0]).toContain("Couldn't remove the tag")
    expect(toasts()[0]).toContain('The server is down.')
    expect(toasts()[0]).not.toContain('Undo')
  })
})
