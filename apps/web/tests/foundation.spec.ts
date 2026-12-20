import { expect, test } from '@playwright/test'

test('Nginx serves the Laravel contract and keeps internal routes closed', async ({ request }) => {
  const health = await request.get('/api/v1/health')
  expect(health.status()).toBe(200)
  const requestId = health.headers()['x-request-id']
  expect(requestId).toMatch(/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/)
  expect(health.headers()['cache-control']).toContain('no-store')
  expect(await health.json()).toEqual({ status: 'ready', request_id: requestId })

  for (const path of ['/internal/health', '/livez', '/.env', '/index.php']) {
    expect((await request.get(path)).status(), path).toBe(404)
  }
})

for (const width of [360, 768, 1024, 1440]) {
  test(`status layanan dapat diakses pada viewport ${width}px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 })
    await page.goto('/status')
    await expect(page.getByRole('heading', { name: 'Status layanan' })).toBeVisible()
    await expect(page.getByRole('status')).toContainText('Layanan siap')
    await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth)).toBe(width)

    await page.keyboard.press('Tab')
    const skip = page.getByRole('link', { name: 'Langsung ke konten' })
    await expect(skip).toBeFocused()
    await page.keyboard.press('Enter')
    await expect(page.getByRole('main')).toBeFocused()

    const nextCheck = page.waitForResponse((response) =>
      new URL(response.url()).pathname === '/api/v1/health' && response.status() === 200)
    await page.getByRole('button', { name: 'Periksa lagi' }).click()
    await nextCheck
    await expect(page.getByRole('status')).toContainText('Layanan siap')
  })
}
