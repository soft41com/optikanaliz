<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { examsApi } from '@/api/exams'
import { managementApi } from '@/api/management'
import { omrApi } from '@/api/omr'
import { useUiStore } from '@/stores/ui'
import {
  CheckCircle2,
  AlertTriangle,
  Save,
  ZoomIn,
  ZoomOut,
  Keyboard,
  Trash2,
  Filter,
  BarChart3,
  ArrowRight,
  FileText,
} from 'lucide-vue-next'

const route = useRoute()
const router = useRouter()
const ui = useUiStore()
const examId = Number(route.params.id)

const exam = ref(null)
const templateDef = ref(null)
const results = ref([])
const students = ref([])
const onlyIssues = ref(false)
const loading = ref(true)
const saving = ref(false)

const activeIndex = ref(0)
const activeQNo = ref(null)
const answerFilter = ref('all') // 'all' | 'marked' | 'blank' | 'issues'
const subjectFilter = ref('all')
const zoom = ref(1)
const imageUrl = ref('')
const studentSearch = ref('')

const activeResult = computed(() => results.value[activeIndex.value] || null)

const optionChoices = computed(() => {
  const ansField = (templateDef.value?.fields || []).find((f) => f.type === 'answers')
  if (Array.isArray(ansField?.options) && ansField.options.length >= 2) {
    return ansField.options
  }
  return ['A', 'B', 'C', 'D', 'E']
})

const filteredStudents = computed(() => {
  const q = studentSearch.value.trim().toLowerCase()
  if (!q) return students.value.slice(0, 50)
  return students.value
    .filter(
      (s) =>
        s.student_no.toLowerCase().includes(q) ||
        `${s.name} ${s.surname}`.toLowerCase().includes(q)
    )
    .slice(0, 50)
})

function parseMarkedOptions(ans) {
  const raw = ans?.marked_option
  if (!raw || typeof raw !== 'string') return []
  return raw
    .split(',')
    .map((s) => s.trim().toUpperCase())
    .filter(Boolean)
}

function isOptionSelected(ans, opt) {
  return parseMarkedOptions(ans).includes(opt)
}

function getOptionBtnClass(ans, opt) {
  const selected = isOptionSelected(ans, opt)
  if (!selected) {
    return 'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700'
  }
  if (ans.state === 'MULTI') {
    return 'bg-rose-600 text-white shadow-sm ring-1 ring-rose-400'
  }
  if (ans.state === 'UNCERTAIN') {
    return 'bg-amber-500 text-white shadow-sm ring-1 ring-amber-300'
  }
  return 'bg-brand-600 text-white shadow-sm'
}

/**
 * Ensures every question (1..exam.question_count) exists in the active result's answers list,
 * preserving per-subject 1-based numbering even if any row was missing.
 */
function normalizeResultAnswers(resList, examObj) {
  const qCount = Number(examObj?.question_count || 0)
  const sections = Array.isArray(examObj?.sections) ? examObj.sections : []
  const resolveSection = (qNo) => {
    for (const sec of sections) {
      const from = Number(sec.from_q)
      const to = Number(sec.to_q)
      if (qNo >= from && qNo <= to) {
        return {
          subject_name: sec.subject_name || 'Genel',
          section_q_no: qNo - from + 1,
        }
      }
    }
    return { subject_name: 'Genel', section_q_no: qNo }
  }

  return resList.map((r) => {
    const byQ = new Map()
    for (const a of r.answers || []) {
      const qNo = Number(a.q_no)
      const fallback = resolveSection(qNo)
      byQ.set(qNo, {
        ...a,
        q_no: qNo,
        state: String(a.state || (a.marked_option ? 'MARKED' : 'BLANK')).toUpperCase(),
        section_q_no: a.section_q_no ?? fallback.section_q_no,
        subject_name: a.subject_name || fallback.subject_name,
      })
    }
    const fullAnswers = []
    const total = Math.max(qCount, byQ.size)
    for (let q = 1; q <= total; q++) {
      if (byQ.has(q)) {
        fullAnswers.push(byQ.get(q))
      } else {
        const sec = resolveSection(q)
        fullAnswers.push({
          q_no: q,
          section_q_no: sec.section_q_no,
          subject_name: sec.subject_name,
          marked_option: null,
          state: 'BLANK',
          confidence: 0,
        })
      }
    }
    return { ...r, answers: fullAnswers }
  })
}

