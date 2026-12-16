import { axeFindings, expect, test } from './fixtures.ts'

/**
 * The navigation bar is on every page: the places, Blur where the page shows pictures, the
 * theme and the account. The search bar under it, with the tag search and how many items to
 * show, is on the media listings alone, since all it holds acts on the listing.
 */
test('the search bar is on the media listings alone, and Blur where there are pictures', async ({
  page,
}) => {
  const blur = page.getByRole('button', { name: 'Blur' })

  await page.goto('/media/1/40')
  await expect(page.getByRole('search')).toBeVisible()
  await expect(
    page.getByRole('search').getByRole('combobox', { name: 'Search tags' }),
  ).toBeVisible()
  await expect(page.getByRole('combobox', { name: 'How many items to show' })).toBeVisible()
  await expect(blur).toBeVisible()

  await page.goto('/favorites')
  await expect(page.getByRole('heading', { name: 'Favorites', exact: true })).toBeVisible()
  await expect(page.getByRole('search')).toHaveCount(0)
  await expect(blur).toBeVisible()

  await page.goto('/tags')
  await expect(page.getByRole('heading', { name: 'Tags', exact: true })).toBeVisible()
  await expect(page.getByRole('search')).toHaveCount(0)
  await expect(blur).toHaveCount(0)
})

for (const colorScheme of ['light', 'dark'] as const) {
  test.describe(`${colorScheme} scheme`, () => {
    test.use({ colorScheme, viewport: { width: 390, height: 800 } })

    test('on a phone the places open in a panel, which closes once one is chosen', async ({
      page,
    }) => {
      await page.goto('/media/1/40')
      const nav = page.getByRole('navigation', { name: 'main-menu' })
      await expect(nav.getByRole('link', { name: 'Tags' })).toBeHidden()

      const menu = page.getByRole('button', { name: 'Menu' })
      await menu.click()
      const panel = page.getByRole('dialog', { name: 'Menu' })
      await expect(panel.getByRole('link', { name: 'Media' })).toHaveAttribute(
        'aria-current',
        'page',
      )
      expect(await axeFindings(page)).toEqual([])

      await panel.getByRole('link', { name: 'Tags' }).click()
      await expect(page.getByRole('heading', { name: 'Tags', exact: true })).toBeVisible()
      await expect(panel).toBeHidden()
      // The new page has focus, not the Menu button the panel came from.
      await expect(page.getByRole('main')).toBeFocused()
    })
  })
}
