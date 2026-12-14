<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'
import apiClient from '@/api/client'
import { useOfflineQueue } from '@/composables/useOfflineQueue'
import ExamStepBar from '@/components/exams/ExamStepBar.vue'
import {
  LayoutDashboard,
  FileSpreadsheet,
  ScanLine,
  Users,
  BookOpen,
  Target,
  MessageSquare,
  BarChart3,
  Building2,
  Settings,
  Sun,
  Moon,
  LogOut,
  X,
  WifiOff,
  Bell,
  LayoutGrid,
  Plus,
  Sparkles,
  ShieldAlert,
  CornerUpLeft,
  Menu,
} from 'lucide-vue-next'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const ui = useUiStore()
const offline = useOfflineQueue()

const notifications = ref([])
const unreadCount = ref(0)
const notifOpen = ref(false)
const contextMenuOpen = ref(false)
const mobileMoreOpen = ref(false)
const clockText = ref('')
let clockTimer = null

const STAFF = ['super_admin', 'school_admin', 'teacher']
const SCHOOL_STAFF = ['school_admin', 'teacher']
const SCHOOL_ADMIN = ['school_admin']
const TENANT_USERS = ['school_admin', 'teacher', 'student', 'parent']

const EXAM_STEP_ROUTES = new Set([
  'exam-info',
  'exam-detail',
  'exam-upload',
  'exam-review',
  'exam-analysis-questions',
  'exam-analysis-classes',
  'exam-analysis-student',
  'exam-share',
])

const activeExamId = computed(() =>
  EXAM_STEP_ROUTES.has(String(route.name || '')) && route.params.id ? Number(route.params.id) : null
)

const navGroups = [
  {
    id: 'general',
    label: 'Genel Bakış',
    items: [
      { to: '/', name: 'dashboard', match: ['dashboard'], labelKey: 'nav.dashboard', short: 'Panel', icon: LayoutDashboard, roles: null },
      {
        to: '/exams',
        name: 'exams',
        match: ['exams', 'exam-new', 'exam-info', 'exam-detail', 'exam-upload', 'exam-review', 'exam-analysis-questions', 'exam-analysis-classes', 'exam-analysis-student', 'exam-share'],
        labelKey: 'nav.exams',
        short: 'Sınavlar',
        icon: FileSpreadsheet,
        roles: TENANT_USERS,
      },
      { to: '/templates', name: 'templates', match: ['templates'], labelKey: 'nav.templates', short: 'Şablonlar', icon: ScanLine, roles: STAFF },
    ],
  },
  {
    id: 'academic',
    label: 'Akademik Kayıt',
    items: [
      { to: '/students', name: 'students', match: ['students'], labelKey: 'nav.students', short: 'Öğrenciler', icon: Users, roles: SCHOOL_STAFF },
      { to: '/classes', name: 'classes', match: ['classes'], labelKey: 'nav.classes', short: 'Sınıflar', icon: BookOpen, roles: SCHOOL_ADMIN },
      { to: '/outcomes', name: 'outcomes', match: ['outcomes'], labelKey: 'nav.outcomes', short: 'Kazanımlar', icon: Target, roles: STAFF },
    ],
  },
  {
    id: 'comms',
    label: 'İletişim & Analiz',
    items: [
      { to: '/sms', name: 'sms', match: ['sms'], labelKey: 'nav.sms', short: 'SMS', icon: MessageSquare, roles: SCHOOL_ADMIN },
      { to: '/reports', name: 'reports', match: ['reports'], labelKey: 'nav.reports', short: 'Raporlar', icon: BarChart3, roles: SCHOOL_STAFF },
    ],
  },
  {
    id: 'system',
    label: 'Yönetim',
    items: [
      { to: '/schools', name: 'schools', match: ['schools'], labelKey: 'nav.schools', short: 'Okullar', icon: Building2, roles: ['super_admin'] },
      { to: '/settings', name: 'settings', match: ['settings'], labelKey: 'nav.settings', short: 'Ayarlar', icon: Settings, roles: SCHOOL_ADMIN },
    ],
  },
]

