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

/**
 * With nothing typed, Enter sends the search. An empty box offers no tags, since the
 * list would highlight the first of them ("!" on the live site) and Enter would pick it.
 */
test('Enter in an empty box sends the search', async ({ page }) => {
  await page.goto('/')
  const box = page.getByRole('combobox', { name: 'Search tags' })
  const options = page.getByRole('listbox').getByRole('option')

  await box.pressSequentially('kitten')
  await expect(options.first()).toHaveText('kitten')
  await box.press('Enter')
  await expect(page.getByRole('button', { name: 'Remove kitten' })).toBeVisible()

  // Typed and taken back, the box is empty again; its answer, if it asked, comes within this.
  await box.pressSequentially('k')
  await box.press('Backspace')
  await page.waitForTimeout(800)
  await box.press('Enter')

  await expect(page).toHaveURL(/\/with-tags\/kitten$/)
  await expect(page.getByRole('button', { name: /^Remove / })).toHaveCount(1)
})

/**
 * "untagged", the media with no tags, is a search term of its own: offered first to what
 * starts it, and standing alone, since no item can carry a tag and have none.
 */
test('untagged is a search term that stands alone', async ({ page }) => {
  await page.goto('/media/1/40/with-tags/kitten')
  const box = page.getByRole('combobox', { name: 'Search tags' })
  const options = page.getByRole('listbox').getByRole('option')
  await expect(page.getByRole('button', { name: 'Remove kitten' })).toBeVisible()

  await box.pressSequentially('unt')
  await expect(options.first()).toHaveText(/^untagged/)
  await box.press('Enter')
  await expect(page.getByRole('button', { name: 'Remove untagged' })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Remove kitten' })).toHaveCount(0)

  await box.press('Enter')
  await expect(page).toHaveURL(/\/with-tags\/untagged$/)
  await expect(page.getByRole('heading', { name: 'Untagged', exact: true })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Remove untagged' })).toBeVisible()
})

/**
 * Search and Clear all are joined to the box's end as one control, on a phone too, where the
 * chips take several rows and Clear all shows its cross alone.
 */
for (const width of [390, 1280]) {
  test(`Clear all is joined to Search and empties the search, ${String(width)} px wide`, async ({
    page,
  }) => {
    await page.setViewportSize({ width, height: 800 })
    await page.goto('/media/1/40')
    const search = page.getByRole('search')
    const submit = search.getByRole('button', { name: 'Search', exact: true })
    const clear = search.getByRole('button', { name: 'Clear all' })
    await expect(submit).toBeDisabled()
    await expect(clear).toHaveCount(0)

    await page.goto('/media/1/40/with-tags/kitten,k-on!')
    await expect(search.getByRole('button', { name: /^Remove / })).toHaveCount(2)
    const [left, right] = [await submit.boundingBox(), await clear.boundingBox()]
    if (!left || !right) {
      throw new Error('Search or Clear all is not on screen')
    }
    // They share an edge, one border wide, and stand as tall as each other.
    expect(Math.abs(left.x + left.width - right.x)).toBeLessThanOrEqual(1)
    expect(right.y).toBeCloseTo(left.y, 0)
    expect(right.height).toBeCloseTo(left.height, 0)

    await clear.click()
    await expect(page).toHaveURL(/\/media\/1\/40$/)
    await expect(search.getByRole('button', { name: /^Remove / })).toHaveCount(0)
    await expect(clear).toHaveCount(0)
  })
}
