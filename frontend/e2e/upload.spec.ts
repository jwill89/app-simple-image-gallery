import { createHash } from 'node:crypto'
import { join } from 'node:path'
import type { FileChooser, Page } from '@playwright/test'
import { expect, test } from './admin.ts'
import { UPLOADS } from './env.ts'
import { axeFindings } from './fixtures.ts'

/**
 * The admin's Upload page: it passes axe empty, with a file chosen and with a file
 * refused, and a picture sent from it joins the gallery.
 */

/** Chooses a file as a person does, through the picker the drop zone opens. */
async function choose(page: Page, file: Parameters<FileChooser['setFiles']>[0]) {
  const picker = page.waitForEvent('filechooser')
  await page.getByRole('button', { name: /\bdrop\b/i }).click()
  await (await picker).setFiles(file)
}

const send = (page: Page) => page.getByRole('button', { name: /^Upload 1\b/ }).click()

for (const colorScheme of ['light', 'dark'] as const) {
  test.describe(`${colorScheme} scheme`, () => {
    test.use({ colorScheme })

    test('/upload loads and passes axe, with a file chosen and refused too', async ({ page }) => {
      await page.goto('/upload')
      await expect(page.getByRole('heading', { name: 'Upload', exact: true })).toBeVisible()
      expect(await axeFindings(page)).toEqual([])

      // Text under a picture's name, which the server refuses, so nothing is added.
      await choose(page, join(UPLOADS, 'not-an-image.png'))
      await expect(page.getByText('not-an-image.png').first()).toBeVisible()
      expect(await axeFindings(page)).toEqual([])

      await send(page)
      await expect(page.getByText('File content is not a valid image or video.')).toBeVisible()
      await expect(page.getByText('1 failed.', { exact: true })).toBeVisible()
      expect(await axeFindings(page)).toEqual([])
    })
  })
}

test('an uploaded picture joins the gallery', async ({ page, pictures }) => {
  const picture = pictures.make('portrait')
  await page.goto('/upload')

  await choose(page, picture)
  await expect(page.getByText(picture.name).first()).toBeVisible()
  await send(page)
  await expect(page.getByText('1 uploaded.', { exact: true })).toBeVisible()

  await page.getByRole('link', { name: 'Media', exact: true }).click()
  await page.getByRole('link', { name: `Image: ${picture.name.replace('.png', '')}` }).click()

  // Its page gives the file's MD5, so what the gallery holds is what was sent.
  await expect(page.getByRole('heading', { name: /^Media #\d+$/ })).toBeVisible()
  const md5 = createHash('md5').update(picture.buffer).digest('hex')
  await expect(page.getByText(md5, { exact: true })).toBeVisible()
})
