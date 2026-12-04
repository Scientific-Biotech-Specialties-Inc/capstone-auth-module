import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

const Page = { template: '<div />' }

async function openMissingPage(referrer = '') {
  window.history.replaceState(null, '', '/missing')
  vi.spyOn(document, 'referrer', 'get').mockReturnValue(referrer)
  vi.resetModules()
  const recovery = await import('../errorRecovery')
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'landing', component: Page },
      { path: '/login', name: 'login', component: Page },
      { path: '/reset-password/:token?', name: 'reset-password', component: Page },
      { path: '/:pathMatch(.*)*', name: 'not-found', component: Page },
    ],
  })
  router.afterEach((to, from, failure) => {
    if (!failure) recovery.finishNavigation(to, from)
  })
  await router.push('/missing')
  return { router, recovery }
}

afterEach(() => {
  vi.restoreAllMocks()
})

describe('error recovery', () => {
  it.each([
    'https://other.example.com/login',
    `${window.location.origin}/reset-password`,
  ])('uses the landing page for an unsafe referrer (%s)', async (referrer) => {
    const { router, recovery } = await openMissingPage(referrer)

    await recovery.goBackFromError(router)

    expect(router.currentRoute.value.name).toBe('landing')
  })

  it('accepts a known same-origin portal referrer', async () => {
    const { router, recovery } = await openMissingPage(`${window.location.origin}/login`)

    await recovery.goBackFromError(router)

    expect(router.currentRoute.value.name).toBe('login')
  })

  it('returns to the last working portal page across missing pages', async () => {
    const { router, recovery } = await openMissingPage()
    await router.push('/login')
    await router.push('/missing')
    await router.push('/still-missing')

    await recovery.goBackFromError(router)

    expect(router.currentRoute.value.name).toBe('login')
  })

  it('removes the overlay without navigating when the previous page is still open', async () => {
    const { router, recovery } = await openMissingPage()
    await router.push('/login')
    recovery.pageError.value = { restoreCurrentView: true }

    recovery.goBackFromError(router)

    expect(recovery.pageError.value).toBeUndefined()
    expect(router.currentRoute.value.name).toBe('login')
  })

  it('excludes a failed view from Back until the user reopens it', async () => {
    const { router, recovery } = await openMissingPage()
    await router.push('/login')
    recovery.markFailedView('/login')
    await router.push('/missing')

    expect(recovery.isReturnableRoute(router.resolve('/login'))).toBe(false)

    await router.push('/login')

    expect(recovery.isReturnableRoute(router.resolve('/login'))).toBe(true)
  })
})
