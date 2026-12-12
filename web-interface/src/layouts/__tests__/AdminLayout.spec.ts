import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount } from '@vue/test-utils'
import AdminLayout from '../AdminLayout.vue'

vi.mock('vue-router', () => ({
  useRouter: () => ({
    push: vi.fn(),
  }),
  useRoute: () => ({
    path: '/admin',
  }),
}))

vi.mock('@/composables/useAuth', () => ({
  useAuth: () => ({
    logout: vi.fn().mockResolvedValue(undefined),
    clearLocalAuth: vi.fn(),
    fetchCurrentUser: vi.fn().mockResolvedValue({ success: false }),
  }),
}))

vi.mock('@/services/dashboardService', () => ({
  dashboardService: {
    fetchAuditLogs: vi.fn().mockResolvedValue({
      data: {
        data: [
          {
            id: 1,
            action: 'REFRESH_TOKEN_REUSE',
            description: 'A revoked refresh token was replayed.',
            ip_address: '127.0.0.1',
            user_agent: 'Mozilla/5.0',
            performed_at: '2026-12-07T06:00:00Z',
            actor: null,
          },
        ],
      },
    }),
  },
}))

describe('AdminLayout', () => {
  beforeEach(() => {
    Object.defineProperty(window, 'innerWidth', {
      writable: true,
      configurable: true,
      value: 375,
    })
  })

  it('renders sidebar collapsed by default on mobile and opens as an overlay drawer on toggle', async () => {
    const wrapper = mount(AdminLayout, {
      global: {
        stubs: {
          RouterLink: true,
          RouterView: true,
          ConfirmModal: true,
        },
      },
    })

    const aside = wrapper.find('aside')
    expect(aside.classes()).toContain('-translate-x-full')
    expect(aside.classes()).toContain('md:translate-x-0')

    const mainWrapper = wrapper.find('aside + div')
    expect(mainWrapper.classes()).toContain('pl-0')

    // No backdrop initially
    expect(wrapper.find('div[aria-hidden="true"]').exists()).toBe(false)

    // Toggle sidebar on mobile -> opens overlay drawer + backdrop
    await wrapper.find('button[title="Toggle Sidebar"]').trigger('click')
    expect(aside.classes()).toContain('translate-x-0')
    expect(wrapper.find('div[aria-hidden="true"]').exists()).toBe(true)

    // Close via mobile close button
    await wrapper.find('button[aria-label="Close sidebar"]').trigger('click')
    expect(aside.classes()).toContain('-translate-x-full')
    expect(wrapper.find('div[aria-hidden="true"]').exists()).toBe(false)
  })

  it('opens notifications dropdown when notification bell is clicked', async () => {
    const wrapper = mount(AdminLayout, {
      global: {
        stubs: {
          RouterLink: true,
          RouterView: true,
          ConfirmModal: true,
        },
      },
    })

    const bellBtn = wrapper.find('button[aria-label="Open notifications"]')
    expect(bellBtn.exists()).toBe(true)
    await bellBtn.trigger('click')

    expect(wrapper.text()).toContain('Notifications')
    expect(wrapper.text()).toContain('Mark all read')
    expect(wrapper.text()).toContain('View all notifications')
  })
})
