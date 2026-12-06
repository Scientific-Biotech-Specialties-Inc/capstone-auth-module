import { isAxiosError } from 'axios'
import { computed, ref } from 'vue'

export function usePageLoad() {
  const loading = ref(true)
  const hasLoaded = ref(false)
  const error = ref<{ status?: number } | null>(null)
  let latestRequest = 0

  const blockingError = computed(() => {
    if (!hasLoaded.value || error.value?.status === 401 || error.value?.status === 403) {
      return error.value
    }
    return null
  })

  async function load<T>(request: () => Promise<T>, apply: (data: T) => void) {
    const requestId = ++latestRequest
    loading.value = true
    error.value = null

    try {
      const data = await request()
      if (requestId === latestRequest) {
        apply(data)
        hasLoaded.value = true
      }
    } catch (cause) {
      if (requestId === latestRequest) {
        error.value = { status: isAxiosError(cause) ? cause.response?.status : undefined }
      }
    } finally {
      if (requestId === latestRequest) loading.value = false
    }
  }

  return { loading, error, blockingError, load }
}
