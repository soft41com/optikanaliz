import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { useAuthStore } from '@/stores/auth'
import apiClient from '@/api/client'

vi.mock('@/api/client', () => ({
  default: {
    post: vi.fn(),
  },
  setAuthTokens: vi.fn(),
  clearAuthTokens: vi.fn(),
  registerRefreshHandler: vi.fn(),
}))

describe('useAuthStore', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.clearAllMocks()
  })

  it('logs in with phone and stores user + role checks', async () => {
    apiClient.post.mockResolvedValueOnce({
      data: {
        success: true,
        data: {
          access_token: 'jwt-abc',
          csrf_token: 'csrf-123',
          user: { id: 2, role: 'school_admin', name: 'Aylin', phone: '+905000000002', school_id: 1 },
        },
      },
    })

    const auth = useAuthStore()
    const res = await auth.login('05000000002', 'Demo1234!')

    expect(res.requiresContextSelection).toBe(false)
    expect(auth.isAuthenticated).toBe(true)
    expect(auth.role).toBe('school_admin')
    expect(auth.hasRole(['super_admin', 'school_admin'])).toBe(true)
    expect(auth.hasRole(['super_admin'])).toBe(false)
  })

  it('handles multi-school context selection on phone login', async () => {
    apiClient.post
      .mockResolvedValueOnce({
        data: {
          success: true,
          data: {
            requires_context_selection: true,
            selection_token: 'sel-tok-1',
            phone: '+905321112233',
            accounts: [
              { user_id: 10, school_id: 1, school_name: 'Okul 1', role: 'teacher' },
              { user_id: 20, school_id: 2, school_name: 'Okul 2', role: 'school_admin' },
            ],
          },
        },
      })
      .mockResolvedValueOnce({
        data: {
          success: true,
          data: {
            access_token: 'jwt-school2',
            csrf_token: 'csrf-456',
            user: { id: 20, role: 'school_admin', school_id: 2, phone: '+905321112233' },
          },
        },
      })

    const auth = useAuthStore()
    const step1 = await auth.login('05321112233', 'Demo1234!')
    expect(step1.requiresContextSelection).toBe(true)
    expect(step1.accounts).toHaveLength(2)
    expect(auth.isAuthenticated).toBe(false)

    await auth.selectContext(step1.selectionToken, 20)
    expect(auth.isAuthenticated).toBe(true)
    expect(auth.role).toBe('school_admin')
    expect(auth.user.school_id).toBe(2)
  })

  it('clears state on logout', async () => {
    apiClient.post.mockResolvedValueOnce({ data: { success: true } })
    const auth = useAuthStore()
    auth.user = { id: 2, role: 'teacher' }
    auth.accessToken = 'jwt-abc'

    await auth.logout()

    expect(auth.isAuthenticated).toBe(false)
    expect(auth.user).toBeNull()
  })
})
