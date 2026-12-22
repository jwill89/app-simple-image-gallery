// The page-side code below runs in the browser, against its DOM.
/// <reference lib="dom" />
import { test as base, expect, type Page } from '@playwright/test'
import { WCAG_22_AA, axeViolations } from '@jwill89/test-a11y'
import { watchSecurity } from '../../shared/test/e2e/security.js'
import { SITE_URL, THUMBNAIL } from './env.ts'

/**
 * What axe finds wrong with the page as it stands, held to WCAG 2.2 AA and axe's AAA
 * rules (enhanced contrast among them). It waits first for the transitions under way to
 * finish, or axe would measure a color halfway between two the page uses. A spinner never
 * finishes, so it isn't waited for.
 */
export async function axeFindings(page: Page): Promise<string[]> {
  await page.evaluate(() =>
    Promise.allSettled(
      document
        .getAnimations()
        .filter((animation) => animation.effect?.getComputedTiming().endTime !== Infinity)
        .map((animation) => animation.finished),
    ),
  )
  return axeViolations(page, { tags: [...WCAG_22_AA, 'wcag2aaa'] })
}

/** What the browser reports when the gallery's Content-Security-Policy refuses something. */
interface Policy {
  /** Each refusal so far on the gallery's own pages, as "directive blocked-address". */
  violations: string[]
}

/**
 * Playwright's test, with every media file a page loads answered here by one of the
 * fixture's thumbnails: the cards and the lightbox render, and the server is left with
 * the pages, the build's files and the API. Each test fails on an uncaught error in the
 * page, or on anything the Content-Security-Policy refuses. Every answer from the site is
 * held to the shared security check too: its headers, what it names of the server, and
 * its cookies.
 */
export const test = base.extend<{
  mediaFiles: undefined
  policy: Policy
  pageErrors: undefined
  security: undefined
}>({
  mediaFiles: [
    async ({ page }, use) => {
      await page.route(/\/media\/(full|thumbs)\//, (route) =>
        route.fulfill({ path: THUMBNAIL, contentType: 'image/webp' }),
      )
      await use(undefined)
    },
    { auto: true },
  ],
  policy: [
    async ({ page }, use) => {
      const violations: string[] = []
      // Every frame reports, Turnstile's included, whose own policy is Cloudflare's.
      const origin = new URL(SITE_URL).origin
      await page.exposeFunction(
        'reportPolicyViolation',
        (documentUri: string, violation: string) => {
          if (new URL(documentUri).origin === origin) {
            violations.push(violation)
          }
        },
      )
      await page.addInitScript(() => {
        document.addEventListener('securitypolicyviolation', (event) => {
          const exposed = window as unknown as {
            reportPolicyViolation: (documentUri: string, violation: string) => void
          }
          exposed.reportPolicyViolation(
            event.documentURI,
            `${event.effectiveDirective} ${event.blockedURI}`,
          )
        })
      })
      await use({ violations })
      expect(violations, 'refused by the Content-Security-Policy').toEqual([])
    },
    { auto: true },
  ],
  pageErrors: [
    async ({ page }, use) => {
      const errors: string[] = []
      page.on('pageerror', (error) => errors.push(error.message))
      await use(undefined)
      expect(errors, 'uncaught in the page').toEqual([])
    },
    { auto: true },
  ],
  security: [
    async ({ page, baseURL }, use) => {
      const watch = watchSecurity(page, { origin: baseURL })
      await use(undefined)
      expect(await watch.problems()).toEqual([])
    },
    { auto: true },
  ],
})

export { expect }
