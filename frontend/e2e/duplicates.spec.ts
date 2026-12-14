import type { Page } from '@playwright/test'
import { expect, test } from './admin.ts'
import { axeFindings } from './fixtures.ts'

/**
 * The admin's Duplicates page: it passes axe with its report, with an item selected and
 * with the confirmation open, and a pair is settled each way it can be.
 *
 * The page opens on the fixture's report, or on a scan one of these tests ran since. Both
 * pair media #3 with #4, one picture saved twice, so either shows that pair.
 */

/** A link that opens one picture of a pair full size; each picture has two. */
const picture = (page: Page, mediaId: number) =>
  page.getByRole('link', { name: `Open media #${String(mediaId)} full size` })

const select = (page: Page, mediaId: number) =>
  page.getByRole('checkbox', { name: `Select media #${String(mediaId)}`, exact: true }).check()

const reportIsShown = (page: Page) => expect(picture(page, 3).first()).toBeVisible()

for (const colorScheme of ['light', 'dark'] as const) {
  test.describe(`${colorScheme} scheme`, () => {
    test.use({ colorScheme })

    test('/duplicates loads and passes axe, its confirmation too', async ({ page }) => {
      await page.goto('/duplicates')
      await expect(page.getByRole('heading', { name: 'Duplicates', exact: true })).toBeVisible()
      await reportIsShown(page)
      expect(await axeFindings(page)).toEqual([])

      await select(page, 4)
      const deleteSelected = page.getByRole('button', { name: 'Delete Selected (1)' })
      await expect(deleteSelected).toBeVisible()
      expect(await axeFindings(page)).toEqual([])

      await deleteSelected.click()
      const confirmation = page.getByRole('alertdialog', { name: 'Delete 1 media item?' })
      await expect(confirmation).toBeVisible()
      expect(await axeFindings(page)).toEqual([])

      await confirmation.getByRole('button', { name: 'Cancel' }).click()
      await expect(confirmation).toBeHidden()
    })
  })
}

test('a scan finds a copy, and deleting it keeps the original', async ({ page, pictures }) => {
  const original = pictures.make('original')
  const copy = pictures.make('copy')
  const originalId = await pictures.add(original)
  const copyId = await pictures.add(copy)
  await page.goto('/duplicates')
  await reportIsShown(page)
  await expect(picture(page, copyId)).toHaveCount(0)

  await page.getByRole('button', { name: 'Run New Scan' }).click()
  await expect(picture(page, originalId).first()).toBeVisible()
  await select(page, copyId)
  await page.getByRole('button', { name: 'Delete Selected (1)' }).click()
  const confirmation = page.getByRole('alertdialog', { name: 'Delete 1 media item?' })
  await confirmation.getByRole('button', { name: 'Delete' }).click()

  // The old report goes, then the new one comes, without the pair.
  await expect(picture(page, copyId)).toHaveCount(0)
  await reportIsShown(page)
  await expect(picture(page, originalId)).toHaveCount(0)

  await page.getByRole('link', { name: 'Media', exact: true }).click()
  const card = (name: string) =>
    page.getByRole('link', { name: `Image: ${name.replace('.png', '')}` })
  await expect(card(original.name)).toBeVisible()
  await expect(card(copy.name)).toHaveCount(0)
})

test('a pair marked as not a duplicate stays off the report', async ({ page, pictures }) => {
  const first = await pictures.add(pictures.make('first'))
  const second = await pictures.add(pictures.make('second'))
  await page.goto('/duplicates')
  await reportIsShown(page)

  await page.getByRole('button', { name: 'Run New Scan' }).click()
  await page
    .getByRole('button', {
      name: `Not a Duplicate: media #${String(first)} and #${String(second)}`,
    })
    .click()
  await expect(picture(page, first)).toHaveCount(0)

  await page.reload()
  await reportIsShown(page)
  await expect(picture(page, first)).toHaveCount(0)
  await expect(picture(page, second)).toHaveCount(0)
})
