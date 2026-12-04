import { createApp } from 'vue'
import './style.css'
import App from './App.vue'
import router from './router'
import { markFailedView, pageError } from './router/errorRecovery'

const app = createApp(App)
app.config.errorHandler = (error, _instance, info) => {
  console.error(`Auth Portal view failed (${info}):`, error)
  markFailedView(router.currentRoute.value.fullPath)
  pageError.value = {}
}
app.use(router)

// Keep the static startup screen in place until the initial route settles.
const mount = () => app.mount('#app')
void router.isReady().then(mount, mount)
