import { AxiosError, AxiosHeaders } from 'axios'
import { describe, expect, it, vi } from 'vitest'
import { usePageLoad } from '../usePageLoad'

function httpError(status: number) {
  const config = { headers: new AxiosHeaders() }
  return new AxiosError('Request failed', undefined, config, undefined, {
    config,
    data: {},
    headers: {},
    status,
    statusText: '',
  })
}

describe('usePageLoad', () => {
  it('blocks the initial failed view and clears the error after a successful load', async () => {
    const { blockingError, load, loading } = usePageLoad()
    const apply = vi.fn()

    await load(() => Promise.reject(httpError(500)), apply)
    expect(blockingError.value).toEqual({ status: 500 })
    expect(loading.value).toBe(false)
    expect(apply).not.toHaveBeenCalled()

    await load(() => Promise.resolve(['record']), apply)
    expect(blockingError.value).toBeNull()
    expect(apply).toHaveBeenCalledWith(['record'])
  })

  it('keeps loaded data after an outage and blocks it when access is denied', async () => {
    const { blockingError, error, load } = usePageLoad()
    const apply = vi.fn()
    await load(() => Promise.resolve(['record']), apply)

    await load(() => Promise.reject(new Error('Connection lost')), apply)
    expect(error.value).toEqual({ status: undefined })
    expect(blockingError.value).toBeNull()
    expect(apply).toHaveBeenCalledTimes(1)

    await load(() => Promise.reject(httpError(403)), apply)
    expect(blockingError.value).toEqual({ status: 403 })
  })

  it('ignores the result and loading state of a superseded request', async () => {
    const { error, load, loading } = usePageLoad()
    const apply = vi.fn()
    let rejectOlder!: (error: Error) => void
    let finishLatest!: (result: string) => void

    const older = load(() => new Promise<string>((_, reject) => {
      rejectOlder = reject
    }), apply)
    const latest = load(() => new Promise<string>((resolve) => {
      finishLatest = resolve
    }), apply)

    rejectOlder(httpError(500))
    await older
    expect(loading.value).toBe(true)
    expect(error.value).toBeNull()

    finishLatest('latest')
    await latest
    expect(loading.value).toBe(false)
    expect(apply.mock.calls).toEqual([['latest']])
  })
})