const answerStats = computed(() => {
  const list = activeResult.value?.answers || []
  let marked = 0
  let blank = 0
  let multi = 0
  let uncertain = 0
  for (const a of list) {
    if (a.state === 'MARKED') marked++
    else if (a.state === 'MULTI') multi++
    else if (a.state === 'UNCERTAIN') uncertain++
    else blank++
  }
  return {
    total: list.length,
    marked,
    blank,
    multi,
    uncertain,
    issues: multi + uncertain,
  }
})

const subjectTabs = computed(() => {
  const list = activeResult.value?.answers || []
  const seen = new Map()
  for (const a of list) {
    const name = a.subject_name || 'Genel'
    if (!seen.has(name)) {
      seen.set(name, { name, total: 0, marked: 0, issues: 0 })
    }
    const entry = seen.get(name)
    entry.total++
    if (a.state === 'MARKED') entry.marked++
    if (a.state === 'MULTI' || a.state === 'UNCERTAIN') entry.issues++
  }
  return Array.from(seen.values())
})

const visibleAnswers = computed(() => {
  const list = activeResult.value?.answers || []
  return list.filter((a) => {
    if (subjectFilter.value !== 'all' && (a.subject_name || 'Genel') !== subjectFilter.value) {
      return false
    }
    if (answerFilter.value === 'marked') return a.state === 'MARKED'
    if (answerFilter.value === 'blank') return a.state === 'BLANK'
    if (answerFilter.value === 'issues') return a.state === 'MULTI' || a.state === 'UNCERTAIN'
    return true
  })
})

const groupedVisibleAnswers = computed(() => {
  const groups = []
  let current = null
  for (const a of visibleAnswers.value) {
    const name = a.subject_name || 'Genel'
    if (!current || current.name !== name) {
      current = { name, items: [] }
      groups.push(current)
    }
    current.items.push(a)
  }
  return groups.map((g) => {
    const mid = Math.ceil(g.items.length / 2)
    return {
      ...g,
      columns: [g.items.slice(0, mid), g.items.slice(mid)].filter((col) => col.length > 0),
    }
  })
})

async function loadResults() {
  loading.value = true
  try {
    const [ex, resList, stRes] = await Promise.all([
      examsApi.getExam(examId),
      omrApi.listResults(examId, onlyIssues.value),
      managementApi.listStudents({ page: 1, per_page: 200 }),
    ])
    exam.value = ex
    if (ex.template_id) {
      try {
        const tpl = await examsApi.getTemplate(ex.template_id)
        templateDef.value = tpl?.definition || tpl || null
      } catch {
        templateDef.value = null
      }
    }
    results.value = normalizeResultAnswers(resList, ex)
    students.value = stRes.data || []
    activeIndex.value = 0
    activeQNo.value = results.value[0]?.answers?.[0]?.q_no ?? null
    subjectFilter.value = 'all'
    answerFilter.value = 'all'
    await loadPreviewImage()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Doğrulama kayıtları yüklenemedi.', 'error')
  } finally {
    loading.value = false
  }
}

async function loadPreviewImage() {
  if (imageUrl.value) {
    URL.revokeObjectURL(imageUrl.value)
    imageUrl.value = ''
  }
  const res = activeResult.value
  if (res?.upload_id && res.upload_mime?.startsWith('image/')) {
    try {
      imageUrl.value = await omrApi.fetchUploadBlobUrl(res.upload_id)
    } catch {
      imageUrl.value = ''
    }
  }
}