const visibleGroups = computed(() =>
  navGroups
    .map((group) => ({
      ...group,
      items: group.items.filter((item) => !item.roles || auth.hasRole(item.roles)),
    }))
    .filter((group) => group.items.length > 0)
)

const allVisibleItems = computed(() => visibleGroups.value.flatMap((g) => g.items))

const mobilePrimaryTabs = computed(() => {
  const preferredNames =
    auth.role === 'super_admin'
      ? ['dashboard', 'schools', 'templates']
      : auth.hasRole(SCHOOL_STAFF)
        ? ['dashboard', 'exams', 'templates', 'students']
        : ['dashboard', 'exams']
  return preferredNames
    .map((n) => allVisibleItems.value.find((i) => i.name === n))
    .filter(Boolean)
})

const roleLabel = computed(() => (auth.role ? t(`roles.${auth.role}`) : ''))
const userInitials = computed(() => {
  const n = auth.user?.name?.[0] || ''
  const s = auth.user?.surname?.[0] || ''
  return (n + s).toUpperCase() || 'OA'
})

function isActive(item) {
  return item.match?.includes(route.name) || route.name === item.name
}

function updateClock() {
  const now = new Date()
  const time = now.toLocaleTimeString('tr-TR', { hour: '2-digit', minute: '2-digit' })
  const date = now.toLocaleDateString('tr-TR', { day: '2-digit', month: '2-digit', year: 'numeric' })
  clockText.value = `${time} · ${date}`
}

async function loadNotifications() {
  try {
    const res = await apiClient.get('/notifications')
    notifications.value = res.data.data || []
    unreadCount.value = res.data.meta?.unread_count || 0
  } catch {
    // Offline or unavailable
  }
}

async function markRead(n) {
  if (n.read_at) return
  try {
    await apiClient.post(`/notifications/${n.id}/read`)
    n.read_at = new Date().toISOString()
    unreadCount.value = Math.max(0, unreadCount.value - 1)
  } catch {
    // ignore
  }
}

async function handleStopImpersonation() {
  try {
    await auth.stopImpersonation()
    ui.notify('Süper Admin oturumuna geri dönüldü.', 'success')
    router.push('/schools')
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Süper Admin oturumuna dönülemedi.', 'error')
  }
}

async function handleSwitchContext(ctx) {
  contextMenuOpen.value = false
  if (Number(ctx.user_id) === Number(auth.user?.id)) return
  try {
    await auth.switchContext(ctx.user_id)
    ui.notify(`${ctx.school_name} (${t(`roles.${ctx.role}`)}) kurumuna geçildi.`, 'success')
    router.push('/')
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Kurum değiştirilemedi.', 'error')
  }
}

async function handleLogout() {
  mobileMoreOpen.value = false
  await auth.logout()
  ui.notify('Oturumunuz güvenle kapatıldı.', 'info')
  router.push({ name: 'login' })
}

onMounted(() => {
  loadNotifications()
  updateClock()
  clockTimer = setInterval(updateClock, 30000)
})

onUnmounted(() => {
  if (clockTimer) clearInterval(clockTimer)
})
</script>

