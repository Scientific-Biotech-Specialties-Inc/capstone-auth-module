import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount } from '@vue/test-utils'
import LandingPage from '../LandingPage.vue'

describe('LandingPage', () => {
  beforeEach(() => {
    vi.stubGlobal(
      'IntersectionObserver',
      class {
        observe = vi.fn()
        disconnect = vi.fn()
        unobserve = vi.fn()
      },
    )
  })

  it('orders top navbar links as Home, Features, Systems', () => {
    const wrapper = mount(LandingPage, {
      global: {
        stubs: {
          RouterLink: true,
        },
      },
    })

    const navLabels = wrapper.findAll('.lp-nav-links .lp-nav-link').map((el) => el.text().trim())
    expect(navLabels).toEqual(['Home', 'Features', 'Systems'])
  })

  it('renders features as the second section after hero, followed by systems', () => {
    const wrapper = mount(LandingPage, {
      global: {
        stubs: {
          RouterLink: true,
        },
      },
    })

    const sectionIds = wrapper.findAll('section').map((el) => el.attributes('id'))
    expect(sectionIds).toEqual(['hero', 'features', 'systems'])
  })

  it('renders mobile burger navigation trigger', () => {
    const wrapper = mount(LandingPage, {
      global: {
        stubs: {
          RouterLink: true,
        },
      },
    })

    const burgerBtn = wrapper.find('.lp-mobile-menu button.lp-burger-btn[aria-label="Open navigation menu"]')
    expect(burgerBtn.exists()).toBe(true)
  })
})
