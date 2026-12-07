import { describe, it, expect, vi } from 'vitest'
import { ref } from 'vue'
import { mount } from '@vue/test-utils'
import { Eye, EyeOff } from 'lucide-vue-next'
import LoginView from '../LoginView.vue'

vi.mock('vue-router', () => ({
  useRouter: () => ({
    push: vi.fn(),
    replace: vi.fn(),
    currentRoute: { value: { query: {} } },
  }),
  useRoute: () => ({
    query: {},
  }),
}))

vi.mock('@/composables/useAuth', () => ({
  useAuth: () => ({
    login: vi.fn(),
    loginLoading: ref(false),
    loginErrors: ref({}),
    loginGeneralError: ref(null),
  }),
}))

vi.mock('@/composables/useToast', () => ({
  useToast: () => ({
    addToast: vi.fn(),
  }),
}))

describe('LoginView', () => {
  it('does not render the removed SBSI security footer text', () => {
    const wrapper = mount(LoginView, {
      global: {
        stubs: {
          ForgotPasswordModal: true,
        },
      },
    })

    expect(wrapper.text()).not.toContain('Protected by SBSI Central Identity Authority')
  })

  it('shows closed eye when password is hidden and open eye when password is visible', async () => {
    const wrapper = mount(LoginView, {
      global: {
        stubs: {
          ForgotPasswordModal: true,
        },
      },
    })

    const passwordInput = wrapper.find('#password')
    const toggleBtn = wrapper.find('.eye-toggle')

    // Initially hidden: type="password" and closed eye (EyeOff)
    expect(passwordInput.attributes('type')).toBe('password')
    expect(toggleBtn.findComponent(EyeOff).exists()).toBe(true)
    expect(toggleBtn.findComponent(Eye).exists()).toBe(false)

    // Click to show password: type="text" and open eye (Eye)
    await toggleBtn.trigger('click')
    expect(passwordInput.attributes('type')).toBe('text')
    expect(toggleBtn.findComponent(Eye).exists()).toBe(true)
    expect(toggleBtn.findComponent(EyeOff).exists()).toBe(false)

    // Click again to hide password: type="password" and closed eye (EyeOff)
    await toggleBtn.trigger('click')
    expect(passwordInput.attributes('type')).toBe('password')
    expect(toggleBtn.findComponent(EyeOff).exists()).toBe(true)
    expect(toggleBtn.findComponent(Eye).exists()).toBe(false)
  })
})
