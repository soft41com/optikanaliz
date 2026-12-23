import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

const LoginView = () => import('@/views/LoginView.vue')
const AppLayout = () => import('@/components/layout/AppLayout.vue')
const DashboardView = () => import('@/views/DashboardView.vue')
const ExamsView = () => import('@/views/ExamsView.vue')
const ExamWizardView = () => import('@/views/ExamWizardView.vue')
const ExamInfoView = () => import('@/views/ExamInfoView.vue')
const ExamDetailView = () => import('@/views/ExamDetailView.vue')
const UploadWizardView = () => import('@/views/UploadWizardView.vue')
const ReviewResultsView = () => import('@/views/ReviewResultsView.vue')
const QuestionAnalysisView = () => import('@/views/QuestionAnalysisView.vue')
const ClassAnalysisView = () => import('@/views/ClassAnalysisView.vue')
const StudentAnalysisView = () => import('@/views/StudentAnalysisView.vue')
const TemplatesView = () => import('@/views/TemplatesView.vue')
const SmsCenterView = () => import('@/views/SmsCenterView.vue')
const ReportsView = () => import('@/views/ReportsView.vue')
const SettingsView = () => import('@/views/SettingsView.vue')
const PublicResultView = () => import('@/views/PublicResultView.vue')
const StudentsView = () => import('@/views/StudentsView.vue')
const ClassesSubjectsView = () => import('@/views/ClassesSubjectsView.vue')
const OutcomesView = () => import('@/views/OutcomesView.vue')
const SchoolsView = () => import('@/views/SchoolsView.vue')
const ModulePlaceholderView = () => import('@/views/ModulePlaceholderView.vue')
const ForbiddenView = () => import('@/views/ForbiddenView.vue')

const STAFF_ROLES = ['super_admin', 'school_admin', 'teacher']
const ADMIN_ROLES = ['super_admin', 'school_admin']
const SCHOOL_ADMIN_ROLES = ['school_admin']

const routes = [
  {
    path: '/login',
    name: 'login',
    component: LoginView,
    meta: { guestOnly: true },
  },
  {
    path: '/s/:code',
    name: 'public-result',
    component: PublicResultView,
    meta: { isPublic: true },
  },
  {
    path: '/forbidden',
    name: 'forbidden',
    component: ForbiddenView,
    meta: { requiresAuth: true },
  },
  {
    path: '/',
    component: AppLayout,
    meta: { requiresAuth: true },
    children: [
      {
        path: '',
        name: 'dashboard',
        component: DashboardView,
        meta: { title: 'Kontrol Paneli' },
      },
      {
        path: 'exams',
        name: 'exams',
        component: ExamsView,
        meta: { title: 'Sınavlar' },
      },
      {
        path: 'exams/new',
        name: 'exam-new',
        component: ExamWizardView,
        meta: { title: 'Yeni Sınav Sihirbazı', roles: STAFF_ROLES },
      },
      {
        path: 'exams/:id/info',
        name: 'exam-info',
        component: ExamInfoView,
        meta: { title: 'Sınav Bilgisi ve Ayarları', roles: STAFF_ROLES },
      },
      {
        path: 'exams/:id',
        name: 'exam-detail',
        component: ExamDetailView,
        meta: { title: 'Sınav Detayı ve Cevap Anahtarı', roles: STAFF_ROLES },
      },
      {
        path: 'exams/:id/upload',
        name: 'exam-upload',
        component: UploadWizardView,
        meta: { title: 'Optik Form Yükleme ve Tarama', roles: STAFF_ROLES },
      },
      {
        path: 'exams/:id/review',
        name: 'exam-review',
        component: ReviewResultsView,
        meta: { title: 'Optik Okuma Doğrulama', roles: STAFF_ROLES },
      },
      {
        path: 'exams/:id/analysis/questions',
        name: 'exam-analysis-questions',
        component: QuestionAnalysisView,
        meta: { title: 'Soru Bazlı Analiz', roles: STAFF_ROLES },
      },
      {
        path: 'exams/:id/analysis/classes',
        name: 'exam-analysis-classes',
        component: ClassAnalysisView,
        meta: { title: 'Sınıf & Kalite Analizi', roles: STAFF_ROLES },
      },
      {
        path: 'exams/:id/analysis/students/:studentId',
        name: 'exam-analysis-student',
        component: StudentAnalysisView,
        meta: { title: 'Öğrenci Sınav Karnesi' },
      },
      {
        path: 'templates',
        name: 'templates',
        component: TemplatesView,
        meta: { title: 'Form Şablonları', roles: STAFF_ROLES },
      },
      {
        path: 'students',
        name: 'students',
        component: StudentsView,
        meta: { title: 'Öğrenciler', roles: STAFF_ROLES },
      },
      {
        path: 'classes',
        name: 'classes',
        component: ClassesSubjectsView,
        meta: { title: 'Sınıflar, Dersler, Öğretmen ve Veliler', roles: SCHOOL_ADMIN_ROLES },
      },
      {
        path: 'outcomes',
        name: 'outcomes',
        component: OutcomesView,
        meta: { title: 'Kazanımlar', roles: STAFF_ROLES },
      },
      {
        path: 'exams/:id/share',
        name: 'exam-share',
        component: SmsCenterView,
        meta: { title: 'Sınav Paylaşımı ve SMS', roles: STAFF_ROLES },
      },
      {
        path: 'sms',
        name: 'sms',
        component: SmsCenterView,
        meta: { title: 'SMS ve Paylaşım', roles: SCHOOL_ADMIN_ROLES },
      },
      {
        path: 'reports',
        name: 'reports',
        component: ReportsView,
        meta: { title: 'Raporlar ve Dışa Aktarma', roles: STAFF_ROLES },
      },
      {
        path: 'schools',
        name: 'schools',
        component: SchoolsView,
        meta: { title: 'Okullar', roles: ['super_admin'] },
      },
      {
        path: 'settings',
        name: 'settings',
        component: SettingsView,
        meta: { title: 'Ayarlar ve KVKK', roles: SCHOOL_ADMIN_ROLES },
      },
    ],
  },
  {
    path: '/:pathMatch(.*)*',
    redirect: '/',
  },
]

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes,
})

router.beforeEach(async (to) => {
  const auth = useAuthStore()
  if (!auth.initialized) {
    await auth.initSession()
  }

  if (to.meta.guestOnly && auth.isAuthenticated) {
    return { name: 'dashboard' }
  }

  if (to.matched.some((r) => r.meta.requiresAuth) && !auth.isAuthenticated) {
    return { name: 'login', query: { redirect: to.fullPath } }
  }

  const requiredRoles = to.meta.roles
  if (requiredRoles && !auth.hasRole(requiredRoles)) {
    return { name: 'forbidden' }
  }

  return true
})

router.onError((err, to) => {
  const msg = String(err?.message || '')
  const isStaleChunk =
    msg.includes('Failed to fetch dynamically imported module') ||
    msg.includes('Importing a module script failed') ||
    msg.includes('Outdated Optimize Dep')
  if (isStaleChunk && to?.fullPath && typeof window !== 'undefined') {
    const key = `vite_reload_${to.fullPath}`
    if (!sessionStorage.getItem(key)) {
      sessionStorage.setItem(key, '1')
      window.location.assign(router.resolve(to.fullPath).href)
      return
    }
    sessionStorage.removeItem(key)
  }
})

export default router
