import { describe, it, expect, vi, beforeEach } from 'vitest'
import { ref, nextTick } from 'vue'
import { mount, flushPromises } from '@vue/test-utils'
import { Eye, EyeOff } from 'lucide-vue-next'
import LoginView from '../LoginView.vue'

const mockPush = vi.fn()
const mockReplace = vi.fn()
const mockLogin = vi.fn()
const mockAddToast = vi.fn()
const mockLoginGeneralError = ref<string | null>(null)
let mockQuery: Record<string, string> = {}

vi.mock('vue-router', () => ({
  useRouter: () => ({
    push: mockPush,
    replace: mockReplace,
    currentRoute: { value: { query: mockQuery } },
  }),
  useRoute: () => ({
    query: mockQuery,
  }),
}))

vi.mock('@/composables/useAuth', () => ({
  useAuth: () => ({
    login: mockLogin,
    loginLoading: ref(false),
    loginErrors: ref({}),
    loginGeneralError: mockLoginGeneralError,
  }),
}))

vi.mock('@/composables/useToast', () => ({
  useToast: () => ({
    addToast: mockAddToast,
  }),
}))

describe('LoginView', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    mockQuery = {}
    mockLoginGeneralError.value = null
  })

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

  it('shows red error toast and alert banner when mounted with ?error= query', async () => {
    mockQuery = { error: 'Your account has been deactivated. Please contact your administrator.' }

    const wrapper = mount(LoginView, {
      global: {
        stubs: {
          ForgotPasswordModal: true,
        },
      },
    })
    await nextTick()

    expect(mockAddToast).toHaveBeenCalledWith({
      message: 'Your account has been deactivated. Please contact your administrator.',
      type: 'error',
      duration: 6000,
    })
    expect(wrapper.find('[role="alert"]').text()).toContain(
      'Your account has been deactivated. Please contact your administrator.',
    )
  })

  it('shows success toast when mounted with ?message= query', () => {
    mockQuery = { message: 'Successfully logged out.' }

    mount(LoginView, {
      global: {
        stubs: {
          ForgotPasswordModal: true,
        },
      },
    })

    expect(mockAddToast).toHaveBeenCalledWith({
      message: 'Successfully logged out.',
      type: 'success',
      duration: 4000,
    })
  })

  it('stays on login and displays an error toast when login fails for deactivated account', async () => {
    mockLogin.mockImplementation(async () => {
      mockLoginGeneralError.value =
        'Your account has been deactivated. Please contact your administrator.'
      return { success: false, user: null }
    })

    const wrapper = mount(LoginView, {
      global: {
        stubs: {
          ForgotPasswordModal: true,
        },
      },
    })

    await wrapper.find('#email').setValue('arnelsy2004@gmail.com')
    await wrapper.find('#password').setValue('SecretPass123!')
    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(mockPush).not.toHaveBeenCalledWith('/home')
    expect(mockAddToast).toHaveBeenCalledWith({
      message: 'Your account has been deactivated. Please contact your administrator.',
      type: 'error',
      duration: 6000,
    })
    expect(wrapper.find('[role="alert"]').text()).toContain(
      'Your account has been deactivated. Please contact your administrator.',
    )
  })
})