<template>
  <a
    href="#main-content"
    class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-[4px] focus:bg-[#0067c0] focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-white"
  >
    İçeriğe atla
  </a>

  <!-- Windows 11 Desktop Canvas -->
  <div class="bg-app-mesh flex min-h-screen flex-col transition-all duration-200 lg:h-screen lg:p-2.5">
    <!-- WINDOWS APPLICATION WINDOW FRAME -->
    <div class="win-frame flex min-h-screen flex-1 flex-col overflow-hidden transition-all duration-200 lg:min-h-0 lg:rounded-[8px]">
      <!-- WINDOWS TITLE BAR (CHROME) -->
      <header
        class="no-print sticky top-0 z-30 flex h-11 shrink-0 select-none items-center justify-between border-b border-black/[0.07] bg-[#f3f3f3]/95 px-2 backdrop-blur-xl dark:border-white/[0.07] dark:bg-[#202020]/95 lg:static lg:h-10"
      >
        <!-- Left: Nav Toggle, App Icon & Window Title -->
        <div class="flex min-w-0 items-center gap-1">
          <button
            type="button"
            class="hidden h-7 w-8 items-center justify-center rounded-[4px] text-[#444] transition hover:bg-black/[0.05] active:bg-black/[0.09] dark:text-[#d0d0d0] dark:hover:bg-white/[0.07] lg:flex"
            :title="ui.sidebarCollapsed ? 'Gezinti Bölmesini Genişlet' : 'Gezinti Bölmesini Daralt'"
            @click="ui.toggleSidebarCollapsed"
          >
            <Menu class="h-4 w-4" />
          </button>

          <!-- Window Icon & Document Title -->
          <RouterLink to="/" class="ml-1 flex min-w-0 items-center gap-2">
            <div class="flex h-6 w-6 shrink-0 items-center justify-center rounded-[4px] bg-[#0067c0] text-white shadow-sm dark:bg-[#0078d4]">
              <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none">
                <rect x="2.5" y="2.5" width="4.5" height="4.5" rx="0.8" fill="currentColor" />
                <rect x="17" y="2.5" width="4.5" height="4.5" rx="0.8" fill="currentColor" />
                <rect x="2.5" y="17" width="4.5" height="4.5" rx="0.8" fill="currentColor" />
                <rect x="17" y="17" width="4.5" height="4.5" rx="0.8" fill="currentColor" />
                <circle cx="9.5" cy="10" r="1.8" fill="currentColor" opacity="0.6" />
                <circle cx="14.5" cy="10" r="1.8" fill="currentColor" />
                <circle cx="9.5" cy="14.5" r="1.8" fill="currentColor" />
                <circle cx="14.5" cy="14.5" r="1.8" fill="currentColor" opacity="0.6" />
              </svg>
            </div>
            <div class="flex min-w-0 items-center gap-1.5 text-[12px]">
              <span class="font-semibold text-[#1a1a1a] dark:text-[#f3f3f3]">{{ t('app.name') }}</span>
              <span class="text-black/30 dark:text-white/30">—</span>
              <h1 class="truncate font-medium text-[#444] dark:text-[#cccccc]">
                {{ route.meta.title || t('app.name') }}
              </h1>
              <span
                v-if="auth.user?.school?.name"
                class="hidden truncate rounded-[3px] bg-black/[0.05] px-1.5 py-0.5 text-[11px] font-medium text-[#555] dark:bg-white/[0.07] dark:text-[#bdbdbd] xl:inline"
              >
                {{ auth.user.school.name }}
              </span>
            </div>
          </RouterLink>
        </div>

        <!-- Right: Multi-School Switcher & Utility Controls -->
        <div class="flex items-center gap-1">
          <!-- Multi-School Context Switcher (only shown if user has >1 school/role on this phone) -->
          <div v-if="auth.availableContexts.length > 1 && !auth.isImpersonating" class="relative">
            <button
              type="button"
              class="inline-flex h-8 items-center gap-1.5 rounded-[4px] border border-black/[0.1] bg-white px-2.5 text-[11.5px] font-semibold text-[#1a1a1a] transition hover:border-[#0067c0]/60 hover:bg-[#eff6fc] dark:border-white/[0.1] dark:bg-[#2b2b2b] dark:text-[#f3f3f3] dark:hover:border-[#60cdff]/50"
              @click="contextMenuOpen = !contextMenuOpen"
            >
              <Building2 class="h-3.5 w-3.5 text-[#0067c0] dark:text-[#60cdff]" />
              <span class="hidden max-w-[140px] truncate sm:inline">Kurum Değiştir</span>
            </button>
            <Transition name="page-fade">
              <div
                v-if="contextMenuOpen"
                class="win-dialog absolute right-0 mt-1.5 w-72 overflow-hidden"
              >
                <div class="flex items-center justify-between border-b border-black/[0.08] bg-[#f3f3f3] px-3 py-2 text-xs font-semibold dark:border-white/[0.08] dark:bg-[#252525]">
                  <span>Kayıtlı Kurumlarınız</span>
                  <button type="button" class="rounded-[4px] p-0.5 text-slate-500 hover:bg-black/[0.06]" @click="contextMenuOpen = false">
                    <X class="h-3.5 w-3.5" />
                  </button>
                </div>
                <div class="divide-y divide-black/[0.06] dark:divide-white/[0.06]">
                  <button
                    v-for="ctx in auth.availableContexts"
                    :key="ctx.user_id"
                    type="button"
                    :class="[
                      'flex w-full items-center justify-between gap-2 px-3 py-2.5 text-left text-xs transition hover:bg-black/[0.03] dark:hover:bg-white/[0.05]',
                      Number(ctx.user_id) === Number(auth.user?.id) ? 'border-l-[3px] border-l-[#0067c0] bg-[#eff6fc]/70 dark:border-l-[#60cdff] dark:bg-[#0067c0]/20' : '',
                    ]"
                    @click="handleSwitchContext(ctx)"
                  >
                    <div class="min-w-0">
                      <div class="truncate font-semibold text-[#1a1a1a] dark:text-white">{{ ctx.school_name }}</div>
                      <div class="text-[11px] text-[#5c5c5c] dark:text-[#a8a8a8]">{{ t(`roles.${ctx.role}`) }}</div>
                    </div>
                    <span
                      v-if="Number(ctx.user_id) === Number(auth.user?.id)"
                      class="rounded-[3px] bg-[#0067c0] px-1.5 py-0.5 text-[10px] font-semibold text-white"
                    >
                      Aktif
                    </span>
                  </button>
                </div>
              </div>
            </Transition>
          </div>

          <span
            v-if="!offline.isOnline.value"
            class="mr-2 inline-flex items-center gap-1 rounded-[4px] border border-amber-300 bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-800 dark:border-amber-700 dark:bg-amber-950/70 dark:text-amber-200"
          >
            <WifiOff class="h-3 w-3" /> Çevrimdışı
          </span>

          <!-- Notification Bell Flyout -->
          <div class="relative">
            <button
              type="button"
              class="relative flex h-8 w-9 items-center justify-center rounded-[4px] text-[#333] transition hover:bg-black/[0.05] dark:text-[#e0e0e0] dark:hover:bg-white/[0.08]"
              aria-label="Bildirimler"
              @click="notifOpen = !notifOpen"
            >
              <Bell class="h-4 w-4" />
              <span
                v-if="unreadCount > 0"
                class="absolute right-1 top-1 flex h-3.5 min-w-[14px] items-center justify-center rounded-full bg-[#c42b1c] px-1 text-[9px] font-bold text-white"
              >
                {{ unreadCount }}
              </span>
            </button>

            <Transition name="page-fade">
              <div
                v-if="notifOpen"
                class="win-dialog absolute right-1 mt-1.5 w-80 overflow-hidden"
              >
                <div class="flex items-center justify-between border-b border-black/[0.08] bg-[#f3f3f3] px-3.5 py-2.5 text-xs font-semibold dark:border-white/[0.08] dark:bg-[#252525]">
                  <span>Bildirim Merkezi ({{ unreadCount }} yeni)</span>
                  <button type="button" class="rounded-[4px] p-1 text-slate-500 hover:bg-black/[0.06] dark:hover:bg-white/[0.08]" @click="notifOpen = false">
                    <X class="h-3.5 w-3.5" />
                  </button>
                </div>
                <div class="max-h-72 divide-y divide-black/[0.06] overflow-y-auto text-xs dark:divide-white/[0.06]">
                  <div v-if="notifications.length === 0" class="p-6 text-center text-slate-400">
                    Yeni bildiriminiz bulunmuyor.
                  </div>
                  <button
                    v-for="n in notifications"
                    :key="n.id"
                    type="button"
                    :class="[
                      'block w-full px-3.5 py-2.5 text-left transition hover:bg-black/[0.03] dark:hover:bg-white/[0.04]',
                      !n.read_at ? 'border-l-[3px] border-l-[#0067c0] bg-[#eff6fc]/60 dark:border-l-[#60cdff] dark:bg-[#0067c0]/15' : '',
                    ]"
                    @click="markRead(n)"
                  >
                    <div class="font-semibold text-[#1a1a1a] dark:text-[#f3f3f3]">{{ n.title }}</div>
                    <div class="mt-0.5 text-[#5c5c5c] dark:text-[#b0b0b0]">{{ n.body }}</div>
                  </button>
                </div>
              </div>
            </Transition>
          </div>

          <!-- Theme Toggle -->
          <button
            type="button"
            class="flex h-8 w-9 items-center justify-center rounded-[4px] text-[#333] transition hover:bg-black/[0.05] dark:text-amber-300 dark:hover:bg-white/[0.08]"
            :title="ui.darkMode ? t('common.lightMode') : t('common.darkMode')"
            @click="ui.toggleDarkMode"
          >
            <Sun v-if="ui.darkMode" class="h-4 w-4" />
            <Moon v-else class="h-4 w-4" />
          </button>
        </div>
      </header>

      <!-- WINDOW BODY: LEFT NAVIGATIONVIEW + CONTENT PANE -->
      <div class="flex min-h-0 flex-1 overflow-hidden">
        <!-- WINDOWS 11 NAVIGATIONVIEW (LEFT MICA PANE) -->
        <aside
          :class="[
            'no-print hidden shrink-0 flex-col bg-[#f3f3f3] transition-all duration-200 dark:bg-[#202020] lg:flex',
            ui.sidebarCollapsed ? 'w-[56px]' : 'w-[248px]',
          ]"
        >
          <!-- Profile Header Tile (Windows Settings style) -->
          <div class="px-2 pb-2 pt-2.5">
            <div
              :class="[
                'flex items-center rounded-[6px] p-1.5 transition hover:bg-black/[0.04] dark:hover:bg-white/[0.05]',
                ui.sidebarCollapsed ? 'justify-center' : 'gap-2.5',
              ]"
            >
              <div class="relative flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#0067c0] text-[11px] font-bold text-white dark:bg-[#0078d4]">
                {{ userInitials }}
                <span
                  :class="[
                    'absolute -bottom-0.5 -right-0.5 h-2.5 w-2.5 rounded-full border-2 border-[#f3f3f3] dark:border-[#202020]',
                    offline.isOnline.value ? 'bg-emerald-500' : 'bg-amber-500',
                  ]"
                />
              </div>
              <div v-show="!ui.sidebarCollapsed" class="min-w-0 flex-1">
                <div class="truncate text-[13px] font-semibold leading-tight text-[#1a1a1a] dark:text-[#f3f3f3]">
                  {{ auth.user?.full_name }}
                </div>
                <div class="truncate text-[11px] text-[#5c5c5c] dark:text-[#a8a8a8]">
                  {{ roleLabel }}
                </div>
              </div>
            </div>
          </div>

          <!-- Quick New Exam Action Button -->
          <div v-if="auth.hasRole(STAFF)" class="px-2 pb-2">
            <RouterLink
              to="/exams/new"
              :class="[
                'btn-primary w-full py-1.5 text-[12px]',
                ui.sidebarCollapsed ? 'px-0' : 'px-3',
              ]"
              :title="ui.sidebarCollapsed ? 'Yeni Sınav Oluştur' : undefined"
            >
              <Plus class="h-4 w-4 shrink-0" />
              <span v-show="!ui.sidebarCollapsed">Yeni Sınav</span>
            </RouterLink>
          </div>

          <!-- NavigationView Items -->
          <nav class="flex-1 space-y-3 overflow-y-auto px-1.5 py-1">
            <div v-for="group in visibleGroups" :key="group.id" class="space-y-0.5">
              <div
                v-show="!ui.sidebarCollapsed"
                class="px-3 pb-0.5 pt-1 text-[11px] font-semibold text-[#666666] dark:text-[#9a9a9a]"
              >
                {{ group.label }}
              </div>
              <div
                v-show="ui.sidebarCollapsed"
                class="mx-2 my-1.5 h-px bg-black/[0.08] dark:bg-white/[0.08]"
              />

              <RouterLink
                v-for="item in group.items"
                :key="item.name"
                :to="item.to"
                :title="ui.sidebarCollapsed ? t(item.labelKey) : undefined"
                :class="[
                  'group relative flex h-9 items-center rounded-[5px] text-[13px] transition-colors duration-100',
                  ui.sidebarCollapsed ? 'justify-center px-0' : 'gap-3 px-3',
                  isActive(item)
                    ? 'bg-black/[0.055] font-semibold text-[#1a1a1a] dark:bg-white/[0.075] dark:text-white'
                    : 'font-normal text-[#2b2b2b] hover:bg-black/[0.038] dark:text-[#e0e0e0] dark:hover:bg-white/[0.05]',
                ]"
              >
                <!-- Signature WinUI 3 Left Vertical Accent Pill -->
                <span
                  v-if="isActive(item)"
                  class="absolute left-0 top-2 bottom-2 w-[3px] rounded-full bg-[#0067c0] dark:bg-[#60cdff]"
                />
                <component
                  :is="item.icon"
                  :class="[
                    'h-[16px] w-[16px] shrink-0',
                    isActive(item)
                      ? 'text-[#0067c0] dark:text-[#60cdff]'
                      : 'text-[#5c5c5c] group-hover:text-[#1a1a1a] dark:text-[#aaaaaa] dark:group-hover:text-white',
                  ]"
                />
                <span v-show="!ui.sidebarCollapsed" class="truncate">{{ t(item.labelKey) }}</span>
              </RouterLink>
            </div>
          </nav>

          <!-- Bottom Actions: Theme Switch & Sign Out -->
          <div class="space-y-1 border-t border-black/[0.07] p-2 dark:border-white/[0.07]">
            <button
              type="button"
              :class="[
                'flex h-8 w-full items-center rounded-[5px] text-[12px] text-[#333] transition hover:bg-black/[0.045] dark:text-[#e0e0e0] dark:hover:bg-white/[0.06]',
                ui.sidebarCollapsed ? 'justify-center' : 'justify-between px-2.5',
              ]"
              :title="ui.darkMode ? t('common.lightMode') : t('common.darkMode')"
              @click="ui.toggleDarkMode"
            >
              <span class="flex items-center gap-2">
                <Sun v-if="ui.darkMode" class="h-3.5 w-3.5 text-amber-400" />
                <Moon v-else class="h-3.5 w-3.5 text-[#0067c0]" />
                <span v-show="!ui.sidebarCollapsed">{{ ui.darkMode ? 'Koyu Mod' : 'Açık Mod' }}</span>
              </span>
              <span
                v-show="!ui.sidebarCollapsed"
                :class="[
                  'inline-flex h-4 w-7 items-center rounded-full border p-0.5 transition',
                  ui.darkMode
                    ? 'justify-end border-[#60cdff] bg-[#0078d4]'
                    : 'justify-start border-black/30 bg-white',
                ]"
              >
                <span :class="['h-2.5 w-2.5 rounded-full', ui.darkMode ? 'bg-white' : 'bg-[#5c5c5c]']" />
              </span>
            </button>

            <button
              type="button"
              :class="[
                'flex h-8 w-full items-center rounded-[5px] text-[12px] text-[#333] transition hover:bg-[#fde7e9] hover:text-[#c42b1c] dark:text-[#d6d6d6] dark:hover:bg-[#442726] dark:hover:text-[#ff99a4]',
                ui.sidebarCollapsed ? 'justify-center' : 'gap-2 px-2.5',
              ]"
              :title="t('auth.logout')"
              @click="handleLogout"
            >
              <LogOut class="h-3.5 w-3.5 shrink-0" />
              <span v-show="!ui.sidebarCollapsed">{{ t('auth.logout') }}</span>
            </button>
          </div>
        </aside>

        <!-- MAIN WORKSPACE CONTENT PANE (WinUI 3 Rounded Top-Left Layer) -->
        <div
          class="flex min-w-0 flex-1 flex-col overflow-y-auto bg-[#f9f9f9] dark:bg-[#272727] lg:rounded-tl-[8px] lg:border-l lg:border-t lg:border-black/[0.07] dark:lg:border-white/[0.07]"
        >
          <!-- Super Admin Impersonation Windows InfoBar -->
          <div
            v-if="auth.isImpersonating"
            class="no-print mx-3 mt-3 flex flex-wrap items-center justify-between gap-2 rounded-[6px] border border-[#e6c200]/60 bg-[#fff4ce] px-3.5 py-2 text-xs text-[#3b2f00] dark:border-[#fce100]/30 dark:bg-[#433519] dark:text-[#fff4ce] lg:mx-5"
          >
            <div class="flex items-center gap-2">
              <ShieldAlert class="h-4 w-4 shrink-0 text-[#9d5d00] dark:text-[#fce100]" />
              <span>
                <strong>Süper Admin ({{ auth.user?.impersonator_name }})</strong> olarak
                <strong>{{ auth.user?.school?.name }}</strong> müdürü (<strong>{{ auth.user?.full_name }}</strong>) hesabıyla işlem yapıyorsunuz.
                <span class="hidden opacity-85 sm:inline">Okul müdürünün eş zamanlı oturumu etkilenmez.</span>
              </span>
            </div>
            <button
              type="button"
              class="btn-secondary py-1 text-xs"
              :disabled="auth.loading"
              @click="handleStopImpersonation"
            >
              <CornerUpLeft class="h-3.5 w-3.5" />
              <span>Süper Admin Paneline Dön</span>
            </button>
          </div>

          <!-- Persistent Sticky Exam Lifecycle Command Bar -->
          <ExamStepBar v-if="activeExamId && auth.hasRole(STAFF)" :exam-id="activeExamId" />

          <!-- Active View Content -->
          <main
            id="main-content"
            tabindex="-1"
            class="flex-1 px-3 pb-24 pt-4 focus:outline-none sm:px-4 lg:px-6 lg:pb-6 lg:pt-5"
          >
            <RouterView v-slot="{ Component, route: currentRoute }">
              <Transition name="page-fade" mode="out-in">
                <component :is="Component" :key="currentRoute.fullPath" />
              </Transition>
            </RouterView>
          </main>
        </div>
      </div>

      <!-- WINDOWS DESKTOP STATUS BAR (BOTTOM CHROME) -->
      <footer
        class="no-print hidden h-7 shrink-0 select-none items-center justify-between border-t border-black/[0.07] bg-[#f3f3f3] px-3 text-[11px] text-[#5c5c5c] dark:border-white/[0.07] dark:bg-[#202020] dark:text-[#a8a8a8] lg:flex"
      >
        <div class="flex items-center gap-3">
          <span class="inline-flex items-center gap-1.5">
            <span :class="['h-2 w-2 rounded-full', offline.isOnline.value ? 'bg-emerald-500' : 'bg-amber-500']" />
            <span>{{ offline.isOnline.value ? 'Sunucu Bağlı' : 'Çevrimdışı Mod' }}</span>
          </span>
          <span class="text-black/20 dark:text-white/20">|</span>
          <span>{{ auth.user?.school?.name || 'OptikAnaliz Platform Yönetimi' }}</span>
          <span class="text-black/20 dark:text-white/20">|</span>
          <span>{{ roleLabel }}</span>
        </div>
        <div class="flex items-center gap-3">
          <span>{{ route.meta.title || 'Genel Bakış' }}</span>
          <span class="text-black/20 dark:text-white/20">|</span>
          <span class="font-mono text-[10.5px]">{{ clockText }}</span>
        </div>
      </footer>
    </div>

    <!-- MOBILE FLUENT BOTTOM NAVIGATION BAR (< lg) -->
    <nav
      aria-label="Mobil Alt Menü"
      class="no-print fixed inset-x-0 bottom-0 z-40 border-t border-black/[0.1] bg-[#f3f3f3]/95 px-2 py-1 shadow-nav-float backdrop-blur-xl dark:border-white/[0.1] dark:bg-[#202020]/95 lg:hidden"
      style="padding-bottom: max(0.35rem, env(safe-area-inset-bottom))"
    >
      <div class="grid items-center gap-1" :class="mobilePrimaryTabs.length < 4 ? 'grid-cols-3' : 'grid-cols-5'">
        <RouterLink
          v-for="tab in mobilePrimaryTabs"
          :key="tab.name"
          :to="tab.to"
          :class="[
            'group relative flex flex-col items-center justify-center gap-0.5 rounded-[5px] py-1.5 text-[10px] font-semibold transition',
            isActive(tab)
              ? 'bg-black/[0.05] text-[#0067c0] dark:bg-white/[0.08] dark:text-[#60cdff]'
              : 'text-[#5c5c5c] hover:bg-black/[0.03] dark:text-[#b0b0b0] dark:hover:bg-white/[0.05]',
          ]"
          @click="mobileMoreOpen = false"
        >
          <span
            v-if="isActive(tab)"
            class="absolute inset-x-4 top-0 h-[3px] rounded-b-full bg-[#0067c0] dark:bg-[#60cdff]"
          />
          <component :is="tab.icon" class="h-[18px] w-[18px]" />
          <span class="truncate">{{ tab.short }}</span>
        </RouterLink>

        <!-- "Başlat / Menü" Flyout Trigger -->
        <button
          type="button"
          :class="[
            'group relative flex flex-col items-center justify-center gap-0.5 rounded-[5px] py-1.5 text-[10px] font-semibold transition',
            mobileMoreOpen
              ? 'bg-[#0067c0] text-white dark:bg-[#0078d4]'
              : 'text-[#5c5c5c] hover:bg-black/[0.03] dark:text-[#b0b0b0] dark:hover:bg-white/[0.05]',
          ]"
          @click="mobileMoreOpen = !mobileMoreOpen"
        >
          <X v-if="mobileMoreOpen" class="h-[18px] w-[18px]" />
          <LayoutGrid v-else class="h-[18px] w-[18px]" />
          <span>Menü</span>
        </button>
      </div>
    </nav>

    <!-- MOBILE WINDOWS START-STYLE MENU SHEET -->
    <Transition name="fade-backdrop">
      <div
        v-if="mobileMoreOpen"
        class="no-print fixed inset-0 z-40 bg-black/45 backdrop-blur-xs lg:hidden"
        @click="mobileMoreOpen = false"
      />
    </Transition>

    <Transition name="sheet-up">
      <div
        v-if="mobileMoreOpen"
        class="no-print fixed inset-x-2 bottom-16 z-50 max-h-[78vh] overflow-y-auto rounded-[8px] border border-black/[0.12] bg-[#f3f3f3]/98 p-4 shadow-win-dialog backdrop-blur-2xl dark:border-white/[0.12] dark:bg-[#242424]/98 lg:hidden"
      >
        <div class="mb-3 flex items-center justify-between rounded-[6px] border border-black/[0.07] bg-white p-3 dark:border-white/[0.08] dark:bg-[#2d2d2d]">
          <div class="flex items-center gap-2.5">
            <div class="flex h-9 w-9 items-center justify-center rounded-full bg-[#0067c0] text-xs font-bold text-white">
              {{ userInitials }}
            </div>
            <div>
              <div class="text-sm font-semibold text-[#1a1a1a] dark:text-white">{{ auth.user?.full_name }}</div>
              <div class="text-xs text-[#5c5c5c] dark:text-[#a8a8a8]">
                {{ roleLabel }} · {{ auth.user?.school?.name || 'Sistem' }}
              </div>
            </div>
          </div>
          <button
            type="button"
            class="btn-secondary py-1.5 text-xs text-[#c42b1c]"
            @click="handleLogout"
          >
            Çıkış
          </button>
        </div>

        <RouterLink
          v-if="auth.hasRole(STAFF)"
          to="/exams/new"
          class="btn-primary mb-3 w-full py-2.5"
          @click="mobileMoreOpen = false"
        >
          <Sparkles class="h-4 w-4" /> Yeni Sınav Sihirbazı
        </RouterLink>

        <div class="grid grid-cols-3 gap-2">
          <RouterLink
            v-for="item in allVisibleItems"
            :key="item.name"
            :to="item.to"
            :class="[
              'flex flex-col items-center gap-1.5 rounded-[6px] border p-3 text-center text-xs font-medium transition',
              isActive(item)
                ? 'border-[#0067c0] bg-[#eff6fc] text-[#0067c0] dark:border-[#60cdff] dark:bg-[#0067c0]/20 dark:text-[#60cdff]'
                : 'border-black/[0.08] bg-white text-[#1a1a1a] dark:border-white/[0.08] dark:bg-[#2d2d2d] dark:text-[#f3f3f3]',
            ]"
            @click="mobileMoreOpen = false"
          >
            <component :is="item.icon" class="h-5 w-5" />
            <span class="leading-tight">{{ item.short }}</span>
          </RouterLink>
        </div>
      </div>
    </Transition>
  </div>
</template>
