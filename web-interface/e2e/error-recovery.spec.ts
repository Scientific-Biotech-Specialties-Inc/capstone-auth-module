import { expect, test, type Page } from '@playwright/test'

async function seedSession(page: Page, role = 'IT Admin') {
  const user = { id: 1, email: 'employee@example.com', role, is_password_changed: true }
  await page.goto('/')
  await page.evaluate((snapshot) => {
    localStorage.setItem('user', JSON.stringify(snapshot))
    document.cookie = 'is_authenticated=true; path=/'
  }, user)
  return user
}

async function useWorkingHome(page: Page) {
  const user = await seedSession(page)
  await page.route('**/api/user', (route) => route.fulfill({ json: { user } }))
  await page.goto('/home')
  return page.getByRole('heading', { name: 'User & Access Management' }).locator('..')
    .getByRole('button', { name: 'Launch System' })
}

test('direct missing page shows the mascot and offers keyboard recovery on mobile', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 667 })
  await page.goto('/missing-page')

  const heading = page.getByRole('heading', { name: /404.*page not found/i })
  await expect(heading).toBeFocused()
  await expect(page.locator('img[src$="/sbsi-mascot.png"]')).toBeInViewport()
  await page.keyboard.press('Tab')
  await expect(page.getByRole('button', { name: 'Go back' })).toBeFocused()
  await page.keyboard.press('Enter')
  await expect(page).toHaveURL(/\/$/)
})

test('Go back returns to the previous portal page', async ({ page }) => {
  await page.goto('/login')
  await page.goto('/missing-page', { referer: page.url() })

  await page.getByRole('button', { name: 'Go back' }).click()

  await expect(page).toHaveURL(/\/login$/)
  await expect(page.getByRole('heading', { name: 'Welcome Back!' })).toBeVisible()
})

test('a failed page import recovers to the working portal page', async ({ page }) => {
  const launchAdmin = await useWorkingHome(page)
  await page.route(/\/assets\/AdminDashboard-[\w-]+\.js$|\/src\/components\/dashboard\/AdminDashboard\.vue(?:\?|$)/,
    (route) => route.abort())

  await launchAdmin.click()

  await expect(page.getByRole('heading', { name: /something went wrong/i })).toBeVisible()
  await page.getByRole('button', { name: 'Go back' }).click()
  await expect(page).toHaveURL(/\/home$/)
  await expect(launchAdmin).toBeVisible()
})

test('the HTML fallback works when the app script fails to load', async ({ page }) => {
  await page.route(/\/assets\/index-[\w-]+\.js$|\/src\/main\.ts(?:\?|$)/, (route) => route.abort())
  await page.goto('/login')

  await expect(page.getByRole('heading', { name: /something went wrong/i })).toBeVisible()
  await expect(page.getByRole('link', { name: 'Go back' })).toHaveAttribute('href', '/')
})

test('a dashboard read failure shows a 500 with a way back to Home', async ({ page }) => {
  const launchAdmin = await useWorkingHome(page)
  await page.route('**/api/admin/dashboard-stats', (route) => route.fulfill({
    status: 500,
    json: { message: 'Internal database error detail' },
  }))

  await launchAdmin.click()

  await expect(page.getByRole('heading', { name: /500.*something went wrong/i })).toBeVisible()
  await expect(page.getByText('Internal database error detail')).toHaveCount(0)
  await page.getByRole('button', { name: 'Go back' }).click()
  await expect(page).toHaveURL(/\/home$/)
})

test('a missing role shows a role-specific 404', async ({ page }) => {
  const user = await seedSession(page)
  await page.route('**/api/user', (route) => route.fulfill({ json: { user } }))
  await page.route('**/api/admin/roles/12345', (route) => route.fulfill({ status: 404, json: {} }))
  await page.goto('/admin/roles/12345/permissions')

  await expect(page.getByRole('heading', { name: /404.*role not found/i })).toBeVisible()
})

test('a failed form submission keeps the email field and recovery message', async ({ page }) => {
  await page.route('**/api/forgot-password', (route) => route.fulfill({ status: 500, json: {} }))
  await page.goto('/login')
  await page.getByRole('button', { name: 'Forgot password?' }).click()
  const dialog = page.getByRole('dialog')
  const email = dialog.getByRole('textbox', { name: 'Email Address' })
  await email.fill('employee@example.com')

  await dialog.getByRole('button', { name: 'Send Reset Link' }).click()

  await expect(dialog.getByRole('alert')).toHaveText('Something went wrong. Please try again.')
  await expect(email).toHaveValue('employee@example.com')
})

for (const { endpoint, userStatus } of [
  { endpoint: 'user endpoint', userStatus: 503 },
  { endpoint: 'refresh endpoint', userStatus: 401 },
]) {
  test(`a ${endpoint} outage shows an error and preserves the session snapshot`, async ({ page }) => {
    const user = await seedSession(page, 'Employee')
    await page.route('**/api/user', (route) => route.fulfill({ status: userStatus, json: {} }))
    await page.route('**/api/refresh', (route) => route.fulfill({ status: 503, json: {} }))
    await page.goto('/admin')

    await expect(page.getByRole('heading', { name: /something went wrong|service unavailable/i })).toBeVisible()
    expect(await page.evaluate(() => localStorage.getItem('user'))).toBe(JSON.stringify(user))
  })
}

test('an expired session with a failed refresh still redirects to login', async ({ page }) => {
  await seedSession(page, 'Employee')
  await page.route('**/api/user', (route) => route.fulfill({ status: 401, json: {} }))
  await page.route('**/api/refresh', (route) => route.fulfill({ status: 401, json: {} }))
  await page.goto('/admin', { waitUntil: 'commit' })

  await expect(page).toHaveURL(/\/login(?:\?|$)/)
  await expect(page.getByRole('heading', { name: 'Welcome Back!' })).toBeVisible()
  await expect(
    page.locator('[role="alert"]').filter({ hasText: 'Your session has expired. Please log in again.' }).first(),
  ).toBeVisible()
  await expect(page.locator('[role="status"]')).toHaveCount(0)
  expect(await page.evaluate(() => localStorage.getItem('user'))).toBeNull()
})
