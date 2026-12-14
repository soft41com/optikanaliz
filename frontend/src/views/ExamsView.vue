<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { examsApi } from '@/api/exams'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'
import apiClient from '@/api/client'
import { Plus, Search, FileSpreadsheet, ArrowRight, Trash2, BarChart3, Award } from 'lucide-vue-next'

const router = useRouter()
const auth = useAuthStore()
const ui = useUiStore()

const exams = ref([])
const children = ref([])
const selectedChildId = ref('')
const loading = ref(true)
const search = ref('')
const statusFilter = ref('')

const isStudent = computed(() => auth.role === 'student')
const isParent = computed(() => auth.role === 'parent')
const isTeacher = computed(() => auth.role === 'teacher')
const isSchoolAdmin = computed(() => auth.role === 'school_admin')

const statusMeta = {
  draft: { label: 'Taslak', cls: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300' },
  key_ready: { label: 'Anahtar Hazır', cls: 'bg-sky-100 text-sky-700 dark:bg-sky-950 dark:text-sky-300' },
  scanning: { label: 'Okunuyor', cls: 'bg-indigo-100 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300' },
  review: { label: 'Doğrulamada', cls: 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300' },
  published: { label: 'Yayında', cls: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300' },
  archived: { label: 'Arşiv', cls: 'bg-slate-200 text-slate-600 dark:bg-slate-800 dark:text-slate-400' },
}

async function loadExams() {
  loading.value = true
  try {
    const params = {
      q: search.value || undefined,
      status: statusFilter.value || undefined,
    }
    if (isParent.value && selectedChildId.value) {
      params.student_id = selectedChildId.value
    }
    const { data } = await apiClient.get('/exams', { params })
    exams.value = data.data || []
    if (isParent.value && Array.isArray(data.meta?.children)) {
      children.value = data.meta.children
    }
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Sınavlar yüklenemedi.', 'error')
  } finally {
    loading.value = false
  }
}

async function removeExam(exam) {
  const ok = await ui.confirm({
    title: 'Sınavı Sil',
    message: `"${exam.name}" sınavını silmek istediğinize emin misiniz?`,
    detail: 'Sınava ait cevap anahtarları, okunan optik formlar ve tüm analiz sonuçları kalıcı olarak silinir.',
    confirmText: 'Sınavı Sil',
    variant: 'danger',
  })
  if (!ok) return
  try {
    await examsApi.deleteExam(exam.id)
    ui.notify('Sınav silindi.', 'info')
    await loadExams()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Sınav silinemedi.', 'error')
  }
}

watch([statusFilter, selectedChildId], loadExams)
onMounted(loadExams)
</script>

<template>
  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h2 class="text-lg font-bold text-slate-900 dark:text-white">
          {{ isParent ? 'Öğrencilerimin Sınavları' : isStudent ? 'Sınavlarım' : 'Sınavlar' }}
        </h2>
        <p class="text-xs text-slate-500 dark:text-slate-400">
          {{
            isParent
              ? 'Tüm bağlı öğrencilerinizin sınav sonuçlarını ve detaylı karnelerini görüntüleyin'
              : isStudent
                ? 'Katıldığınız tüm sınavların puan, net, sıralama ve soru bazlı karnelerini inceleyin'
                : isTeacher
                  ? 'Okulun genel sınav sonuçlarını ve atandığınız sınıflardaki öğrencilerin detaylarını inceleyin'
                  : 'Sınav oluşturma, cevap anahtarı, optik okuma ve analiz yönetimi'
          }}
        </p>
      </div>
      <RouterLink
        v-if="isSchoolAdmin"
        to="/exams/new"
        class="btn-primary"
      >
        <Plus class="h-4 w-4" />
        <span>Yeni Sınav Oluştur</span>
      </RouterLink>
    </div>

    <!-- Parent Multi-Child Selector Pills -->
    <div v-if="isParent && children.length > 0" class="card flex flex-wrap items-center gap-2 p-3.5">
      <span class="mr-1 text-xs font-bold text-slate-500">Öğrenci Seç:</span>
      <button
        type="button"
        :class="[
          'rounded-xl px-3 py-1.5 text-xs font-bold transition',
          selectedChildId === ''
            ? 'bg-brand-600 text-white shadow-sm'
            : 'bg-slate-100 text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-300',
        ]"
        @click="selectedChildId = ''"
      >
        Tümü ({{ children.length }})
      </button>
      <button
        v-for="ch in children"
        :key="ch.id"
        type="button"
        :class="[
          'rounded-xl px-3 py-1.5 text-xs font-bold transition',
          String(selectedChildId) === String(ch.id)
            ? 'bg-brand-600 text-white shadow-sm'
            : 'bg-slate-100 text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-300',
        ]"
        @click="selectedChildId = String(ch.id)"
      >
        {{ ch.full_name || `${ch.name} ${ch.surname}` }} ({{ ch.class_label }})
      </button>
    </div>

    <div class="card flex flex-wrap gap-3 p-4">
      <div class="relative min-w-[220px] flex-1">
        <Search class="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-slate-400" />
        <input v-model="search" placeholder="Sınav adı ara..." class="input-field pl-9" @keyup.enter="loadExams" />
      </div>
      <select v-if="!isStudent && !isParent" v-model="statusFilter" class="input-field w-auto">
        <option value="">Tüm Durumlar</option>
        <option v-for="(meta, key) in statusMeta" :key="key" :value="key">{{ meta.label }}</option>
      </select>
    </div>

    <div v-if="loading" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
      <div v-for="i in 3" :key="i" class="card h-36 animate-pulse p-5" />
    </div>

    <div v-else-if="exams.length === 0" class="card p-10 text-center">
      <FileSpreadsheet class="mx-auto h-10 w-10 text-slate-300 dark:text-slate-700" />
      <p class="mt-3 text-sm font-medium text-slate-600 dark:text-slate-400">
        {{ isStudent || isParent ? 'Henüz görüntülenecek sınav sonucu bulunmuyor.' : 'Henüz kayıtlı bir sınav yok.' }}
      </p>
      <RouterLink
        v-if="isSchoolAdmin"
        to="/exams/new"
        class="btn-primary mt-4"
      >
        <Plus class="h-4 w-4" /> İlk Sınavı Oluştur
      </RouterLink>
    </div>

    <!-- STUDENT & PARENT EXAM CARDS (Go straight to Detailed Student Report Card!) -->
    <div v-else-if="isStudent || isParent" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
      <div
        v-for="exam in exams"
        :key="`${exam.id}_${exam.student_id}`"
        class="card flex flex-col justify-between p-5 transition hover:border-brand-300 dark:hover:border-brand-700"
      >
        <div>
          <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="rounded bg-brand-50 px-2 py-0.5 text-xs font-bold text-brand-700 dark:bg-brand-950/60 dark:text-brand-300">
              {{ exam.exam_type }}
            </span>
            <span
              v-if="isParent"
              class="rounded-full bg-indigo-100 px-2.5 py-0.5 text-[11px] font-bold text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300"
            >
              {{ exam.student_full_name }} ({{ exam.class_label }})
            </span>
            <span v-else class="text-xs text-slate-400">{{ exam.exam_date }}</span>
          </div>
          <h3 class="mt-3 text-base font-bold text-slate-900 dark:text-white">{{ exam.name }}</h3>
          <p class="mt-0.5 text-xs text-slate-500">{{ exam.exam_date }} · {{ exam.question_count }} Soru</p>

          <div class="mt-4 grid grid-cols-3 gap-2 rounded-xl bg-slate-50 p-2.5 text-center dark:bg-slate-800/60">
            <div>
              <div class="text-[10px] font-semibold text-slate-400">PUAN</div>
              <div class="font-mono text-sm font-extrabold text-brand-600 dark:text-brand-400">{{ exam.score }}</div>
            </div>
            <div>
              <div class="text-[10px] font-semibold text-slate-400">NET</div>
              <div class="font-mono text-sm font-bold text-slate-900 dark:text-white">{{ exam.net }}</div>
            </div>
            <div>
              <div class="text-[10px] font-semibold text-slate-400">SIRA</div>
              <div class="font-mono text-sm font-bold text-emerald-600 dark:text-emerald-400">#{{ exam.rank_school || '—' }}</div>
            </div>
          </div>

          <div class="mt-2.5 flex items-center justify-between text-[11px] font-semibold">
            <span class="text-emerald-600">Doğru: {{ exam.correct_count }}</span>
            <span class="text-rose-600">Yanlış: {{ exam.wrong_count }}</span>
            <span class="text-slate-500">Boş: {{ exam.blank_count }}</span>
          </div>
        </div>

        <div class="mt-4 border-t border-slate-100 pt-3 dark:border-slate-800">
          <RouterLink
            :to="`/exams/${exam.id}/analysis/students/${exam.student_id}`"
            class="btn-primary w-full justify-center text-xs"
          >
            <Award class="h-4 w-4" />
            <span>Detaylı Karneyi Gör</span>
            <ArrowRight class="h-3.5 w-3.5" />
          </RouterLink>
        </div>
      </div>
    </div>

    <!-- SCHOOL ADMIN & TEACHER EXAM CARDS -->
    <div v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
      <div v-for="exam in exams" :key="exam.id" class="card flex flex-col justify-between p-5 transition hover:border-brand-300 dark:hover:border-brand-700">
        <div>
          <div class="flex items-start justify-between gap-2">
            <span class="rounded bg-brand-50 px-2 py-0.5 text-xs font-bold text-brand-700 dark:bg-brand-950/60 dark:text-brand-300">
              {{ exam.exam_type }}
            </span>
            <span :class="['rounded-full px-2.5 py-0.5 text-xs font-semibold', statusMeta[exam.status]?.cls]">
              {{ statusMeta[exam.status]?.label || exam.status }}
            </span>
          </div>
          <h3 class="mt-3 text-base font-bold text-slate-900 dark:text-white">{{ exam.name }}</h3>
          <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
            {{ exam.exam_date }} · {{ exam.question_count }} Soru · {{ exam.result_count || 0 }} Okunan Form
          </p>
        </div>

        <div class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3 dark:border-slate-800">
          <button
            v-if="isSchoolAdmin"
            type="button"
            class="inline-flex items-center gap-1 text-sm font-semibold text-brand-600 hover:text-brand-700 dark:text-brand-400"
            @click="router.push(`/exams/${exam.id}`)"
          >
            <span>Yönet &amp; Anahtar</span>
            <ArrowRight class="h-4 w-4" />
          </button>
          <div v-else class="flex items-center gap-2">
            <RouterLink :to="`/exams/${exam.id}/analysis/classes`" class="btn-primary px-3 py-1.5 text-xs">
              <BarChart3 class="h-3.5 w-3.5" /> Genel Sonuçlar
            </RouterLink>
            <RouterLink :to="`/exams/${exam.id}/analysis/questions`" class="btn-secondary px-2.5 py-1.5 text-xs">
              Soru Analizi
            </RouterLink>
          </div>
          <button
            v-if="isSchoolAdmin"
            type="button"
            class="rounded p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600 dark:hover:bg-rose-950/40"
            @click="removeExam(exam)"
          >
            <Trash2 class="h-4 w-4" />
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
