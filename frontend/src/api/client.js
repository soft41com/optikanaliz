import axios from 'axios'

let accessToken = null
let csrfToken = null
let refreshHandler = null
let isRefreshing = false
let pendingQueue = []

export function setAuthTokens(token, csrf = null) {
  accessToken = token
  if (csrf !== null) {
    csrfToken = csrf
  }
}

export function clearAuthTokens() {
  accessToken = null
  csrfToken = null
}

export function registerRefreshHandler(fn) {
  refreshHandler = fn
}

function readCookie(name) {
  if (typeof document === 'undefined') return null
  const match = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'))
  return match ? decodeURIComponent(match[1]) : null
}

export const apiClient = axios.create({
  baseURL: '/api/v1',
  withCredentials: true,
  headers: {
    'Content-Type': 'application/json',
    Accept: 'application/json',
  },
})

apiClient.interceptors.request.use((config) => {
  if (accessToken) {
    config.headers.Authorization = `Bearer ${accessToken}`
  }
  const csrf = csrfToken || readCookie('oa_csrf')
  if (csrf) {
    config.headers['X-CSRF-Token'] = csrf
  }
  return config
})

apiClient.interceptors.response.use(
  (response) => response,
  async (error) => {
    const originalRequest = error.config
    const status = error.response?.status

    if (
      status === 401 &&
      !originalRequest._retry &&
      refreshHandler &&
      !originalRequest.url?.includes('/auth/login') &&
      !originalRequest.url?.includes('/auth/refresh')
    ) {
      if (isRefreshing) {
        return new Promise((resolve, reject) => {
          pendingQueue.push({ resolve, reject })
        }).then((newToken) => {
          originalRequest.headers.Authorization = `Bearer ${newToken}`
          return apiClient(originalRequest)
        })
      }

      originalRequest._retry = true
      isRefreshing = true

      try {
        const newToken = await refreshHandler()
        pendingQueue.forEach((p) => p.resolve(newToken))
        pendingQueue = []
        originalRequest.headers.Authorization = `Bearer ${newToken}`
        return apiClient(originalRequest)
      } catch (refreshError) {
        pendingQueue.forEach((p) => p.reject(refreshError))
        pendingQueue = []
        return Promise.reject(refreshError)
      } finally {
        isRefreshing = false
      }
    }

    return Promise.reject(error)
  }
)

export default apiClient
