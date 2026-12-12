import { describe, it, expect, beforeEach, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import PasswordPolicyManagement from '../PasswordPolicyManagement.vue'
import { authService } from '@/services/authService'

vi.mock('@/services/authService', () => ({
  authService: {
    getAdminPasswordPolicy: vi.fn(),
    updateAdminPasswordPolicy: vi.fn(),
  },
}))

vi.mock('@/composables/useToast', () => ({
  useToast: () => ({ addToast: vi.fn() }),
}))

describe('PasswordPolicyManagement', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(authService.getAdminPasswordPolicy).mockResolvedValue({
      data: {
        policy: {
          min_length: 12,
          temp_password_expiry_hours: 48,
          max_password_age_days: 90,
          password_history_count: 5,
          change_cooldown_hours: 24,
          force_change_window_minutes: 15,
          updated_at: null,
          updated_by: null,
        },
      },
    } as any)
  })

  it('loads and displays Super Admin password policy settings', async () => {
    const wrapper = mount(PasswordPolicyManagement)
    await flushPromises()

    const maxAgeInput = wrapper.find('#max-password-age').element as HTMLInputElement
    const historyInput = wrapper.find('#history-count').element as HTMLInputElement
    expect(maxAgeInput.value).toBe('90')
    expect(historyInput.value).toBe('5')
  })

  it('submits updated password policy values', async () => {
    vi.mocked(authService.updateAdminPasswordPolicy).mockResolvedValue({
      data: {
        message: 'Password policy updated successfully.',
        policy: {
          min_length: 14,
          temp_password_expiry_hours: 48,
          max_password_age_days: 60,
          password_history_count: 5,
          change_cooldown_hours: 24,
          force_change_window_minutes: 15,
        },
      },
    } as any)

    const wrapper = mount(PasswordPolicyManagement)
    await flushPromises()

    await wrapper.find('#max-password-age').setValue(60)
    await wrapper.find('#min-length').setValue(14)
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(authService.updateAdminPasswordPolicy).toHaveBeenCalledWith(
      expect.objectContaining({
        max_password_age_days: 60,
        min_length: 14,
      }),
    )
  })
})
