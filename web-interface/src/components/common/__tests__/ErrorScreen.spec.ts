import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import ErrorScreen from '../ErrorScreen.vue'

const Page = { template: '<div />' }
let wrapper: VueWrapper | undefined

async function openErrorScreen(props: InstanceType<typeof ErrorScreen>['$props'] = {}) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'landing', component: Page },
      { path: '/login', name: 'login', component: Page },
      { path: '/:pathMatch(.*)*', name: 'not-found', component: Page },
    ],
  })
  await router.push('/missing')
  wrapper = mount(ErrorScreen, {
    props,
    attachTo: document.body,
    global: { plugins: [router] },
  })
  return { router, screen: wrapper }
}

afterEach(() => {
  wrapper?.unmount()
})

describe('ErrorScreen', () => {
  it('shows the status and supplied copy, with focus on the heading', async () => {
    const { screen } = await openErrorScreen({
      status: 404,
      title: 'Role not found',
      description: 'The selected role is unavailable.',
    })

    const heading = screen.get('h1')
    expect(heading.text()).toBe('404 · Role not found')
    expect(document.activeElement).toBe(heading.element)
    expect(screen.text()).toContain('The selected role is unavailable.')
    expect(screen.get('img').attributes('src')).toBe('/sbsi-mascot.png')
  })

  it('links the Go back button to the landing fallback', async () => {
    const { router, screen } = await openErrorScreen()

    expect(screen.get('h1').text()).toBe('Something went wrong')
    await screen.get('button').trigger('click')
    await flushPromises()

    expect(router.currentRoute.value.name).toBe('landing')
  })
})
