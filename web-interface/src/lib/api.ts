import axios from 'axios'
import { clearClientAuthState } from '@/utils/authState'

const api = axios.create({
  baseURL: '',
  withCredentials: true,
  headers: {
    'Content-Type': 'application/json',
    'Accept': 'application/json',
  }
})

import { encryptPayload } from './encryption'

// Request interceptor for auth tokens and encryption
api.interceptors.request.use((config) => {

  // Payload Encryption for POST, PUT, PATCH
  // Skip encryption for auth endpoints — login and refresh must send plain JSON
  const methodsWithBody = ['post', 'put', 'patch']
  const skipEncryptionUrls = ['/api/login', '/api/refresh']
  const shouldSkipEncryption = skipEncryptionUrls.some(url => config.url?.includes(url))
  if (config.method && methodsWithBody.includes(config.method.toLowerCase()) && config.data
    && !shouldSkipEncryption && !config.headers.has('X-Encrypted')) {
    try {
      config.data = encryptPayload(config.data)
      config.headers['X-Encrypted'] = 'true'
      config.headers['Content-Type'] = 'text/plain' // Send as raw string
    } catch (err) {
      console.error('Encryption failed, sending as plaintext', err)
    }
  }

  return config
})

// Track whether a refresh is already in-flight to avoid parallel refresh calls
let refreshPromise: Promise<void> | null = null

function clearAuthAndRedirect() {
  clearClientAuthState()
  window.location.href = '/login?message=' + encodeURIComponent('Your session has expired. Please log in again.')
}

async function refreshSession() {
  try {
    // Refresh uses cookies and a plain request so it cannot re-enter the interceptor.
    await axios.post('/api/refresh', {}, { withCredentials: true })
  } catch (error) {
    const status = axios.isAxiosError(error) ? error.response?.status : undefined
    if (status === 401 || status === 403) clearAuthAndRedirect()
    throw error
  } finally {
    refreshPromise = null
  }
}

// Global response interceptor: try token refresh before logging the user out
api.interceptors.response.use(
  (response) => response,
  async (error) => {
    const originalRequest = error.config

    // Only attempt refresh on 401s that aren't the refresh/login endpoints themselves
    // and haven't already been retried once.
    if (
      error.response?.status === 401 &&
      originalRequest &&
      !originalRequest._retried &&
      !originalRequest.url?.includes('/api/refresh') &&
      !originalRequest.url?.includes('/api/login') &&
      !originalRequest.url?.includes('/api/logout')
    ) {
      originalRequest._retried = true

      refreshPromise ??= refreshSession()
      await refreshPromise
      return api(originalRequest)
    }

    return Promise.reject(error)
  }
)

export default api
