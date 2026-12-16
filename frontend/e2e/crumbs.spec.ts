import { expect, test } from './fixtures.ts'

/**
 * The media page's breadcrumbs lead back to where the item was opened from: a search under
 * Media, Favorites, or Media itself. From Random or a shared link, they lead to Media.
 */
test('the media page leads back to the search it was opened from', async ({ page }) => {
  await page.goto('/media/1/40/with-tags/animal')
  await page
    .getByRole('link', { name: /^Image: / })
    .first()
    .click()

  const trail = page.getByRole('navigation', { name: 'Breadcrumb' })
  await expect(trail.getByRole('link')).toHaveText(['Media', 'animal'])
  await trail.getByRole('link', { name: 'animal' }).click()
  await expect(page).toHaveURL(/\/media\/1\/40\/with-tags\/animal$/)
})

test('from Favorites it leads back to Favorites, and from a link to Media', async ({ page }) => {
  await page.goto('/media/1/40')
  await page.getByRole('button', { name: 'Add to favorites' }).first().click()
  await page.goto('/favorites')
  await page
    .getByRole('link', { name: /^Image: / })
    .first()
    .click()

  const trail = page.getByRole('navigation', { name: 'Breadcrumb' })
  await expect(trail.getByRole('link')).toHaveText(['Favorites'])

  // The same page reached afresh, as a shared link is.
  await page.reload()
  await expect(trail.getByRole('link')).toHaveText(['Media'])
  await trail.getByRole('link', { name: 'Media' }).click()
  await expect(page.getByRole('heading', { name: 'Media', level: 1 })).toBeVisible()
})
