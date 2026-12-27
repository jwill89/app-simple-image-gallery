import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { effectScope } from 'vue'
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { KitTermSearch } from '@jwill89/shared-components-vue'
import { createPinia, setActivePinia, type Pinia } from 'pinia'
import type * as UseApiModule from '../composables/useApi'
import TagSearchInput from '../components/TagSearchInput.vue'
import { useTagSearch } from '../composables/useTagSearch'

// The navbar's tag search against a fake server whose every search turns up a
// tag not seen before, as a real one may.

const { get } = vi.hoisted(() => ({ get: vi.fn() }))

vi.mock('../composables/useApi', async (importOriginal) => {
  const actual = await importOriginal<typeof UseApiModule>()
  return {
    ...actual,
    useApi: () => ({
      get,
      post: vi.fn(),
      put: vi.fn(),
      patch: vi.fn(),
      del: vi.fn(),
      upload: vi.fn(),
    }),
  }
})

const searches = () =>
  get.mock.calls.filter(([url]) => String(url).startsWith('/tags?search=')).length

let pinia: Pinia

beforeEach(() => {
  // jsdom draws nothing, so it has no scrollIntoView for the list's highlighted option.
  Element.prototype.scrollIntoView = vi.fn()
  pinia = createPinia()
  setActivePinia(pinia)
  vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
  let found = 0
  get.mockReset()
  get.mockImplementation((url: string) => {
    if (url.startsWith('/tags?names=')) {
      return Promise.resolve([{ tagId: 1, tagName: 'alpha', categoryId: 1 }])
    }
    if (url.startsWith('/tags?search=unt')) {
      return Promise.resolve([
        { tagId: 7, tagName: 'Untagged', categoryId: 1 },
        { tagId: 8, tagName: 'untidy', categoryId: 1 },
      ])
    }
    if (url.startsWith('/tags?search=')) {
      found++
      return Promise.resolve([
        { tagId: 1, tagName: 'alpha', categoryId: 1 },
        { tagId: 100 + found, tagName: `new ${found}`, categoryId: 1 },
      ])
    }
    return Promise.resolve(undefined)
  })
})

afterEach(() => {
  vi.useRealTimers()
})

const settle = async () => {
  for (let i = 0; i < 10; i++) {
    await vi.advanceTimersByTimeAsync(200)
    await flushPromises()
  }
}

describe('TagSearchInput', () => {
  it('shows the tags named in the search, and searches once a name is typed, not on and on', async () => {
    const wrapper = mount(TagSearchInput, {
      props: { modelValue: ['alpha'] },
      global: { plugins: [pinia] },
    })

    await settle()
    expect(wrapper.text()).toContain('alpha')
    expect(searches()).toBe(0)

    // An empty box offers nothing, so it doesn't ask.
    await wrapper.get('input').trigger('focusin')
    await settle()
    expect(searches()).toBe(0)

    await wrapper.get('input').setValue('ne')
    await settle()
    expect(searches()).toBe(1)
  })

  it('names a left-out tag without its "-", and turns it round on a right-click', async () => {
    const wrapper = mount(TagSearchInput, {
      props: { modelValue: ['-alpha'] },
      global: { plugins: [pinia] },
    })
    await settle()

    expect(wrapper.find('button[aria-label="Remove alpha"]').exists()).toBe(true)
    await wrapper.get('[title^="Excluding alpha"]').trigger('contextmenu')
    expect(wrapper.emitted('update:modelValue')).toEqual([[['alpha']]])
  })

  it('offers Clear all once a tag is chosen, and says so when it is pressed', async () => {
    const wrapper = mount(TagSearchInput, {
      props: { modelValue: [] },
      global: { plugins: [pinia] },
    })
    expect(wrapper.find('button[aria-label="Clear all"]').exists()).toBe(false)

    await wrapper.setProps({ modelValue: ['alpha'] })
    await wrapper.get('button[aria-label="Clear all"]').trigger('click')
    expect(wrapper.emitted('reset')).toHaveLength(1)
  })

  /** The values the box offers for what is typed. */
  const offered = async (wrapper: VueWrapper, typed: string) => {
    await wrapper.get('input').setValue(typed)
    await settle()
    // The kit's box is generic, so its props are read whole and named here.
    const { options } = wrapper.findComponent(KitTermSearch).props() as {
      options: { value: string }[]
    }
    return options.map((option) => option.value)
  }

  it('offers untagged first to what starts it, and never a tag of that name', async () => {
    const wrapper = mount(TagSearchInput, {
      props: { modelValue: [] },
      global: { plugins: [pinia] },
    })

    expect(await offered(wrapper, 'unt')).toEqual(['untagged', 'untidy'])
    expect(await offered(wrapper, '-unt')).toEqual(['-untidy'])
    expect(await offered(wrapper, 'alp')).not.toContain('untagged')
  })

  it('keeps untagged alone: picking it takes the tags away, and a tag picked after it takes it away', async () => {
    const wrapper = mount(TagSearchInput, {
      props: { modelValue: ['alpha', '-beta'] },
      global: { plugins: [pinia] },
    })
    const box = wrapper.findComponent(KitTermSearch)

    box.vm.$emit('update:modelValue', ['alpha', '-beta', 'untagged'])
    await wrapper.setProps({ modelValue: ['untagged'] })
    box.vm.$emit('update:modelValue', ['untagged', 'alpha'])
    expect(wrapper.emitted('update:modelValue')).toEqual([[['untagged']], [['alpha']]])

    // Its chip says what it is, and a right-click doesn't turn it round.
    await wrapper.get('[title="The media with no tags"]').trigger('contextmenu')
    expect(wrapper.emitted('update:modelValue')).toHaveLength(2)
  })
})

describe('useTagSearch', () => {
  it('is searching from the keystroke, so the list never says nothing matches before it asks', async () => {
    const scope = effectScope()
    const tags = scope.run(() => useTagSearch(() => []))
    if (!tags) {
      throw new Error('no scope')
    }

    tags.search('ne')
    expect(tags.waiting.value).toBe(true)
    expect(searches()).toBe(0)

    await settle()
    expect(searches()).toBe(1)
    expect(tags.waiting.value).toBe(false)
    scope.stop()
  })
})
