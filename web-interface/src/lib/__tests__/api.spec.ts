import axios, { AxiosError, type InternalAxiosRequestConfig } from 'axios'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { clearClientAuthState } from '@/utils/authState'
import api from '../api'

vi.mock('@/utils/authState', () => ({
  clearClientAuthState: vi.fn(),
}))

vi.mock('../encryption', () => ({
  encryptPayload: vi.fn(() => 'encrypted payload'),
}))

function httpError(status: number, config?: InternalAxiosRequestConfig, data?: unknown) {
  const error = new AxiosError('Request failed', undefined, config)
  error.response = { status, data } as AxiosError['response']
  return error
}

const originalAdapter = api.defaults.adapter
const originalLocation = window.location

afterEach(() => {
  api.defaults.adapter = originalAdapter
  Object.defineProperty(window, 'location', {
    configurable: true,
    value: originalLocation,
  })
  vi.restoreAllMocks()
})

describe('session refresh', () => {
  it('rejects every waiting request when refresh fails with an outage', async () => {
    let rejectRefresh!: (error: Error) => void
    const refresh = vi.spyOn(axios, 'post').mockReturnValue(new Promise((_, reject) => {
      rejectRefresh = reject
    }))
    api.defaults.adapter = vi.fn(config => Promise.reject(httpError(401, config)))

    const results = Promise.allSettled([api.get('/api/user'), api.get('/api/admin/users')])
    await vi.waitFor(() => expect(refresh).toHaveBeenCalledTimes(1))
    const unavailable = httpError(503)
    rejectRefresh(unavailable)

    expect(await results).toEqual([
      { status: 'rejected', reason: unavailable },
      { status: 'rejected', reason: unavailable },
    ])
    expect(refresh).toHaveBeenCalledTimes(1)
    expect(clearClientAuthState).not.toHaveBeenCalled()
  })

  it('retries an encrypted action with the original ciphertext', async () => {
    vi.spyOn(axios, 'post').mockResolvedValue({})
    const payloads: unknown[] = []
    api.defaults.adapter = async config => {
      payloads.push(config.data)
      if (payloads.length === 1) throw httpError(401, config)

      return { config, data: {}, headers: {}, status: 200, statusText: 'OK' }
    }

    await expect(api.post('/api/admin/users', { email: 'employee@example.com' })).resolves.toMatchObject({
      status: 200,
    })
    expect(payloads).toEqual(['encrypted payload', 'encrypted payload'])
  })

  it('redirects to /login?error= instead of ?message= when refresh fails with 401', async () => {
    const locationMock = { href: '/home' }
    Object.defineProperty(window, 'location', {
      configurable: true,
      value: locationMock,
    })
    vi.spyOn(axios, 'post').mockRejectedValue(httpError(401))
    api.defaults.adapter = vi.fn(config => Promise.reject(httpError(401, config)))

    await expect(api.get('/api/user')).rejects.toBeDefined()

    expect(clearClientAuthState).toHaveBeenCalledTimes(1)
    expect(locationMock.href).toBe(
      '/login?error=' + encodeURIComponent('Your session has expired. Please log in again.'),
    )
  })

  it('redirects immediately with deactivation error and skips refresh when 401 returns ACCOUNT_INACTIVE', async () => {
    const locationMock = { href: '/home' }
    Object.defineProperty(window, 'location', {
      configurable: true,
      value: locationMock,
    })
    const refreshSpy = vi.spyOn(axios, 'post')
    api.defaults.adapter = vi.fn(config =>
      Promise.reject(
        httpError(401, config, {
          code: 'ACCOUNT_INACTIVE',
          message: 'Your account has been deactivated. Please contact your administrator.',
        }),
      ),
    )

    await expect(api.get('/api/user')).rejects.toBeDefined()

    expect(refreshSpy).not.toHaveBeenCalled()
    expect(clearClientAuthState).toHaveBeenCalledTimes(1)
    expect(locationMock.href).toBe(
      '/login?error=' +
        encodeURIComponent('Your account has been deactivated. Please contact your administrator.'),
    )
  })
})
