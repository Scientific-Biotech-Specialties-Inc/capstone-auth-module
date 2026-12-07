import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount } from '@vue/test-utils'
import HomePage from '../HomePage.vue'

const mockLogout = vi.fn().mockResolvedValue(undefined)
const mockFetchCurrentUser = vi.fn().mockResolvedValue({ success: false })
const mockPush = vi.fn()

vi.mock('vue-router', () => ({
  useRouter: () => ({
    push: mockPush,
  }),
}))

vi.mock('@/composables/useAuth', () => ({
  useAuth: () => ({
    logout: mockLogout,
    fetchCurrentUser: mockFetchCurrentUser,
  }),
}))

describe('HomePage', () => {
  beforeEach(() => {
    localStorage.setItem(
      'user',
      JSON.stringify({
        profile: {
          first_name: 'Sofia',
          last_name: 'Montenegro',
          role: { name: 'Super Admin' },
        },
      }),
    )
  })

  it('keeps the navbar title visible with responsive font sizing and collapses user details + logout into mobile dropdown', () => {
    const wrapper = mount(HomePage)

    const title = wrapper.find('nav span')
    expect(title.text()).toContain('SBSI Unified Operations Center')
    expect(title.classes()).toContain('text-xs')
    expect(title.classes()).toContain('truncate')
    expect(title.classes()).not.toContain('hidden')

    const desktopUserBar = wrapper.find('nav .hidden.sm\\:flex')
    expect(desktopUserBar.exists()).toBe(true)
    expect(desktopUserBar.text()).toContain('Sofia Montenegro')
    expect(desktopUserBar.text()).toContain('Logout')

    const mobileMenuWrapper = wrapper.find('nav .sm\\:hidden')
    expect(mobileMenuWrapper.exists()).toBe(true)

    const mobileTrigger = mobileMenuWrapper.find('button[aria-label="Open user menu"]')
    expect(mobileTrigger.exists()).toBe(true)
    expect(mobileTrigger.text()).toContain('SM')
  })
})