watch(activeIndex, () => {
  activeQNo.value = activeResult.value?.answers?.[0]?.q_no ?? null
  subjectFilter.value = 'all'
  answerFilter.value = 'all'
  loadPreviewImage()
})
watch(onlyIssues, loadResults)

function setAnswer(ans, opt) {
  ans.marked_option = opt
  ans.state = opt ? 'MARKED' : 'BLANK'
  ans.confidence = 1.0
}

function toggleOption(ans, opt) {
  if (ans.state === 'MARKED' && ans.marked_option === opt) {
    setAnswer(ans, null)
  } else {
    setAnswer(ans, opt)
  }
}

async function saveAndApprove() {
  const res = activeResult.value
  if (!res) return
  saving.value = true
  try {
    await omrApi.updateResultAnswers(res.id, {
      student_id: res.student_id ? Number(res.student_id) : null,
      booklet_id: res.booklet_id ? Number(res.booklet_id) : null,
      approve: true,
      answers: res.answers.map((a) => ({
        q_no: Number(a.q_no),
        marked_option: a.marked_option,
      })),
    })
    res.needs_review = 0
    res.is_duplicate = 0
    const nextPendingIdx = results.value.findIndex(
      (item, idx) => idx !== activeIndex.value && (Number(item.needs_review) === 1 || Number(item.is_duplicate) === 1)
    )
    if (nextPendingIdx >= 0) {
      ui.notify('Düzeltmeler kaydedildi ve onaylandı. Sıradaki inceleme bekleyen forma geçildi.', 'success')
      activeIndex.value = nextPendingIdx
    } else if (activeIndex.value + 1 < results.value.length && results.value.some((r) => Number(r.needs_review) === 1)) {
      ui.notify('Düzeltmeler kaydedildi ve onaylandı.', 'success')
      activeIndex.value++
    } else {
      ui.notify('Tüm formlar onaylandı! Analiz ekranına yönlendiriliyorsunuz...', 'success')
      router.push(`/exams/${examId}/analysis/classes`)
    }
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Kaydedilemedi.', 'error')
  } finally {
    saving.value = false
  }
}

async function removeResult() {
  const res = activeResult.value
  if (!res) return
  const ok = await ui.confirm({
    title: 'Optik Kaydı Sil',
    message: 'Bu optik okuma kaydını silmek istediğinize emin misiniz?',
    detail: 'Okunan öğrenci cevapları ve puan kaydı sınavdan kalıcı olarak kaldırılır.',
    confirmText: 'Kaydı Sil',
    variant: 'danger',
  })
  if (!ok) return
  try {
    await omrApi.deleteResult(res.id)
    ui.notify('Kayıt silindi.', 'info')
    await loadResults()
  } catch {
    ui.notify('Silme başarısız.', 'error')
  }
}

function handleKeydown(e) {
  if (!activeResult.value) return
  if (['INPUT', 'SELECT', 'TEXTAREA'].includes(e.target?.tagName)) return

  if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
    e.preventDefault()
    saveAndApprove()
    return
  }

  const visList = visibleAnswers.value
  if (!visList.length) return
  let idx = visList.findIndex((a) => a.q_no === activeQNo.value)
  if (idx < 0) idx = 0
  const current = visList[idx]
  if (!current) return

  const key = e.key.toUpperCase()
  const numMap = { '1': 'A', '2': 'B', '3': 'C', '4': 'D', '5': 'E' }
  const allowed = optionChoices.value

  if (allowed.includes(key)) {
    setAnswer(current, key)
    if (idx + 1 < visList.length) activeQNo.value = visList[idx + 1].q_no
  } else if (numMap[key] && allowed.includes(numMap[key])) {
    setAnswer(current, numMap[key])
    if (idx + 1 < visList.length) activeQNo.value = visList[idx + 1].q_no
  } else if (key === '0' || e.key === 'Backspace') {
    e.preventDefault()
    setAnswer(current, null)
  } else if (e.key === 'ArrowDown' || e.key === 'Tab') {
    e.preventDefault()
    const nextIdx = Math.min(visList.length - 1, idx + 1)
    activeQNo.value = visList[nextIdx].q_no
  } else if (e.key === 'ArrowUp') {
    e.preventDefault()
    const prevIdx = Math.max(0, idx - 1)
    activeQNo.value = visList[prevIdx].q_no
  }
}

