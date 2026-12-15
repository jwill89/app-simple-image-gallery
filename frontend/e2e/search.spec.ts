import { expect, test } from './fixtures.ts'

/**
 * A tag picker asks the server as you type, and each answer replaces the one before.
 * The list highlights the first match of every answer, so Enter picks the first match
 * of the latest, not one left over from an earlier answer.
 */
test('Enter picks the first match of the latest answer', async ({ page }) => {
  await page.goto('/')
  const box = page.getByRole('combobox', { name: 'Search tags' })
  const options = page.getByRole('listbox').getByRole('option')

  await box.pressSequentially('k')
  await expect(options.first()).toHaveText('k-on!')

  await box.pressSequentially('i')
  await expect(options.filter({ hasText: 'k-on!' })).toHaveCount(0)
  await expect(options.first()).toHaveText('kitten')

  await box.press('Enter')
  await expect(page.getByRole('button', { name: 'Remove kitten' })).toBeVisible()
})
