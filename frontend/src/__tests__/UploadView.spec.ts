import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia, type Pinia } from 'pinia'
import { dismissAllToasts, onToast } from '@jwill89/shared-components-vue'
import type * as UseApiModule from '../composables/useApi'
import { ApiError } from '../composables/useApi'
import { useAuthStore } from '../stores/auth'
import type { TagImportStatus } from '../types'
import UploadView from '../views/UploadView.vue'

// The upload page against a fake server, which answers each request for the
// files it carries, or for only the first few, as PHP does past its limits.

const { upload, get } = vi.hoisted(() => ({ upload: vi.fn(), get: vi.fn() }))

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
      upload,
    }),
  }
})

const MB = 1024 * 1024

function images(count: number): File[] {
  return Array.from(
    { length: count },
    (_, i) => new File(['x'], `f${i}.jpg`, { type: 'image/jpeg' }),
  )
}

/** The server's answer for a request, covering only its first `received` files. */
function answer(form: FormData, received = Infinity) {
  const files = form.getAll('files[]') as File[]
  const results = files
    .slice(0, received)
    .map((file, i) => ({ fileName: file.name, status: 'success', id: 1000 + i }))
  return { results, totalUploaded: results.length, totalDuplicates: 0, totalFailed: 0 }
}

/** The answer with each file's Danbooru lookup queued, as when fetchTags is sent. */
function queuedAnswer(form: FormData) {
  const response = answer(form)
  return {
    ...response,
    results: response.results.map((r) => ({ ...r, tagsStatus: 'queued' })),
  }
}

/** GET /media/tag-imports answers with `statusFor` each item asked about. */
function importsAnswer(statusFor: (id: number, poll: number) => Partial<TagImportStatus>) {
  let poll = 0
  get.mockImplementation((url: string) => {
    if (!url.startsWith('/media/tag-imports')) {
      return Promise.resolve(undefined)
    }
    poll++
    const ids = (new URLSearchParams(url.split('?')[1]).get('ids') ?? '').split(',').map(Number)
    return Promise.resolve(
      ids.map((id) => ({
        mediaId: id,
        status: 'queued',
        tagsApplied: 0,
        error: null,
        ...statusFor(id, poll),
      })),
    )
  })
}

const importPolls = () =>
  get.mock.calls.filter(([url]) => String(url).startsWith('/media/tag-imports')).length

/** What the page's toasts have said so far, title and detail together. */
let said: string[] = []

const sent = (call: number) => (upload.mock.calls[call]![1] as FormData).getAll('files[]').length

let pinia: Pinia
let stopListening: () => void

async function uploadThrough(files: File[], { fetchTags = false } = {}) {
  const wrapper = mount(UploadView, {
    global: { plugins: [pinia], stubs: { KitPageHeader: true } },
  })
  if (fetchTags) {
    await wrapper.get('[role="checkbox"]').trigger('click')
  }
  const input = wrapper.get('input[type="file"]')
  Object.defineProperty(input.element, 'files', { value: files, configurable: true })
  await input.trigger('change')
  await wrapper
    .findAll('button')
    .find((button) => button.text().startsWith('Upload '))!
    .trigger('click')
  await flushPromises()
  return wrapper
}

beforeEach(() => {
  said = []
  stopListening = onToast(({ title, detail }) => {
    said.push(detail === undefined ? title : `${title}. ${detail}`)
  })
  pinia = createPinia()
  setActivePinia(pinia)
  // The page is an admin's.
  useAuthStore().user = { id: 1, username: 'admin', isAdmin: true, createdAt: '' }
  upload.mockReset()
  get.mockReset()
  get.mockResolvedValue(undefined)
  // Only the clock the polling waits on: flushPromises still needs setImmediate.
  vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'Date'] })
})

afterEach(() => {
  stopListening()
  dismissAllToasts()
  vi.useRealTimers()
})

/** Let the tag-import poll come round `times` times. */
async function poll(times = 1) {
  for (let i = 0; i < times; i++) {
    await vi.advanceTimersByTimeAsync(2000)
    await flushPromises()
  }
}

