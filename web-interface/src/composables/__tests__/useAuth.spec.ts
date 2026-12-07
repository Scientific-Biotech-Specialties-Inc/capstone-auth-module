import { describe, it, expect, beforeEach, vi } from 'vitest'
import { useAuth } from '../useAuth'
import { authService } from '@/services/authService'

vi.mock('@/services/authService', () => ({
  authService: {
    login: vi.fn(),
    logout: vi.fn(),
    fetchMe: vi.fn(),
    forgotPassword: vi.fn(),
    resetPassword: vi.fn(),
    verifyEmail: vi.fn(),
    resendVerification: vi.fn(),
    changePassword: vi.fn(),
  },
}))

describe('useAuth', () => {
  beforeEach(() => {
    localStorage.clear()
    sessionStorage.clear()
    vi.clearAllMocks()
  })

  it('stores password_change_context when login requires password change', async () => {
    vi.mocked(authService.login).mockResolvedValue({
      data: {
        user: { id: 10, email: 'new@sbsi.com', is_active: false, is_password_changed: false },
        password_change_required: true,
        password_change_reason: 'temporary_password',
        password_change_expires_at: '2026-12-06T15:15:00Z',
        force_change_window_minutes: 15,
        min_password_length: 12,
      },
    } as any)

    const { login } = useAuth()
    const result = await login({ email: 'new@sbsi.com', password: 'TempPassword1!' })

    expect(result.success).toBe(true)
    const ctx = JSON.parse(sessionStorage.getItem('password_change_context') || '{}')
    expect(ctx.reason).toBe('temporary_password')
    expect(ctx.windowMinutes).toBe(15)
  })

  it('persists activated server user and clears context on changePassword success', async () => {
    sessionStorage.setItem('password_change_context', JSON.stringify({ reason: 'temporary_password' }))
    vi.mocked(authService.changePassword).mockResolvedValue({
      data: {
        message: 'Password has been successfully updated.',
        user: { id: 10, email: 'new@sbsi.com', is_active: true, is_password_changed: true },
      },
    } as any)

    const { changePassword } = useAuth()
    const res = await changePassword({
      current_password: 'TempPassword1!',
      new_password: 'NewStrongPassword1!',
      new_password_confirmation: 'NewStrongPassword1!',
    })

    expect(res.success).toBe(true)
    expect(sessionStorage.getItem('password_change_context')).toBeNull()
    expect(JSON.parse(localStorage.getItem('user') || '{}').is_active).toBe(true)
  })

  it('handles PASSWORD_CHANGE_WINDOW_EXPIRED by clearing client auth state', async () => {
    localStorage.setItem('user', JSON.stringify({ id: 10 }))
    vi.mocked(authService.changePassword).mockRejectedValue({
      response: {
        status: 401,
        data: {
          code: 'PASSWORD_CHANGE_WINDOW_EXPIRED',
          message: 'Your password update session has timed out.',
        },
      },
    })

    const { changePassword } = useAuth()
    const res = await changePassword({
      current_password: 'TempPassword1!',
      new_password: 'NewStrongPassword1!',
      new_password_confirmation: 'NewStrongPassword1!',
    })

    expect(res.success).toBe(false)
    expect(res.windowExpired).toBe(true)
    expect(localStorage.getItem('user')).toBeNull()
  })

  it('rejects 403 ACCOUNT_INACTIVE at login, clears auth state, and sets deactivation message', async () => {
    localStorage.setItem('user', JSON.stringify({ id: 99, is_active: true }))
    vi.mocked(authService.login).mockRejectedValue({
      response: {
        status: 403,
        data: {
          code: 'ACCOUNT_INACTIVE',
          message: 'Your account has been deactivated. Please contact your administrator.',
        },
      },
    })

    const { login, loginGeneralError } = useAuth()
    const result = await login({ email: 'arnelsy2004@gmail.com', password: 'Password123!' })

    expect(result).toEqual({ success: false, user: null })
    expect(loginGeneralError.value).toBe(
      'Your account has been deactivated. Please contact your administrator.',
    )
    expect(localStorage.getItem('user')).toBeNull()
  })

  it('treats 403 ACCOUNT_INACTIVE from fetchCurrentUser as sessionExpired after clearing client state', async () => {
    localStorage.setItem('user', JSON.stringify({ id: 99, is_active: true }))
    vi.mocked(authService.fetchMe).mockRejectedValue({
      response: {
        status: 403,
        data: {
          code: 'ACCOUNT_INACTIVE',
          message: 'Your account has been deactivated. Please contact your administrator.',
        },
      },
    })

    const { fetchCurrentUser } = useAuth()
    const result = await fetchCurrentUser()

    expect(result).toEqual({ success: false, user: null, sessionExpired: true })
    expect(localStorage.getItem('user')).toBeNull()
  })
})
