import type { Page } from '@playwright/test'
import { expect, signIn, test } from './admin.ts'
import { ADMIN } from './env.ts'
import { axeFindings } from './fixtures.ts'

/**
 * The admin's Users page: it passes axe with its accounts listed and with each dialog
 * open, and a role changed on it is the role that account has from then on.
 */

const row = (page: Page, username: string) =>
  page.getByRole('row').filter({ has: page.getByText(username) })

const role = (page: Page, username: string, name: 'Admin' | 'Member') =>
  row(page, username).getByRole('cell', { name, exact: true })

for (const colorScheme of ['light', 'dark'] as const) {
  test.describe(`${colorScheme} scheme`, () => {
    test.use({ colorScheme })

    test('/users loads and passes axe, its dialogs too', async ({ page, member }) => {
      await page.goto('/users')
      await expect(page.getByRole('heading', { name: 'Users', exact: true })).toBeVisible()
      await expect(role(page, ADMIN.username, 'Admin')).toBeVisible()
      await expect(role(page, member.username, 'Member')).toBeVisible()
      expect(await axeFindings(page)).toEqual([])

      await row(page, member.username).getByRole('button', { name: 'Set password' }).click()
      const password = page.getByRole('dialog', { name: `New password for ${member.username}` })
      await expect(password.getByLabel(/^New password/)).toBeVisible()
      expect(await axeFindings(page)).toEqual([])
      await password.getByRole('button', { name: 'Cancel' }).click()
      await expect(password).toBeHidden()

      await row(page, member.username).getByRole('button', { name: 'Delete' }).click()
      const confirmation = page.getByRole('alertdialog', {
        name: `Delete ${member.username}'s account?`,
      })
      await expect(confirmation).toBeVisible()
      expect(await axeFindings(page)).toEqual([])
      await confirmation.getByRole('button', { name: 'Cancel' }).click()
      await expect(confirmation).toBeHidden()
    })
  })
}

test('a member made an admin has the admin pages, until the role is taken back', async ({
  page,
  browser,
  member,
}) => {
  const theirs = await browser.newPage()
  await signIn(theirs, member)
  await theirs.goto('/users')
  await expect(theirs.getByText('This page is for admins.')).toBeVisible()
  await page.goto('/users')
  await expect(role(page, member.username, 'Member')).toBeVisible()

  await row(page, member.username).getByRole('button', { name: 'Make admin' }).click()
  await expect(role(page, member.username, 'Admin')).toBeVisible()
  await theirs.reload()
  await expect(role(theirs, ADMIN.username, 'Admin')).toBeVisible()

  await row(page, member.username).getByRole('button', { name: 'Remove admin' }).click()
  await expect(role(page, member.username, 'Member')).toBeVisible()
  await theirs.reload()
  await expect(theirs.getByText('This page is for admins.')).toBeVisible()
  await theirs.close()
})
