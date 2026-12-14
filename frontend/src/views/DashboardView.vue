<script setup>
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import apiClient from '@/api/client'
import {
  Users,
  BookOpen,
  FileSpreadsheet,
  AlertCircle,
  MessageSquare,
  Building2,
  ShieldCheck,
  Plus,
  ScanLine,
  BarChart3,
  ArrowUpRight,
  Sparkles,
  CheckCircle2,
  Clock,
  Award,
  GraduationCap,
} from 'lucide-vue-next'

const { t } = useI18n()
const auth = useAuthStore()

const loading = ref(true)
const summary = ref(null)
const error = ref('')
const selectedChildId = ref('all')

const isSchoolAdmin = computed(() => auth.role === 'school_admin')
const isTeacher = computed(() => auth.role === 'teacher')
const isStudent = computed(() => auth.role === 'student')
const isParent = computed(() => auth.role === 'parent')
const isSuperAdmin = computed(() => auth.role === 'super_admin')

const statusLabels = {
  draft: { text: 'Taslak', cls: 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' },
  key_ready: { text: 'Anahtar Hazır', cls: 'bg-sky-100 text-sky-700 dark:bg-sky-950 dark:text-sky-300' },
  scanning: { text: 'Okunuyor', cls: 'bg-indigo-100 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300' },
  review: { text: 'Doğrulamada', cls: 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300' },
  published: { text: 'Yayında', cls: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300' },
  archived: { text: 'Arşiv', cls: 'bg-slate-200 text-slate-600 dark:bg-slate-800 dark:text-slate-400' },
}

const kpiCards = computed(() => {
  if (!summary.value) return []
  const sc = summary.value.scope
  if (sc === 'system') {
    return [
      { label: 'Toplam Okul', value: summary.value.stats.schools_count, icon: Building2, bg: 'bg-brand-50 text-brand-600 dark:bg-brand-950/70 dark:text-brand-300', hint: `${summary.value.stats.active_schools_count ?? 0} aktif` },
      { label: 'Yaklaşan / Dolan Lisans', value: (summary.value.stats.expiring_schools_count ?? 0) + (summary.value.stats.expired_schools_count ?? 0), icon: Clock, bg: 'bg-amber-50 text-amber-600 dark:bg-amber-950/70 dark:text-amber-300', hint: 'Takip' },
      { label: 'Toplam Öğrenci', value: summary.value.stats.students_count, icon: Users, bg: 'bg-emerald-50 text-emerald-600 dark:bg-emerald-950/70 dark:text-emerald-300', hint: 'Tüm okullar' },
      { label: 'Toplam Sınav', value: summary.value.stats.exams_count, icon: FileSpreadsheet, bg: 'bg-violet-50 text-violet-600 dark:bg-violet-950/70 dark:text-violet-300', hint: 'Platform' },
    ]
  }
  if (sc === 'student') {
    return [
      { label: 'Katıldığım Sınav', value: summary.value.stats.exams_count, icon: FileSpreadsheet, bg: 'bg-brand-50 text-brand-600 dark:bg-brand-950/70 dark:text-brand-300', hint: 'Toplam' },
      { label: 'Ortalama Puan', value: summary.value.stats.avg_score, icon: Award, bg: 'bg-emerald-50 text-emerald-600 dark:bg-emerald-950/70 dark:text-emerald-300', hint: 'Genel' },
      { label: 'En Yüksek Puan', value: summary.value.stats.best_score, icon: Sparkles, bg: 'bg-amber-50 text-amber-600 dark:bg-amber-950/70 dark:text-amber-300', hint: 'Rekor' },
      { label: 'Ortalama Net', value: summary.value.stats.avg_net, icon: BarChart3, bg: 'bg-violet-50 text-violet-600 dark:bg-violet-950/70 dark:text-violet-300', hint: 'Net' },
    ]
  }
  if (sc === 'parent') {
    return [
      { label: 'Bağlı Öğrenci', value: summary.value.stats.children_count, icon: GraduationCap, bg: 'bg-brand-50 text-brand-600 dark:bg-brand-950/70 dark:text-brand-300', hint: 'Veli Takibi' },
      { label: 'Toplam Sınav Sonucu', value: summary.value.stats.exams_count, icon: FileSpreadsheet, bg: 'bg-emerald-50 text-emerald-600 dark:bg-emerald-950/70 dark:text-emerald-300', hint: 'Detaylı Karne' },
    ]
  }
  if (sc === 'teacher') {
    return [
      { label: 'Okul Sınavları', value: summary.value.stats.exams_count, icon: FileSpreadsheet, bg: 'bg-emerald-50 text-emerald-600 dark:bg-emerald-950/70 dark:text-emerald-300', hint: 'Genel sonuç' },
      { label: 'Atandığım Sınıf', value: summary.value.stats.assigned_classes_count ?? 0, icon: BookOpen, bg: 'bg-violet-50 text-violet-600 dark:bg-violet-950/70 dark:text-violet-300', hint: 'Yetkili şube' },
      { label: 'Atandığım Öğrenci', value: summary.value.stats.assigned_students_count ?? 0, icon: Users, bg: 'bg-brand-50 text-brand-600 dark:bg-brand-950/70 dark:text-brand-300', hint: 'Detaylı erişim' },
      { label: 'Doğrulama Bekleyen', value: summary.value.stats.pending_reviews, icon: AlertCircle, bg: 'bg-amber-50 text-amber-600 dark:bg-amber-950/70 dark:text-amber-300', hint: 'İnceleme' },
    ]
  }
  return [
    { label: t('dashboard.studentsCount'), value: summary.value.stats.students_count, icon: Users, bg: 'bg-brand-50 text-brand-600 dark:bg-brand-950/70 dark:text-brand-300', hint: 'Kayıtlı' },
    { label: t('dashboard.classesCount'), value: summary.value.stats.classes_count, icon: BookOpen, bg: 'bg-violet-50 text-violet-600 dark:bg-violet-950/70 dark:text-violet-300', hint: 'Aktif şube' },
    { label: t('dashboard.examsCount'), value: summary.value.stats.exams_count, icon: FileSpreadsheet, bg: 'bg-emerald-50 text-emerald-600 dark:bg-emerald-950/70 dark:text-emerald-300', hint: 'Bu okul' },
    { label: t('dashboard.pendingReviews'), value: summary.value.stats.pending_reviews, icon: AlertCircle, bg: 'bg-amber-50 text-amber-600 dark:bg-amber-950/70 dark:text-amber-300', hint: 'İnceleme' },
  ]
})

const filteredPortalExams = computed(() => {
  const list = summary.value?.student_exams || []
  if (!isParent.value || selectedChildId.value === 'all') return list
  return list.filter((e) => Number(e.student_id) === Number(selectedChildId.value))
})

function heroSubtitle() {
  if (isSuperAdmin.value) {
    return 'Okulları ekleyin, lisans sürelerini yönetin ve müdür oturumlarını kesintiye uğratmadan okul yönetim paneline geçin.'
  }
  if (isTeacher.value) {
    return 'Okulun genel sınav sonuçlarını inceleyebilir, atandığınız sınıflardaki tüm öğrencilerin detaylı karnelerine ulaşabilirsiniz.'
  }
  if (isStudent.value) {
    return 'Katıldığınız tüm sınavların soru bazlı cevaplarını, ders netlerinizi, kazanım analizlerinizi ve PDF karnelerinizi inceleyin.'
  }
  if (isParent.value) {
    return 'Bağlı tüm öğrencilerinizin sınav sonuçlarını, ders/kazanım analizlerini ve detaylı karnelerini tek ekrandan takip edin.'
  }
  return 'Okulunuzun sınav, optik okuma, öğretmen atama, öğrenci-veli yönetimi ve analiz süreçlerini tek noktadan yönetin.'
}

onMounted(async () => {
  try {
    const { data } = await apiClient.get('/dashboard/summary')
    summary.value = data.data
  } catch (err) {
    error.value = err.response?.data?.error?.message || 'Kontrol paneli verileri yüklenemedi.'
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <div class="space-y-6">
    <!-- Windows Fluent Hero Banner -->
    <div class="animate-fade-up relative overflow-hidden rounded-[8px] border border-[#005a9e]/40 bg-gradient-to-r from-[#005a9e] via-[#0067c0] to-[#0078d4] p-5 text-white shadow-soft sm:p-6">
      <div class="pointer-events-none absolute -right-12 -top-12 h-40 w-40 rounded-full bg-white/10 blur-2xl" />

      <div class="relative flex flex-col justify-between gap-4 lg:flex-row lg:items-center">
        <div>
          <div class="inline-flex flex-wrap items-center gap-1.5 rounded-[4px] border border-white/20 bg-white/10 px-2.5 py-0.5 text-[11.5px] font-medium">
            <ShieldCheck class="h-3.5 w-3.5" />
            <span>{{ t(`roles.${auth.role}`) }}</span>
            <span class="opacity-60">·</span>
            <span>{{ auth.user?.school?.name || 'Tüm Okullar' }}</span>
            <template v-if="summary?.school?.license_expires_at && isSchoolAdmin">
              <span class="opacity-60">·</span>
              <span>Lisans: {{ summary.school.license_expires_at }}</span>
            </template>
          </div>
          <h2 class="mt-2.5 text-xl font-semibold tracking-tight sm:text-2xl">
            {{ t('dashboard.welcome') }}, {{ auth.user?.name }}!
          </h2>
          <p class="mt-1 max-w-xl text-[13px] text-white/85">
            {{ heroSubtitle() }}
          </p>
        </div>

        <!-- Role-Specific Quick Action Buttons -->
        <div v-if="isSuperAdmin" class="flex flex-wrap gap-2">
          <RouterLink
            to="/schools"
            class="inline-flex items-center gap-1.5 rounded-[4px] border border-white/20 bg-white px-3.5 py-2 text-xs font-semibold text-[#005a9e] shadow-sm transition hover:bg-[#f3f8fd]"
          >
            <Building2 class="h-4 w-4" /> Okullar &amp; Lisanslar
          </RouterLink>
        </div>

        <div v-else-if="isSchoolAdmin" class="flex flex-wrap gap-2">
          <RouterLink
            to="/exams/new"
            class="inline-flex items-center gap-1.5 rounded-[4px] border border-white/20 bg-white px-3.5 py-2 text-xs font-semibold text-[#005a9e] shadow-sm transition hover:bg-[#f3f8fd]"
          >
            <Plus class="h-4 w-4" /> Yeni Sınav
          </RouterLink>
          <RouterLink
            to="/templates"
            class="inline-flex items-center gap-1.5 rounded-[4px] border border-white/30 bg-white/10 px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-white/20"
          >
            <ScanLine class="h-4 w-4" /> Form Şablonları
          </RouterLink>
          <RouterLink
            to="/classes"
            class="inline-flex items-center gap-1.5 rounded-[4px] border border-white/30 bg-white/10 px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-white/20"
          >
            <Users class="h-4 w-4" /> Sınıflar &amp; Öğretmenler
          </RouterLink>
        </div>

        <div v-else-if="isTeacher" class="flex flex-wrap gap-2">
          <RouterLink
            to="/exams"
            class="inline-flex items-center gap-1.5 rounded-[4px] border border-white/20 bg-white px-3.5 py-2 text-xs font-semibold text-[#005a9e] shadow-sm transition hover:bg-[#f3f8fd]"
          >
            <BarChart3 class="h-4 w-4" /> Sınav Sonuçları
          </RouterLink>
          <RouterLink
            to="/students"
            class="inline-flex items-center gap-2 rounded-2xl border border-white/25 bg-white/10 px-4 py-2.5 text-xs font-bold text-white backdrop-blur transition hover:-translate-y-0.5 hover:bg-white/20"
          >
            <Users class="h-4 w-4" /> Sınıflarımın Öğrencileri
          </RouterLink>
        </div>

        <div v-else class="flex flex-wrap gap-2.5">
          <RouterLink
            to="/exams"
            class="inline-flex items-center gap-2 rounded-2xl bg-white px-4 py-2.5 text-xs font-bold text-brand-700 shadow-md transition hover:-translate-y-0.5 hover:bg-indigo-50"
          >
            <FileSpreadsheet class="h-4 w-4" /> Tüm Sınav Sonuçlarım
          </RouterLink>
        </div>
      </div>
    </div>

    <!-- Loading Skeletons -->
    <div v-if="loading" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
      <div v-for="i in 4" :key="i" class="card h-32 animate-pulse p-5" />
    </div>

    <div v-else-if="error" class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm font-medium text-rose-700 dark:border-rose-800 dark:bg-rose-950/60 dark:text-rose-200">
      {{ error }}
    </div>

    <template v-else-if="summary">
      <!-- KPI Stat Grid -->
      <div
        :class="[
          'grid gap-4 sm:grid-cols-2',
          kpiCards.length === 2 ? 'lg:grid-cols-2' : kpiCards.length === 4 ? 'lg:grid-cols-4' : 'lg:grid-cols-5',
        ]"
      >
        <div
          v-for="(kpi, idx) in kpiCards"
          :key="kpi.label"
          :class="['card-interactive animate-fade-up p-5', `stagger-${idx + 1}`]"
        >
          <div class="flex items-start justify-between">
            <div :class="['flex h-11 w-11 items-center justify-center rounded-2xl', kpi.bg]">
              <component :is="kpi.icon" class="h-5 w-5" />
            </div>
            <span v-if="kpi.hint" class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-bold text-slate-500 dark:bg-slate-800 dark:text-slate-400">
              {{ kpi.hint }}
            </span>
          </div>
          <div class="mt-4 text-3xl font-extrabold tracking-tight text-slate-900 dark:text-white">
            {{ kpi.value }}
          </div>
          <div class="mt-0.5 text-xs font-semibold text-slate-500 dark:text-slate-400">
            {{ kpi.label }}
          </div>
        </div>
      </div>

      <!-- STUDENT & PARENT PORTAL MAIN SECTION -->
      <div v-if="summary.scope === 'student' || summary.scope === 'parent'" class="space-y-5">
        <!-- Multi-Child Selector for Parents -->
        <div v-if="summary.scope === 'parent'" class="card space-y-3 p-5">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
              <h3 class="text-base font-bold text-slate-900 dark:text-white">Bağlı Öğrencilerim</h3>
              <p class="text-xs text-slate-500">Birden fazla öğrenciniz varsa aşağıdan seçerek sınavlarını filtreleyebilirsiniz.</p>
            </div>
          </div>

          <div v-if="(summary.linked_students || []).length === 0" class="rounded-xl border border-dashed border-slate-200 p-6 text-center text-xs text-slate-500 dark:border-slate-700">
            Henüz hesabınıza bağlı öğrenci bulunmuyor. Okul müdürü ile iletişime geçiniz.
          </div>

          <div v-else class="flex flex-wrap gap-2.5">
            <button
              type="button"
              :class="[
                'rounded-2xl border px-4 py-2.5 text-left text-xs font-bold transition',
                selectedChildId === 'all'
                  ? 'border-brand-500 bg-brand-600 text-white shadow-sm'
                  : 'border-slate-200 bg-slate-50 text-slate-700 hover:border-brand-300 dark:border-slate-700 dark:bg-slate-800/60 dark:text-slate-200',
              ]"
              @click="selectedChildId = 'all'"
            >
              Tüm Öğrencilerim ({{ summary.linked_students.length }})
            </button>
            <button
              v-for="ch in summary.linked_students"
              :key="ch.id"
              type="button"
              :class="[
                'rounded-2xl border px-4 py-2.5 text-left text-xs transition',
                Number(selectedChildId) === Number(ch.id)
                  ? 'border-brand-500 bg-brand-600 text-white shadow-sm'
                  : 'border-slate-200 bg-slate-50 text-slate-700 hover:border-brand-300 dark:border-slate-700 dark:bg-slate-800/60 dark:text-slate-200',
              ]"
              @click="selectedChildId = ch.id"
            >
              <div class="font-bold">{{ ch.full_name || `${ch.name} ${ch.surname}` }}</div>
              <div :class="['text-[11px]', Number(selectedChildId) === Number(ch.id) ? 'text-indigo-100' : 'text-slate-500']">
                {{ ch.class_label }} · No: {{ ch.student_no }} · {{ ch.exams_count || 0 }} sınav
              </div>
            </button>
          </div>
        </div>

        <!-- Detailed Participated Exams List -->
        <div class="card p-5">
          <div class="mb-4 flex items-center justify-between">
            <div>
              <h3 class="text-base font-bold text-slate-900 dark:text-white">
                {{ summary.scope === 'parent' ? 'Öğrencilerimin Sınav Sonuçları' : 'Sınav Sonuçlarım' }}
              </h3>
              <p class="text-xs text-slate-500">Detaylı soru-cevap, ders analizi ve PDF karne için sınava tıklayın.</p>
            </div>
            <RouterLink to="/exams" class="inline-flex items-center gap-1 text-xs font-bold text-brand-600 dark:text-brand-400">
              Tümünü Gör <ArrowUpRight class="h-3.5 w-3.5" />
            </RouterLink>
          </div>

          <div v-if="filteredPortalExams.length === 0" class="rounded-2xl border-2 border-dashed border-slate-200 p-10 text-center text-sm text-slate-500 dark:border-slate-800">
            Henüz yayınlanmış sınav sonucu bulunmuyor.
          </div>

          <div v-else class="space-y-2.5">
            <RouterLink
              v-for="ex in filteredPortalExams"
              :key="`${ex.id}_${ex.student_id}`"
              :to="`/exams/${ex.id}/analysis/students/${ex.student_id}`"
              class="group flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200/80 bg-slate-50/70 p-4 transition hover:-translate-y-0.5 hover:border-brand-300 hover:bg-white hover:shadow-md dark:border-slate-800 dark:bg-slate-800/40 dark:hover:border-brand-700 dark:hover:bg-slate-800"
            >
              <div class="flex items-center gap-3">
                <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 font-mono text-xs font-extrabold text-brand-700 dark:bg-brand-950/80 dark:text-brand-300">
                  {{ ex.exam_type }}
                </div>
                <div>
                  <div class="flex flex-wrap items-center gap-2">
                    <span class="text-sm font-bold text-slate-900 group-hover:text-brand-600 dark:text-white dark:group-hover:text-brand-400">
                      {{ ex.name }}
                    </span>
                    <span
                      v-if="summary.scope === 'parent'"
                      class="rounded-full bg-indigo-100 px-2 py-0.5 text-[11px] font-bold text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300"
                    >
                      {{ ex.student_full_name }} ({{ ex.class_label }})
                    </span>
                  </div>
                  <div class="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-slate-500">
                    <span>{{ ex.exam_date }}</span>
                    <span>·</span>
                    <span class="text-emerald-600 font-semibold">{{ ex.correct_count }}D</span>
                    <span class="text-rose-600 font-semibold">{{ ex.wrong_count }}Y</span>
                    <span>{{ ex.blank_count }}B</span>
                    <span v-if="ex.rank_school">· Okul Sırası: <strong>#{{ ex.rank_school }}</strong></span>
                  </div>
                </div>
              </div>

              <div class="flex items-center gap-3">
                <div class="text-right">
                  <div class="font-mono text-lg font-extrabold text-brand-600 dark:text-brand-400">{{ ex.score }}</div>
                  <div class="text-[11px] font-semibold text-slate-500">{{ ex.net }} net</div>
                </div>
                <span class="rounded-xl bg-brand-50 px-3 py-1.5 text-xs font-bold text-brand-700 group-hover:bg-brand-600 group-hover:text-white dark:bg-brand-950/70 dark:text-brand-300">
                  Detay →
                </span>
              </div>
            </RouterLink>
          </div>
        </div>
      </div>

      <!-- SYSTEM / SCHOOL ADMIN / TEACHER MAIN SPLIT -->
      <div v-else class="grid gap-6 lg:grid-cols-3">
        <div class="card animate-fade-up stagger-3 p-5 lg:col-span-2">
          <div class="mb-4 flex items-center justify-between">
            <div>
              <h3 class="text-base font-bold text-slate-900 dark:text-white">
                {{ summary.scope === 'system' ? 'Okullar ve Lisans Durumu' : t('dashboard.recentExams') }}
              </h3>
              <p class="text-xs text-slate-500">
                {{ summary.scope === 'system' ? 'Lisans yönetimi ve müdür girişi için Okullar sayfasına geçin' : 'Hızlı erişim için bir sınava tıklayın' }}
              </p>
            </div>
            <RouterLink
              :to="summary.scope === 'system' ? '/schools' : '/exams'"
              class="inline-flex items-center gap-1 text-xs font-bold text-brand-600 hover:text-brand-700 dark:text-brand-400"
            >
              {{ summary.scope === 'system' ? 'Okulları Yönet' : 'Tümünü Gör' }} <ArrowUpRight class="h-3.5 w-3.5" />
            </RouterLink>
          </div>

          <!-- Super Admin schools list -->
          <div v-if="summary.scope === 'system'" class="divide-y divide-slate-100 dark:divide-slate-800">
            <div v-for="school in summary.schools" :key="school.id" class="flex flex-wrap items-center justify-between gap-2 py-3.5">
              <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-950 dark:text-brand-300">
                  <Building2 class="h-5 w-5" />
                </div>
                <div>
                  <div class="text-sm font-bold text-slate-900 dark:text-white">{{ school.name }}</div>
                  <div class="text-xs text-slate-500">
                    {{ school.city || '—' }} · Bitiş: <strong>{{ school.license_expires_at || 'Süresiz' }}</strong>
                  </div>
                </div>
              </div>
              <span
                :class="[
                  'rounded-full px-3 py-1 text-xs font-bold',
                  school.license_status === 'active'
                    ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300'
                    : school.license_status === 'expiring_soon'
                      ? 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300'
                      : 'bg-rose-100 text-rose-700 dark:bg-rose-950 dark:text-rose-300',
                ]"
              >
                {{
                  school.license_status === 'active'
                    ? `Aktif (${school.license_days_left ?? '∞'} gün)`
                    : school.license_status === 'expiring_soon'
                      ? `${school.license_days_left} gün kaldı`
                      : 'Süresi Doldu / Pasif'
                }}
              </span>
            </div>
          </div>

          <!-- Empty exams -->
          <div
            v-else-if="summary.recent_exams.length === 0"
            class="rounded-2xl border-2 border-dashed border-slate-200 p-10 text-center dark:border-slate-800"
          >
            <Sparkles class="mx-auto h-8 w-8 text-brand-400" />
            <p class="mt-2 text-sm font-semibold text-slate-600 dark:text-slate-300">
              {{ t('dashboard.noExamsYet') }}
            </p>
            <RouterLink v-if="isSchoolAdmin" to="/exams/new" class="btn-primary mt-4 text-xs">
              <Plus class="h-4 w-4" /> İlk Sınavını Oluştur
            </RouterLink>
          </div>

          <!-- Interactive Recent Exams List -->
          <div v-else class="space-y-2.5">
            <RouterLink
              v-for="exam in summary.recent_exams"
              :key="exam.id"
              :to="isTeacher ? `/exams/${exam.id}/analysis/classes` : `/exams/${exam.id}`"
              class="group flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200/70 bg-slate-50/70 p-3.5 transition-all duration-200 hover:-translate-y-0.5 hover:border-brand-300 hover:bg-white hover:shadow-md dark:border-slate-800 dark:bg-slate-800/40 dark:hover:border-brand-700 dark:hover:bg-slate-800"
            >
              <div class="flex items-center gap-3">
                <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 font-mono text-xs font-extrabold text-brand-700 dark:bg-brand-950/80 dark:text-brand-300">
                  {{ exam.exam_type }}
                </div>
                <div>
                  <div class="text-sm font-bold text-slate-900 transition group-hover:text-brand-600 dark:text-white dark:group-hover:text-brand-400">
                    {{ exam.name }}
                  </div>
                  <div class="mt-0.5 flex items-center gap-2 text-xs text-slate-500">
                    <span class="inline-flex items-center gap-1"><Clock class="h-3 w-3" /> {{ exam.exam_date }}</span>
                    <span>·</span>
                    <span>{{ exam.question_count }} Soru</span>
                  </div>
                </div>
              </div>

              <div class="flex items-center gap-2">
                <span :class="['rounded-full px-2.5 py-1 text-[11px] font-bold', statusLabels[exam.status]?.cls]">
                  {{ statusLabels[exam.status]?.text || exam.status }}
                </span>
                <RouterLink
                  :to="`/exams/${exam.id}/analysis/classes`"
                  class="rounded-xl bg-white p-2 text-slate-500 shadow-sm transition hover:bg-brand-600 hover:text-white dark:bg-slate-900 dark:text-slate-300"
                  title="Analizlere Git"
                  @click.stop
                >
                  <BarChart3 class="h-4 w-4" />
                </RouterLink>
              </div>
            </RouterLink>
          </div>
        </div>

        <!-- Right column: Teacher Assigned Classes OR Alerts -->
        <div class="card animate-fade-up stagger-4 p-5">
          <template v-if="summary.scope === 'teacher'">
            <h3 class="text-base font-bold text-slate-900 dark:text-white">Atandığınız Sınıflar</h3>
            <p class="mt-0.5 text-xs text-slate-500">Bu sınıflardaki tüm öğrencilerin detaylı karnelerini görüntüleyebilirsiniz.</p>

            <div v-if="(summary.assigned_classes || []).length === 0" class="mt-4 rounded-xl border border-dashed border-amber-300 bg-amber-50/70 p-4 text-xs text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
              Henüz bir sınıfa atamanız yapılmamış. Okulun genel sınav sonuçlarını görebilirsiniz; öğrenci detayları için okul müdüründen sınıf ataması talep edin.
            </div>
            <div v-else class="mt-4 space-y-2">
              <RouterLink
                v-for="cls in summary.assigned_classes"
                :key="cls.id"
                to="/students"
                class="flex items-center justify-between rounded-xl border border-slate-200/80 bg-slate-50/80 px-3.5 py-2.5 text-xs transition hover:border-brand-400 dark:border-slate-700 dark:bg-slate-800/60"
              >
                <div>
                  <div class="font-bold text-slate-900 dark:text-white">{{ cls.label }} Şubesi</div>
                  <div class="text-[11px] text-slate-500">{{ cls.subjects }}</div>
                </div>
                <ArrowUpRight class="h-4 w-4 text-brand-500" />
              </RouterLink>
            </div>
          </template>

          <template v-else>
            <h3 class="text-base font-bold text-slate-900 dark:text-white">{{ t('dashboard.alerts') }}</h3>
            <p class="mt-0.5 text-xs text-slate-500">Anlık sistem ve form inceleme durumu</p>

            <div
              v-if="summary.alerts.length === 0"
              class="mt-5 flex flex-col items-center rounded-2xl bg-emerald-50/70 p-6 text-center dark:bg-emerald-950/30"
            >
              <CheckCircle2 class="h-8 w-8 text-emerald-500" />
              <p class="mt-2 text-xs font-semibold text-emerald-800 dark:text-emerald-200">
                {{ t('dashboard.noAlerts') }}
              </p>
            </div>
            <div v-else class="mt-4 space-y-2.5">
              <div
                v-for="(al, i) in summary.alerts"
                :key="i"
                :class="[
                  'flex items-start gap-2.5 rounded-2xl p-3.5 text-xs font-semibold',
                  al.type === 'danger'
                    ? 'bg-rose-50 text-rose-700 dark:bg-rose-950/60 dark:text-rose-200'
                    : 'bg-amber-50 text-amber-800 dark:bg-amber-950/60 dark:text-amber-200',
                ]"
              >
                <AlertCircle class="mt-0.5 h-4 w-4 shrink-0" />
                <span>{{ al.message }}</span>
              </div>
            </div>
          </template>
        </div>
      </div>
    </template>
  </div>
</template>
