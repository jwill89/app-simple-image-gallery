import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import type * as KitModule from '@jwill89/shared-components-vue'
import type { KitPasskeyAdd, KitPasskeySignIn } from '@jwill89/shared-components-vue'
import type * as UseApiModule from '../composables/useApi'
import { ApiError } from '../composables/useApi'
import { useAuthStore } from '../stores/auth'
import AccountPasskeys from '../components/AccountPasskeys.vue'
import LoginView from '../views/LoginView.vue'

// Passkeys on the sign-in and Account pages: what each sends the server before and after the
// browser's own prompt, and what it says when one fails. The kit asks the browser, and the
// fake `signIn` and `add` here stand in for it.

const { get, post, signIn, add, replace } = vi.hoisted(() => ({
  get: vi.fn(),
  post: vi.fn(),
  signIn: vi.fn(),
  add: vi.fn(),
  replace: vi.fn(),
}))

vi.mock('../composables/useApi', async (importOriginal) => {
  const actual = await importOriginal<typeof UseApiModule>()
  return {
    ...actual,
    useApi: () => ({ get, post, put: vi.fn(), patch: vi.fn(), del: vi.fn(), upload: vi.fn() }),
  }
})

vi.mock('@jwill89/shared-components-vue', async (importOriginal) => ({
  ...(await importOriginal<typeof KitModule>()),
  usePasskeys: () => ({
    supported: true,
    autofillSupported: () => Promise.resolve(true),
    signIn,
    add,
    cancel: vi.fn(),
  }),
}))

vi.mock('vue-router', () => ({
  useRouter: () => ({ push: vi.fn(), replace }),
  useRoute: () => ({ fullPath: '/login', query: {} }),
}))

const OPTIONS = { challenge: 'abc', rpId: 'gallery.test', userVerification: 'required' }
const ANSWER = { id: 'cred', rawId: 'cred', type: 'public-key', response: {} }

type SignIn = KitPasskeySignIn<unknown>
type Add = KitPasskeyAdd<unknown>

/** A request nobody answers, as the autofill offer is until a passkey is picked. */
const waiting = () => new Promise<undefined>(() => undefined)

const stubs = {
  RouterLink: { template: '<a><slot /></a>' },
  FontAwesomeIcon: true,
  KitDialog: {
    emits: ['submit'],
    template: '<form @submit.prevent="$emit(\'submit\')"><slot /></form>',
  },
  KitPasskeyList: {
    emits: ['add'],
    template: '<button type="button" @click="$emit(\'add\')">Add a passkey</button>',
  },
}

beforeEach(() => {
  setActivePinia(createPinia())
  for (const mock of [get, post, signIn, add, replace]) {
    mock.mockReset()
  }
  get.mockResolvedValue(undefined)
})

describe('signing in with a passkey', () => {
  async function loginPage() {
    const wrapper = mount(LoginView, { global: { stubs } })
    await flushPromises()
    return wrapper
  }

  const alerts = (wrapper: Awaited<ReturnType<typeof loginPage>>) =>
    wrapper.findAll('.kit-alert').map((alert) => alert.text())

  it('answers the challenge, with "keep me signed in" as it is when the answer comes', async () => {
    post.mockResolvedValueOnce(OPTIONS).mockResolvedValueOnce({ user: { username: 'reader' } })
    let answer: () => void = () => undefined
    signIn.mockImplementationOnce(async ({ options, verify, autofill }: SignIn) => {
      expect(autofill).toBe(true)
      expect(await options()).toEqual(OPTIONS)
      await new Promise<void>((resolve) => {
        answer = resolve
      })
      return verify(ANSWER as never)
    })
    const wrapper = await loginPage()

    await wrapper.get('[role="checkbox"]').trigger('click')
    answer()
    await flushPromises()

    expect(post).toHaveBeenNthCalledWith(1, '/auth/passkey/options', {})
    expect(post).toHaveBeenNthCalledWith(2, '/auth/passkey', { credential: ANSWER, remember: true })
    expect(useAuthStore().user?.username).toBe('reader')
    expect(replace).toHaveBeenCalledWith('/')
  })

  it('reports a passkey the server turned down, and offers them again', async () => {
    signIn
      .mockRejectedValueOnce(new ApiError(401, 'PasskeyNotAccepted', 'That one was removed.'))
      .mockImplementation(waiting)

    const wrapper = await loginPage()

    expect(alerts(wrapper)).toEqual(['That one was removed.'])
    expect(signIn).toHaveBeenCalledTimes(2)
  })

  it('ends the offer at any other failure', async () => {
    signIn.mockRejectedValue(new ApiError(500, 'ServerError', 'The server is down.'))

    const wrapper = await loginPage()

    expect(alerts(wrapper)).toEqual(['The server is down.'])
    expect(signIn).toHaveBeenCalledTimes(1)
  })

  it('says nothing of a prompt that was closed, and goes back to offering them', async () => {
    signIn.mockImplementation(waiting)
    const wrapper = await loginPage()

    // The button's request takes the place of the offer, and its prompt is closed.
    signIn.mockResolvedValueOnce(undefined)
    const button = wrapper.findAll('button').find((b) => b.text() === 'Sign in with a passkey')
    await button!.trigger('click')
    await flushPromises()

    expect(alerts(wrapper)).toEqual([])
    expect(signIn.mock.calls.map(([calls]) => (calls as SignIn).autofill)).toEqual([
      true,
      false,
      true,
    ])
    expect(replace).not.toHaveBeenCalled()
  })
})

describe('adding a passkey', () => {
  async function addPasskey(password: string, name: string) {
    const wrapper = mount(AccountPasskeys, { global: { stubs } })
    await flushPromises()
    await wrapper.get('button').trigger('click')
    await wrapper.get('input[type="password"]').setValue(password)
    await wrapper.get('input[maxlength="64"]').setValue(name)
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    return wrapper
  }

  beforeEach(() => {
    add.mockImplementation(async ({ options, verify }: Add) => {
      await options()
      return verify(ANSWER as never)
    })
  })

  it('sends the password first, then the answer with its name', async () => {
    post.mockResolvedValueOnce(OPTIONS).mockResolvedValueOnce({ id: 1, name: 'Laptop' })

    await addPasskey('long-enough', ' Laptop ')

    expect(post).toHaveBeenNthCalledWith(1, '/account/passkeys/options', {
      password: 'long-enough',
    })
    expect(post).toHaveBeenNthCalledWith(2, '/account/passkeys', {
      credential: ANSWER,
      name: 'Laptop',
    })
  })

  it('leaves the name to the server when none is given', async () => {
    post.mockResolvedValueOnce(OPTIONS).mockResolvedValueOnce({ id: 1, name: 'Windows Hello' })

    await addPasskey('long-enough', '')

    expect(post).toHaveBeenLastCalledWith('/account/passkeys', { credential: ANSWER })
  })

  it('asks for the password before anything is sent', async () => {
    const wrapper = await addPasskey('', '')

    expect(wrapper.text()).toContain('Enter your password.')
    expect(post).not.toHaveBeenCalled()
  })

  it("says a wrong password in the server's words", async () => {
    post.mockRejectedValue(
      new ApiError(403, 'IncorrectPassword', "That isn't your current password."),
    )

    const wrapper = await addPasskey('wrong', '')

    expect(wrapper.text()).toContain("That isn't your current password.")
    expect(wrapper.find('.kit-alert').exists()).toBe(false)
  })
})
