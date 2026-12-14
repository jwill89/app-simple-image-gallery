import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import type { Page } from '@playwright/test'
import { ADMIN, SITE_URL, UPLOADS } from './env.ts'
import { test as base, expect } from './fixtures.ts'

/** A picture to upload, in the form a file chooser and a request take. */
interface Picture {
  name: string
  mimeType: string
  buffer: Buffer
}

interface Pictures {
  /** A small picture under a name of this test's own, its bytes like no other's. */
  make: (name: string) => Picture
  /** Puts a picture in the gallery without the Upload page, and gives its media id. */
  add: (picture: Picture) => Promise<number>
}

interface Account {
  username: string
  password: string
}

/** What a write carries to pass the API's origin checks, as the browser sends it. */
const SAME_ORIGIN = { Origin: SITE_URL, 'Sec-Fetch-Site': 'same-origin' }

/** Signs this browser in, through the sign-in page. */
export async function signIn(page: Page, { username, password }: Account) {
  await page.goto('/login')
  await page.getByLabel('Username').fill(username)
  await page.getByLabel(/^Password/).fill(password)
  // The navbar has a Sign in button too.
  const main = page.getByRole('main')
  await main.getByRole('button', { name: 'Sign in', exact: true }).click()
  await expect(page.getByRole('button', { name: `Signed in as ${username}` })).toBeVisible()
}

/**
 * The fixtures' test, its page signed in as the run's admin. What a test adds goes when
 * the test ends, passed or failed, so a spec that counts the fixture's items, and the
 * same test run again, find the gallery as it was.
 */
export const test = base.extend<{ admin: undefined; pictures: Pictures; member: Account }>({
  admin: [
    async ({ page }, use) => {
      await signIn(page, ADMIN)
      await use(undefined)
    },
    { auto: true },
  ],
  pictures: async ({ page }, use) => {
    const prefix = `e2e-${String(Date.now())}-`
    const tiny = readFileSync(join(UPLOADS, 'tiny.png'))

    await use({
      // Bytes after a PNG's end are no part of its picture, so two of these are different
      // files that look the same: one picture saved twice, to the duplicate scan.
      make: (name) => ({
        name: `${prefix}${name}.png`,
        mimeType: 'image/png',
        buffer: Buffer.concat([tiny, Buffer.from(prefix + name)]),
      }),
      add: async (picture) => {
        const response = await page.request.post('/api/media', {
          headers: SAME_ORIGIN,
          multipart: { 'files[]': picture },
        })
        const { results } = (await response.json()) as { results: { id?: number }[] }
        const id = results[0]?.id
        if (id === undefined) {
          throw new Error(`${picture.name} was not added: ${JSON.stringify(results)}`)
        }
        return id
      },
    })

    const listing = await page.request.get('/api/media?limit=100')
    const { items } = (await listing.json()) as { items: { mediaId: number; fileName: string }[] }
    const added = items.filter((item) => item.fileName.startsWith(prefix))
    if (added.length > 0) {
      const removed = await page.request.post('/api/media/bulk-delete', {
        headers: SAME_ORIGIN,
        data: { mediaIds: added.map((item) => item.mediaId) },
      })
      expect(removed.ok(), 'the pictures this test added are removed').toBe(true)
    }
  },
  /** An ordinary account, signed in nowhere but the request that made it. */
  member: async ({ page, request }, use) => {
    const account = { username: `e2e-member-${String(Date.now())}`, password: ADMIN.password }
    const made = await request.post('/api/auth/register', { headers: SAME_ORIGIN, data: account })
    expect(made.ok(), 'the member’s account is made').toBe(true)
    const { user } = (await made.json()) as { user: { id: number } }

    await use(account)

    const removed = await page.request.delete(`/api/users/${String(user.id)}`, {
      headers: SAME_ORIGIN,
    })
    expect(removed.ok(), 'the member’s account is removed').toBe(true)
  },
})

export { expect }
