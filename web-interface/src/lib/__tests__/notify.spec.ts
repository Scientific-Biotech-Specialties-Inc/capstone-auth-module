import { beforeEach, describe, expect, it, vi } from 'vitest'
import { toast } from '@/composables/useToast'
import { notifyApiError } from '../notify'

vi.mock('@/composables/useToast', () => ({
  toast: { error: vi.fn() },
}))

describe('notifyApiError', () => {
  beforeEach(() => vi.clearAllMocks())

  it('uses the recovery message for server errors', () => {
    const error = { response: { status: 500, data: { message: 'Database exception' } } }
    const result = notifyApiError(error, 'user', 'Failed to create user.')

    expect(result.message).toBe('Failed to create user.')
    expect(toast.error).toHaveBeenCalledWith(result.message)
  })

  it('preserves field validation and duplicate feedback', () => {
    expect(notifyApiError({ response: { status: 422, data: {} } }, 'user', 'Failed').message).toBe('')
    expect(toast.error).not.toHaveBeenCalled()

    expect(notifyApiError({ response: { status: 409 } }, 'user', 'Failed').isDuplicate).toBe(true)
    expect(toast.error).toHaveBeenCalledTimes(1)
  })
})
