import { generateKeyPairSync } from 'node:crypto'
import { test, expect } from '@playwright/test'

test.describe('Auth Module Smoke Tests', () => {
  test('landing page loads with title', async ({ page }) => {
    await page.goto('/')
    await expect(page).toHaveTitle(/SBSI/)
  })

  test('login page presents credentials form', async ({ page }) => {
    await page.goto('/login')

    const emailInput = page.locator('input[type="email"], input[name="email"], input#email')
    const passwordInput = page.locator('input[type="password"], input[name="password"], input#password')

    await expect(emailInput.first()).toBeVisible()
    await expect(passwordInput.first()).toBeVisible()
  })

  test('unauthenticated access to protected /admin redirects to login', async ({ page }) => {
    await page.goto('/admin')
    await expect(page).toHaveURL(/\/login/)
  })

  test('deactivated account login attempt stays on login with red error alert and toast', async ({ page }) => {
    const { publicKey } = generateKeyPairSync('rsa', {
      modulusLength: 1024,
      publicKeyEncoding: { type: 'spki', format: 'pem' },
      privateKeyEncoding: { type: 'pkcs8', format: 'pem' },
    })

    await page.route('**/api/encryption-key', (route) =>
      route.fulfill({
        status: 200,
        json: { public_key: publicKey, key_id: 'test-key-id' },
      }),
    )

    await page.route('**/api/login', (route) =>
      route.fulfill({
        status: 403,
        json: {
          code: 'ACCOUNT_INACTIVE',
          message: 'Your account has been deactivated. Please contact your administrator.',
        },
      }),
    )

    await page.goto('/login')
    await page.locator('#email').fill('arnelsy2004@gmail.com')
    await page.locator('#password').fill('SecretPass123!')
    await page.getByRole('button', { name: 'Sign In' }).click()

    await expect(page).toHaveURL(/\/login/)
    await expect(page).not.toHaveURL(/\/home/)
    await expect(
      page.locator('.login-alert'),
    ).toHaveText('Your account has been deactivated. Please contact your administrator.')
    await expect(page.locator('[role="alert"]').filter({ hasText: 'deactivated' }).first()).toBeVisible()
    await expect(page.locator('[role="status"]')).toHaveCount(0)
  })
})
