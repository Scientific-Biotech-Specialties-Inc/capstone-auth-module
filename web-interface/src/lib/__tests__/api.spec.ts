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

function httpError(status: number, config?: InternalAxiosRequestConfig) {
  const error = new AxiosError('Request failed', undefined, config)
  error.response = { status } as AxiosError['response']
  return error
}

const originalAdapter = api.defaults.adapter

afterEach(() => {
  api.defaults.adapter = originalAdapter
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
})
