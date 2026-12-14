import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import apiClient, { clearAuthTokens, registerRefreshHandler, setAuthTokens } from '@/api/client'

export const useAuthStore = defineStore('auth', () => {
  const user = ref(null)
  const accessToken = ref(null)
  const initialized = ref(false)
  const loading = ref(false)

  const isAuthenticated = computed(() => Boolean(user.value && accessToken.value))
  const role = computed(() => user.value?.role ?? null)
  const isImpersonating = computed(() => Boolean(user.value?.impersonated_by))
  const availableContexts = computed(() => user.value?.available_contexts || [])

  function hasRole(allowedRoles) {
    if (!allowedRoles || allowedRoles.length === 0) return true
    return allowedRoles.includes(role.value)
  }

  function applyAuthPayload(payload) {
    accessToken.value = payload.access_token
    user.value = payload.user
    setAuthTokens(payload.access_token, payload.csrf_token)
    initialized.value = true
    return payload.user
  }

  /**
   * Logs in with phone number (primary) + password.
   * When the phone number belongs to multiple schools/roles, returns
   * { requiresContextSelection: true, selectionToken, phone, accounts }.
   */
  async function login(phone, password) {
    loading.value = true
    try {
      const { data } = await apiClient.post('/auth/login', { phone, password })
      const payload = data.data
      if (payload?.requires_context_selection) {
        return {
          requiresContextSelection: true,
          selectionToken: payload.selection_token,
          phone: payload.phone,
          accounts: payload.accounts || [],
        }
      }
      const loggedUser = applyAuthPayload(payload)
      return { requiresContextSelection: false, user: loggedUser }
    } finally {
      loading.value = false
    }
  }

  async function selectContext(selectionToken, userId) {
    loading.value = true
    try {
      const { data } = await apiClient.post('/auth/select-context', {
        selection_token: selectionToken,
        user_id: Number(userId),
      })
      return applyAuthPayload(data.data)
    } finally {
      loading.value = false
    }
  }

  async function switchContext(userId) {
    loading.value = true
    try {
      const { data } = await apiClient.post('/auth/switch-context', {
        user_id: Number(userId),
      })
      return applyAuthPayload(data.data)
    } finally {
      loading.value = false
    }
  }

  async function refreshSession() {
    try {
      const { data } = await apiClient.post('/auth/refresh')
      const payload = data.data
      accessToken.value = payload.access_token
      user.value = payload.user
      setAuthTokens(payload.access_token, payload.csrf_token)
      return payload.access_token
    } catch (err) {
      user.value = null
      accessToken.value = null
      clearAuthTokens()
      throw err
    }
  }

  async function initSession() {
    if (initialized.value) return
    registerRefreshHandler(refreshSession)
    try {
      await refreshSession()
    } catch {
      // No active session cookie; user stays unauthenticated
    } finally {
      initialized.value = true
    }
  }

  async function impersonatePrincipal(schoolId, principalId = null) {
    loading.value = true
    try {
      const payloadBody = { school_id: Number(schoolId) }
      if (principalId) payloadBody.principal_id = Number(principalId)
      const { data } = await apiClient.post('/auth/impersonate', payloadBody)
      return applyAuthPayload(data.data)
    } finally {
      loading.value = false
    }
  }

  async function stopImpersonation() {
    loading.value = true
    try {
      const { data } = await apiClient.post('/auth/stop-impersonation')
      return applyAuthPayload(data.data)
    } finally {
      loading.value = false
    }
  }

  async function logout() {
    try {
      await apiClient.post('/auth/logout')
    } catch {
      // Ignore network errors during logout
    } finally {
      user.value = null
      accessToken.value = null
      clearAuthTokens()
    }
  }

  return {
    user,
    accessToken,
    initialized,
    loading,
    isAuthenticated,
    isImpersonating,
    availableContexts,
    role,
    hasRole,
    login,
    selectContext,
    switchContext,
    impersonatePrincipal,
    stopImpersonation,
    refreshSession,
    initSession,
    logout,
  }
})
