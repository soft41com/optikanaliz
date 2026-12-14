import { defineStore } from 'pinia'
import { ref } from 'vue'

export const useUiStore = defineStore('ui', () => {
  const darkMode = ref(false)
  const sidebarOpen = ref(false)
  const sidebarCollapsed = ref(false)
  const toasts = ref([])

  const confirmDialog = ref({
    open: false,
    title: 'İşlemi Onayla',
    message: '',
    detail: '',
    confirmText: 'Onayla',
    cancelText: 'Vazgeç',
    variant: 'danger', // danger | warning | primary
  })
  let confirmResolver = null

  function initTheme() {
    const saved = localStorage.getItem('oa_theme')
    if (saved === 'dark') {
      darkMode.value = true
    } else if (saved === 'light') {
      darkMode.value = false
    } else {
      darkMode.value = window.matchMedia?.('(prefers-color-scheme: dark)').matches ?? false
    }
    sidebarCollapsed.value = localStorage.getItem('oa_sidebar_collapsed') === '1'
    applyTheme()
  }

  function toggleSidebarCollapsed() {
    sidebarCollapsed.value = !sidebarCollapsed.value
    localStorage.setItem('oa_sidebar_collapsed', sidebarCollapsed.value ? '1' : '0')
  }

  function applyTheme() {
    if (typeof document === 'undefined') return
    document.documentElement.classList.toggle('dark', darkMode.value)
  }

  function toggleDarkMode() {
    darkMode.value = !darkMode.value
    localStorage.setItem('oa_theme', darkMode.value ? 'dark' : 'light')
    applyTheme()
  }

  function notify(message, type = 'info', duration = 4000) {
    const id = Date.now() + Math.random()
    toasts.value.push({ id, message, type })
    if (duration > 0) {
      setTimeout(() => dismissToast(id), duration)
    }
  }

  function dismissToast(id) {
    toasts.value = toasts.value.filter((t) => t.id !== id)
  }

  /**
   * Opens the themed Windows 11 ContentDialog confirmation modal and returns a Promise<boolean>.
   * @param {string | { title?: string, message: string, detail?: string, confirmText?: string, cancelText?: string, variant?: 'danger'|'warning'|'primary' }} options
   */
  function confirm(options) {
    if (confirmResolver) {
      confirmResolver(false)
      confirmResolver = null
    }
    const opts = typeof options === 'string' ? { message: options } : options
    confirmDialog.value = {
      open: true,
      title: opts.title || (opts.variant === 'primary' ? 'İşlem Onayı' : 'Silme Onayı'),
      message: opts.message || 'Bu işlemi gerçekleştirmek istediğinize emin misiniz?',
      detail: opts.detail || '',
      confirmText: opts.confirmText || (opts.variant === 'primary' ? 'Onayla' : 'Sil'),
      cancelText: opts.cancelText || 'Vazgeç',
      variant: opts.variant || 'danger',
    }
    return new Promise((resolve) => {
      confirmResolver = resolve
    })
  }

  function resolveConfirm(accepted) {
    confirmDialog.value.open = false
    if (confirmResolver) {
      const fn = confirmResolver
      confirmResolver = null
      fn(Boolean(accepted))
    }
  }

  return {
    darkMode,
    sidebarOpen,
    sidebarCollapsed,
    toasts,
    confirmDialog,
    initTheme,
    toggleDarkMode,
    toggleSidebarCollapsed,
    notify,
    dismissToast,
    confirm,
    resolveConfirm,
  }
})