onMounted(() => {
  loadResults()
  window.addEventListener('keydown', handleKeydown)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleKeydown)
  if (imageUrl.value) URL.revokeObjectURL(imageUrl.value)
})
</script>

<template>
  <div class="space-y-4">
    <div class="card space-y-3 p-4">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-base font-bold text-slate-900 dark:text-white">
              Doğrulama Ekranı · {{ exam?.name }}
            </h2>
            <span
              v-if="exam"
              class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-bold text-slate-700 dark:bg-slate-800 dark:text-slate-200"
            >
              {{ exam.question_count }} Soru
            </span>
            <span
              v-if="templateDef?.id"
              class="rounded-full bg-brand-50 px-2.5 py-0.5 font-mono text-[11px] font-bold uppercase text-brand-700 dark:bg-brand-950/60 dark:text-brand-300"
            >
              {{ templateDef.id }}
            </span>
          </div>
          <div class="mt-0.5 flex items-center gap-2 text-xs text-slate-500">
            <Keyboard class="h-3.5 w-3.5" />
            <span>
              Kısayollar: <strong>{{ optionChoices[0] }}–{{ optionChoices[optionChoices.length - 1] }}</strong> /
              <strong>1–{{ optionChoices.length }}</strong> işaretle · <strong>0</strong> boş · <strong>↑/↓</strong> gezin · <strong>Ctrl+S</strong> onayla
            </span>
          </div>
        </div>
        <div class="flex flex-wrap items-center gap-2.5">
          <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 dark:text-slate-300">
            <input v-model="onlyIssues" type="checkbox" class="rounded text-brand-600" />
            Yalnızca sorunlu formlar
          </label>
          <RouterLink :to="`/exams/${examId}/upload`" class="btn-secondary text-xs">Yeni Form Yükle</RouterLink>
          <RouterLink :to="`/exams/${examId}/analysis/classes`" class="btn-primary text-xs">
            <BarChart3 class="h-4 w-4" />
            <span>Analize Geç</span>
            <ArrowRight class="h-3.5 w-3.5" />
          </RouterLink>
        </div>
      </div>
    </div>

    <div v-if="loading" class="card p-8 text-center text-sm text-slate-400">Yükleniyor...</div>
    <div v-else-if="results.length === 0" class="card flex flex-col items-center gap-3 p-10 text-center text-sm text-slate-500">
      <p>{{ onlyIssues ? 'Doğrulama bekleyen sorunlu form kalmadı!' : 'Bu sınav için henüz okunmuş optik form yok.' }}</p>
      <div class="flex flex-wrap justify-center gap-2">
        <RouterLink v-if="onlyIssues" :to="`/exams/${examId}/analysis/classes`" class="btn-primary text-xs">
          <BarChart3 class="h-4 w-4" /> Analiz Ekranına Geç
        </RouterLink>
        <RouterLink :to="`/exams/${examId}/upload`" class="btn-secondary text-xs">Optik Form Yükle</RouterLink>
      </div>
    </div>

    <div v-else class="grid gap-4 lg:grid-cols-12">
      <!-- Form list -->
      <div class="card max-h-[78vh] overflow-y-auto p-2 lg:col-span-2">
        <button
          v-for="(r, idx) in results"
          :key="r.id"
          type="button"
          :class="[
            'mb-1.5 flex w-full items-center justify-between rounded-lg p-2.5 text-left text-xs transition',
            idx === activeIndex
              ? 'bg-brand-50 ring-1 ring-brand-500 dark:bg-brand-950/60'
              : 'hover:bg-slate-50 dark:hover:bg-slate-800/60',
          ]"
          @click="activeIndex = idx"
        >
          <div class="min-w-0">
            <div class="truncate font-semibold text-slate-900 dark:text-white">
              {{ r.student_name ? `${r.student_name} ${r.student_surname}` : `Eşleşmedi (${r.raw_student_no || '?'})` }}
            </div>
            <div class="text-[11px] text-slate-500">
              No: {{ r.student_no || r.raw_student_no || '—' }} · {{ r.booklet_code || '?' }}
            </div>
          </div>
          <AlertTriangle v-if="Number(r.needs_review) || Number(r.is_duplicate)" class="h-4 w-4 shrink-0 text-amber-500" />
          <CheckCircle2 v-else class="h-4 w-4 shrink-0 text-emerald-500" />
        </button>
      </div>

      <!-- Form Image Viewer -->
      <div class="card flex flex-col overflow-hidden lg:col-span-4">
        <div class="flex items-center justify-between border-b border-slate-200 px-3 py-2 text-xs dark:border-slate-800">
          <span class="font-semibold text-slate-600 dark:text-slate-300">Form Görseli</span>
          <div class="flex items-center gap-1">
            <button type="button" class="rounded p-1 hover:bg-slate-100 dark:hover:bg-slate-800" @click="zoom = Math.max(0.6, zoom - 0.2)">
              <ZoomOut class="h-4 w-4" />
            </button>
            <span class="font-mono">{{ Math.round(zoom * 100) }}%</span>
            <button type="button" class="rounded p-1 hover:bg-slate-100 dark:hover:bg-slate-800" @click="zoom = Math.min(2.5, zoom + 0.2)">
              <ZoomIn class="h-4 w-4" />
            </button>
          </div>
        </div>
        <div class="flex-1 overflow-auto bg-slate-100 p-3 dark:bg-slate-950" style="max-height: 72vh">
          <img
            v-if="imageUrl"
            :src="imageUrl"
            alt="Optik Form"
            :style="{ transform: `scale(${zoom})`, transformOrigin: 'top left' }"
            class="rounded shadow transition-transform"
          />
          <div v-else class="flex h-64 items-center justify-center text-xs text-slate-400">
            Önizleme görseli mevcut değil.
          </div>
        </div>
      </div>

      <!-- All Read Answers & Student Matching -->
      <div v-if="activeResult" class="card flex max-h-[78vh] flex-col overflow-hidden lg:col-span-6">
        <div class="space-y-3 border-b border-slate-200 p-4 dark:border-slate-800">
          <div v-if="Number(activeResult.is_duplicate)" class="rounded-lg bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700 dark:bg-rose-950/60 dark:text-rose-200">
            Dikkat: Bu öğrenci için aynı sınavda mükerrer okuma tespit edildi!
          </div>

          <!-- Summary strip of OMR reading -->
          <div class="flex flex-wrap items-center gap-2 rounded-xl bg-slate-50 px-3 py-2 text-xs dark:bg-slate-900/70">
            <span class="font-semibold text-slate-600 dark:text-slate-300">
              Okunan No: <strong class="font-mono text-slate-900 dark:text-white">{{ activeResult.raw_student_no || '—' }}</strong>
            </span>
            <span class="text-slate-300 dark:text-slate-700">|</span>
            <span class="rounded-full bg-emerald-100 px-2 py-0.5 font-semibold text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">
              İşaretli: {{ answerStats.marked }}
            </span>
            <span class="rounded-full bg-slate-200 px-2 py-0.5 font-semibold text-slate-700 dark:bg-slate-800 dark:text-slate-300">
              Boş: {{ answerStats.blank }}
            </span>
            <span
              v-if="answerStats.issues > 0"
              class="rounded-full bg-rose-100 px-2 py-0.5 font-semibold text-rose-700 dark:bg-rose-950 dark:text-rose-300"
            >
              Çift / Belirsiz: {{ answerStats.issues }}
            </span>
            <span class="ml-auto text-[11px] text-slate-500">
              Toplam {{ answerStats.total }} soru
            </span>
          </div>

          <div class="grid gap-2 sm:grid-cols-2">
            <div>
              <label class="mb-1 block text-[11px] font-semibold text-slate-500">Öğrenci Eşleştir (Ara)</label>
              <input v-model="studentSearch" placeholder="İsim veya no..." class="input-field mb-1.5 py-1 text-xs" />
              <select v-model="activeResult.student_id" class="input-field py-1.5 text-xs">
                <option :value="null">— Eşleşmedi ({{ activeResult.raw_student_no || '?' }}) —</option>
                <option v-for="s in filteredStudents" :key="s.id" :value="s.id">
                  {{ s.student_no }} – {{ s.name }} {{ s.surname }}
                </option>
              </select>
            </div>
            <div>
              <label class="mb-1 block text-[11px] font-semibold text-slate-500">Kitapçık Türü</label>
              <select v-model="activeResult.booklet_id" class="input-field py-1.5 text-xs">
                <option v-for="b in exam.booklets" :key="b.id" :value="b.id">{{ b.code }}</option>
              </select>
            </div>
          </div>

          <!-- Filter pills: ALL answers shown by default -->
          <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
            <div class="flex flex-wrap items-center gap-1.5">
              <Filter class="h-3.5 w-3.5 text-slate-400" />
              <button
                v-for="tab in [
                  { id: 'all', label: `Tümü (${answerStats.total})` },
                  { id: 'marked', label: `İşaretli (${answerStats.marked})` },
                  { id: 'blank', label: `Boş (${answerStats.blank})` },
                  { id: 'issues', label: `Sorunlu (${answerStats.issues})` },
                ]"
                :key="tab.id"
                type="button"
                :class="[
                  'rounded-full px-2.5 py-1 text-[11px] font-semibold transition',
                  answerFilter === tab.id
                    ? 'bg-brand-600 text-white shadow-sm'
                    : 'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-300',
                ]"
                @click="answerFilter = tab.id"
              >
                {{ tab.label }}
              </button>
            </div>

            <div v-if="subjectTabs.length > 1" class="flex flex-wrap gap-1">
              <button
                type="button"
                :class="[
                  'rounded-lg px-2 py-1 text-[11px] font-semibold transition',
                  subjectFilter === 'all'
                    ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900'
                    : 'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-300',
                ]"
                @click="subjectFilter = 'all'"
              >
                Tüm Dersler
              </button>
              <button
                v-for="st in subjectTabs"
                :key="st.name"
                type="button"
                :class="[
                  'rounded-lg px-2 py-1 text-[11px] font-semibold transition',
                  subjectFilter === st.name
                    ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900'
                    : 'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-300',
                ]"
                @click="subjectFilter = st.name"
              >
                {{ st.name }}
              </button>
            </div>
          </div>
        </div>

        <!-- Grouped full answer grid -->
        <div class="flex-1 space-y-4 overflow-y-auto p-3">
          <div v-if="groupedVisibleAnswers.length === 0" class="py-10 text-center text-xs text-slate-400">
            Seçili filtreye uyan soru bulunamadı.
          </div>

          <div v-for="group in groupedVisibleAnswers" :key="group.name" class="space-y-2">
            <div class="sticky top-0 z-10 flex items-center justify-between rounded-lg bg-slate-100/95 px-3 py-1.5 text-xs font-bold text-slate-700 backdrop-blur dark:bg-slate-800/95 dark:text-slate-200">
              <span>{{ group.name }}</span>
              <span class="font-normal text-slate-500 dark:text-slate-400">{{ group.items.length }} soru</span>
            </div>

            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 sm:items-start">
              <div v-for="(colItems, colIdx) in group.columns" :key="colIdx" class="space-y-1.5">
                <div
                  v-for="ans in colItems"
                  :key="ans.q_no"
                  :class="[
                    'flex items-center justify-between gap-2 rounded-lg border px-2.5 py-1.5 text-xs transition',
                    ans.q_no === activeQNo ? 'ring-2 ring-brand-500' : '',
                    ans.state === 'MULTI'
                      ? 'border-rose-300 bg-rose-50/80 dark:border-rose-800 dark:bg-rose-950/50'
                      : ans.state === 'UNCERTAIN'
                        ? 'border-amber-300 bg-amber-50/80 dark:border-amber-800 dark:bg-amber-950/50'
                        : ans.state === 'BLANK'
                          ? 'border-slate-200/80 bg-slate-50/60 dark:border-slate-800 dark:bg-slate-900/40'
                          : 'border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900/80',
                  ]"
                  @click="activeQNo = ans.q_no"
                >
                  <div class="flex min-w-[4.75rem] items-center gap-1.5">
                    <span class="font-mono text-[11px] font-bold text-slate-800 dark:text-slate-200">
                      S{{ ans.section_q_no ?? ans.q_no }}
                    </span>
                    <span
                      v-if="ans.state === 'MULTI'"
                      class="rounded bg-rose-600 px-1.5 py-0.5 text-[10px] font-bold text-white"
                      :title="`Çift işaret: ${ans.marked_option}`"
                    >
                      Çift: {{ ans.marked_option }}
                    </span>
                    <span
                      v-else-if="ans.state === 'UNCERTAIN'"
                      class="rounded bg-amber-500 px-1.5 py-0.5 text-[10px] font-bold text-white"
                    >
                      ?{{ ans.marked_option || '' }}
                    </span>
                    <span
                      v-else-if="ans.state === 'BLANK'"
                      class="rounded bg-slate-200 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-400"
                    >
                      Boş
                    </span>
                    <span
                      v-else
                      class="rounded bg-emerald-100 px-1.5 py-0.5 font-mono text-[10px] font-bold text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300"
                    >
                      {{ ans.marked_option }}
                    </span>
                  </div>

                  <div class="flex gap-1">
                    <button
                      v-for="opt in optionChoices"
                      :key="opt"
                      type="button"
                      :class="[
                        'h-6 w-6 rounded-full text-[11px] font-bold transition',
                        getOptionBtnClass(ans, opt),
                      ]"
                      @click.stop="toggleOption(ans, opt)"
                    >
                      {{ opt }}
                    </button>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 p-3 dark:border-slate-800">
          <div class="flex items-center gap-2">
            <button type="button" class="btn-secondary px-2.5 py-1.5 text-xs text-rose-600" @click="removeResult">
              <Trash2 class="h-4 w-4" /> Sil
            </button>
            <RouterLink
              v-if="activeResult.student_id"
              :to="`/exams/${examId}/analysis/students/${activeResult.student_id}`"
              class="btn-secondary px-2.5 py-1.5 text-xs"
            >
              <FileText class="h-4 w-4" /> Öğrenci Karnesi
            </RouterLink>
          </div>
          <div class="flex items-center gap-2">
            <RouterLink :to="`/exams/${examId}/analysis/classes`" class="btn-secondary text-xs">
              <BarChart3 class="h-4 w-4" /> Analize Geç
            </RouterLink>
            <button type="button" class="btn-primary text-xs" :disabled="saving" @click="saveAndApprove">
              <Save class="h-4 w-4" /> {{ saving ? 'Kaydediliyor...' : 'Kaydet ve Onayla (Ctrl+S)' }}
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