describe('UploadView', () => {
  it('sends 28 files in two requests and reports all 28', async () => {
    upload.mockImplementation((_url: string, form: FormData) => Promise.resolve(answer(form)))

    const wrapper = await uploadThrough(images(28))

    expect(upload).toHaveBeenCalledTimes(2)
    expect([sent(0), sent(1)]).toEqual([20, 8])
    expect(wrapper.text()).toContain('28 uploaded.')
    expect(wrapper.findAll('.queue-file')).toHaveLength(0)
    expect(said).toEqual(['Uploaded 28 files'])
  })

  it('fails a file the server did not answer for, and keeps it selected', async () => {
    upload
      .mockImplementationOnce((_url: string, form: FormData) => Promise.resolve(answer(form, 18)))
      .mockImplementation((_url: string, form: FormData) => Promise.resolve(answer(form)))

    const wrapper = await uploadThrough(images(28))

    expect(wrapper.text()).toContain('26 uploaded, 2 failed.')
    const left = wrapper.findAll('.queue-file')
    expect(left.map((row) => row.get('.queue-name').text())).toEqual(['f18.jpg', 'f19.jpg'])
    expect(left[0]!.text()).toContain('The server did not receive this file')
    expect(said).toContain("Couldn't upload 2 files. The list says why for each.")
  })

  it("fails a failed request's files with its message, and sends the rest", async () => {
    upload
      .mockImplementationOnce((_url: string, form: FormData) => Promise.resolve(answer(form)))
      .mockRejectedValueOnce(new ApiError(503, 'ServerBusy', 'The server is busy.'))

    const wrapper = await uploadThrough(images(28))

    expect(wrapper.text()).toContain('20 uploaded, 8 failed.')
    expect(wrapper.findAll('.queue-file')).toHaveLength(8)
    expect(wrapper.get('.queue-file').text()).toContain('The server is busy.')
    expect(said).toContain("Couldn't upload 8 files. The server is busy.")
  })

  it('reports the tags applied, and the files with no post, once the lookups have run', async () => {
    upload.mockImplementation((_url: string, form: FormData) => Promise.resolve(queuedAnswer(form)))
    importsAnswer((id) =>
      id === 1000 ? { status: 'applied', tagsApplied: 12 } : { status: 'not_found' },
    )

    const wrapper = await uploadThrough(images(3), { fetchTags: true })

    expect(said).toEqual(['Uploaded 3 files. Fetching Danbooru tags…'])
    expect(wrapper.text()).toContain('3 uploaded. Fetching Danbooru tags for 3 of them…')

    await poll()

    expect(said).toEqual([
      'Uploaded 3 files. Fetching Danbooru tags…',
      'Applied 12 Danbooru tags. To 1 file.',
      'No Danbooru post for 2 files. Uploaded without tags.',
    ])
    expect(wrapper.text()).toContain('3 uploaded. 2 have no post on Danbooru.')
    expect(wrapper.text()).not.toContain('Fetching Danbooru tags')
  })

  it("warns of a failed Danbooru lookup, and keeps the server's reason on the page", async () => {
    const blocked = "Danbooru's firewall (Cloudflare) blocked this server's request."
    upload.mockImplementation((_url: string, form: FormData) => Promise.resolve(queuedAnswer(form)))
    importsAnswer(() => ({ status: 'failed', error: blocked }))

    const wrapper = await uploadThrough(images(3), { fetchTags: true })
    await poll()

    expect(said).toContain(`Couldn't fetch tags for 3 files. ${blocked}`)
    expect(wrapper.text()).toContain(
      `3 uploaded. Danbooru tags could not be fetched for 3 of them. ${blocked}`,
    )
  })

  it('keeps asking while lookups are still queued, and only about those', async () => {
    upload.mockImplementation((_url: string, form: FormData) => Promise.resolve(queuedAnswer(form)))
    importsAnswer((id, n) =>
      id === 1000 || n > 1 ? { status: 'applied', tagsApplied: 2 } : { status: 'queued' },
    )

    await uploadThrough(images(2), { fetchTags: true })
    await poll(3)

    expect(importPolls()).toBe(2)
    expect(get).toHaveBeenLastCalledWith('/media/tag-imports?ids=1001')
    expect(said).toContain('Applied 4 Danbooru tags. To 2 files.')
  })

  it('stops asking after five minutes, and says the lookups are still running', async () => {
    upload.mockImplementation((_url: string, form: FormData) => Promise.resolve(queuedAnswer(form)))
    importsAnswer(() => ({ status: 'queued' }))

    await uploadThrough(images(2), { fetchTags: true })
    await poll(151)

    expect(importPolls()).toBe(150)
    expect(said).toContain(
      "Still fetching tags for 2 files. They will show on each file's page once done.",
    )
  })

  it('warns when the server could not queue the lookups because Danbooru is not set up there', async () => {
    const notSetUp = 'Danbooru is not set up on the server (DANBOORU_LOGIN and DANBOORU_API_KEY).'
    upload.mockImplementation((_url: string, form: FormData) => {
      const response = answer(form)
      return Promise.resolve({
        ...response,
        results: response.results.map((r) => ({ ...r, tagsError: notSetUp })),
      })
    })

    const wrapper = await uploadThrough(images(2), { fetchTags: true })
    await poll()

    expect(said).toContain(`Couldn't fetch tags for 2 files. ${notSetUp}`)
    expect(wrapper.text()).toContain(
      `Danbooru tags could not be fetched for 2 of them. ${notSetUp}`,
    )
    expect(importPolls()).toBe(0)
  })

  it('says nothing about tags when none were asked for', async () => {
    upload.mockImplementation((_url: string, form: FormData) => Promise.resolve(answer(form)))

    await uploadThrough(images(2))

    expect(said).toEqual(['Uploaded 2 files'])
  })

  it('turns down a file over the size limit as it is chosen', async () => {
    upload.mockImplementation((_url: string, form: FormData) => Promise.resolve(answer(form)))
    const files = images(3)
    Object.defineProperty(files[1], 'size', { value: 101 * MB })

    const wrapper = await uploadThrough(files)

    expect(upload).toHaveBeenCalledTimes(1)
    expect(sent(0)).toBe(2)
    expect(wrapper.get('[role="alert"]').text()).toContain('the most a file can be is 100 MB')
    expect(wrapper.text()).toContain('2 uploaded.')
  })
})
