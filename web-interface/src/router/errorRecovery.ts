import { shallowRef } from 'vue'
import type { RouteLocationResolved, Router } from 'vue-router'

export class PageLoadError extends Error {
  readonly status?: number

  constructor(status?: number) {
    super('Could not load the Auth Portal page')
    this.status = status
  }
}

export const pageError = shallowRef<{
  status?: number
  restoreCurrentView?: boolean
}>()

let previousPortalPath: string | undefined
const failedViewPaths = new Set<string>()

type ReturnableRoute = Pick<RouteLocationResolved, 'name' | 'fullPath'>

export function isReturnableRoute(route: ReturnableRoute) {
  return Boolean(route.name)
    && !['not-found', 'logout', 'verify-email'].includes(String(route.name))
    && !failedViewPaths.has(route.fullPath)
}

export function markFailedView(path: string) {
  failedViewPaths.add(path)
}

export function finishNavigation(to: ReturnableRoute, from: ReturnableRoute) {
  if (isReturnableRoute(from) && (!pageError.value || pageError.value.restoreCurrentView)) {
    previousPortalPath = from.fullPath
  }
  failedViewPaths.delete(to.fullPath)
  pageError.value = undefined
}

export function goBackFromError(router: Router) {
  if (pageError.value?.restoreCurrentView) {
    pageError.value = undefined
    return
  }

  const { origin, pathname } = window.location
  const currentRoute = router.currentRoute.value
  const historyBack = router.options.history.state.back
  const candidates = [
    { path: previousPortalPath },
    { path: historyBack },
    { path: document.referrer, referrer: true },
  ]

  for (const { path, referrer } of candidates) {
    if (typeof path !== 'string' || !path) continue

    let url: URL
    try {
      url = new URL(path, origin)
    } catch {
      continue
    }
    if (url.origin !== origin) continue

    const route = router.resolve(`${url.pathname}${url.search}${url.hash}`)
    if (!isReturnableRoute(route) || route.path === pathname
      || route.fullPath === currentRoute.fullPath) continue
    if (referrer && ['reset-password', 'force-change-password'].includes(String(route.name))) continue

    // Use browser history when the previous entry is the working page.
    if (path === historyBack) {
      router.back()
      return
    }
    return router.replace(route.fullPath)
  }

  if (currentRoute.name === 'landing') {
    window.location.assign('/')
    return
  }

  return router.replace({ name: 'landing' })
}
