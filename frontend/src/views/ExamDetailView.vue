<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { examsApi } from '@/api/exams'
import { managementApi } from '@/api/management'
import { useUiStore } from '@/stores/ui'
import { Save, Upload, Download, Ban, CheckCircle2, ClipboardPaste } from 'lucide-vue-next'

const route = useRoute()
const ui = useUiStore()

const examId = Number(route.params.id)
const exam = ref(null)
const outcomes = ref([])
const loading = ref(true)
const saving = ref(false)
const activeBooklet = ref('A')
const activeSubject = ref('ALL')
const bulkString = ref('')
const editableQuestions = ref([])

const options = ['A', 'B', 'C', 'D', 'E']

const subjectTabs = computed(() => {
  const names = []
  for (const q of editableQuestions.value) {
    const nm = q.subject_name || 'Genel'
    if (!names.includes(nm)) names.push(nm)
  }
  return names
})

const visibleQuestions = computed(() => {
  if (activeSubject.value === 'ALL') return editableQuestions.value
  return editableQuestions.value.filter((q) => (q.subject_name || 'Genel') === activeSubject.value)
})

const STANDARD_EXAM_TYPES = new Set(['LGS', 'TYT', 'AYT', 'KPSS'])

const groupedOutcomes = computed(() => {
  const exType = String(exam.value?.exam_type || '').toUpperCase()
  const filtered = STANDARD_EXAM_TYPES.has(exType)
    ? outcomes.value.filter((o) => o.exam_type === exType)
    : outcomes.value
  const list = filtered.length ? filtered : outcomes.value

  const groups = new Map()
  for (const o of list) {
    const label = STANDARD_EXAM_TYPES.has(exType)
      ? o.subject_name
      : `${o.exam_type} · ${o.subject_name}`
    if (!groups.has(label)) groups.set(label, [])
    groups.get(label).push(o)
  }
  return Array.from(groups.entries()).map(([label, items]) => ({ label, items }))
})

const isBaseBooklet = computed(() => {
  const b = exam.value?.booklets?.find((x) => x.code === activeBooklet.value)
  return Boolean(Number(b?.is_base))
})

function syncEditableQuestions() {
  if (!exam.value) return
  editableQuestions.value = exam.value.questions
    .filter((q) => q.booklet_code === activeBooklet.value)
    .map((q) => ({
      q_no: Number(q.q_no),
      section_q_no: Number(q.section_q_no ?? q.q_no),
      base_q_no: Number(q.base_q_no),
      correct_option: q.correct_option || '',
      subject_id: q.subject_id || '',
      subject_name: q.subject_name || 'Genel',
      outcome_id: q.outcome_id || '',
      points: Number(q.points || 1),
      is_cancelled: Boolean(Number(q.is_cancelled)),
      accepted_options: Array.isArray(q.accepted_options) ? [...q.accepted_options] : [],
    }))
}

async function loadAll() {
  loading.value = true
  try {
    const [ex, ocs] = await Promise.all([
      examsApi.getExam(examId),
      managementApi.listOutcomes(),
    ])
    exam.value = ex
    outcomes.value = ocs
    if (ex.booklets?.length && !ex.booklets.some((b) => b.code === activeBooklet.value)) {
      activeBooklet.value = ex.booklets[0].code
    }
    syncEditableQuestions()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Sınav detayları yüklenemedi.', 'error')
  } finally {
    loading.value = false
  }
}

function selectBooklet(code) {
  activeBooklet.value = code
  syncEditableQuestions()
}

function applyBulkPaste() {
  const cleaned = bulkString.value.toUpperCase().replace(/[^A-E]/g, '')
  if (!cleaned) {
    ui.notify('Geçerli şık harfi (A-E) bulunamadı.', 'warning')
    return
  }
  const targetList = visibleQuestions.value
  for (let i = 0; i < Math.min(cleaned.length, targetList.length); i++) {
    targetList[i].correct_option = cleaned[i]
  }
  const scopeLabel = activeSubject.value === 'ALL' ? 'Tüm sınavda' : `${activeSubject.value} dersinde`
  ui.notify(`${scopeLabel} ${Math.min(cleaned.length, targetList.length)} sorunun cevabı (1'den başlayarak) dolduruldu. Kaydetmeyi unutmayın.`, 'info')
}

async function saveAnswerKey() {
  saving.value = true
  try {
    const payload = {
      booklet: activeBooklet.value,
      questions: editableQuestions.value.map((q) => ({
        q_no: q.q_no,
        base_q_no: Number(q.base_q_no),
        correct_option: q.correct_option || null,
        outcome_id: q.outcome_id ? Number(q.outcome_id) : null,
        points: Number(q.points || 1),
        is_cancelled: q.is_cancelled,
        accepted_options: q.accepted_options,
      })),
    }
    exam.value = await examsApi.updateAnswerKey(examId, payload)
    syncEditableQuestions()
    ui.notify(`${activeBooklet.value} kitapçığı cevap anahtarı kaydedildi.`, 'success')
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Cevap anahtarı kaydedilemedi.', 'error')
  } finally {
    saving.value = false
  }
}

async function handleImportExcel(e) {
  const file = e.target.files?.[0]
  if (!file) return
  try {
    const res = await examsApi.importAnswerKey(examId, activeBooklet.value, file)
    exam.value = res.exam
    syncEditableQuestions()
    ui.notify(`Excel dosyasından ${res.updated} soru içe aktarıldı.`, 'success')
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Cevap anahtarı içe aktarılamadı.', 'error')
  } finally {
    e.target.value = ''
  }
}

async function toggleCancel(q) {
  try {
    const nextState = !q.is_cancelled
    await examsApi.toggleQuestionCancel(examId, q.base_q_no, nextState)
    q.is_cancelled = nextState
    ui.notify(nextState ? `Soru ${q.q_no} iptal edildi.` : `Soru ${q.q_no} iptali kaldırıldı.`, 'info')
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'İşlem başarısız.', 'error')
  }
}

onMounted(loadAll)
</script>

<template>
  <div v-if="loading" class="card p-8 text-center text-sm text-slate-500">Sınav yükleniyor...</div>

  <div v-else-if="exam" class="space-y-5">
    <!-- Header & lifecycle bar -->
    <div class="card p-5">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
          <span class="rounded bg-brand-50 px-2 py-0.5 text-xs font-bold text-brand-700 dark:bg-brand-950/60 dark:text-brand-300">
            {{ exam.exam_type }}
          </span>
          <h2 class="mt-2 text-xl font-bold text-slate-900 dark:text-white">{{ exam.name }}</h2>
          <p class="mt-1 text-xs text-slate-500">
            Tarih: {{ exam.exam_date }} · {{ exam.question_count }} Soru · Yanlış Düşümü: {{ exam.wrong_penalty_ratio }}
          </p>
        </div>
        <button type="button" class="btn-primary" :disabled="saving" @click="saveAnswerKey">
          <Save class="h-4 w-4" />
          <span>{{ saving ? 'Kaydediliyor...' : 'Cevap Anahtarını Kaydet' }}</span>
        </button>
      </div>
    </div>

    <!-- Booklet tabs & bulk paste / excel tools -->
    <div class="card space-y-4 p-5">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2">
          <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">Kitapçık:</span>
          <button
            v-for="b in exam.booklets"
            :key="b.id"
            type="button"
            :class="[
              'rounded-lg px-3.5 py-1.5 text-sm font-bold transition',
              activeBooklet === b.code
                ? 'bg-brand-600 text-white shadow-sm'
                : 'bg-slate-100 text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-300',
            ]"
            @click="selectBooklet(b.code)"
          >
            {{ b.code }} {{ Number(b.is_base) ? '(Baz)' : '' }}
          </button>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <button type="button" class="btn-secondary text-xs" @click="examsApi.downloadAnswerKeyTemplate(examId)">
            <Download class="h-4 w-4" /> Excel Şablonu
          </button>
          <label class="btn-secondary cursor-pointer text-xs">
            <Upload class="h-4 w-4" /> Excel Yükle
            <input type="file" class="hidden" accept=".xlsx,.xls,.csv" @change="handleImportExcel" />
          </label>
        </div>
      </div>

      <!-- Subject section filter pills (each subject starts at 1!) -->
      <div v-if="subjectTabs.length > 1" class="flex flex-wrap items-center gap-1.5">
        <button
          type="button"
          :class="['rounded-xl px-3 py-1.5 text-xs font-bold transition', activeSubject === 'ALL' ? 'bg-brand-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-300']"
          @click="activeSubject = 'ALL'"
        >
          Tüm Dersler ({{ editableQuestions.length }})
        </button>
        <button
          v-for="sub in subjectTabs"
          :key="sub"
          type="button"
          :class="['rounded-xl px-3 py-1.5 text-xs font-bold transition', activeSubject === sub ? 'bg-brand-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-300']"
          @click="activeSubject = sub"
        >
          {{ sub }}
        </button>
      </div>

      <!-- Bulk paste -->
      <div class="flex flex-wrap items-center gap-2 rounded-lg bg-slate-50 p-3 dark:bg-slate-800/60">
        <ClipboardPaste class="h-4 w-4 shrink-0 text-brand-600" />
        <input
          v-model="bulkString"
          :placeholder="activeSubject === 'ALL' ? 'Toplu cevap anahtarı yapıştır (örn: ABCDEABCDE...)' : `${activeSubject} dersi 1. sorudan başlayarak yapıştır (ABCDE...)`"
          class="input-field flex-1 font-mono uppercase"
        />
        <button type="button" class="btn-secondary text-xs" @click="applyBulkPaste">Doldur</button>
      </div>

      <!-- Question table -->
      <div class="overflow-x-auto rounded-lg border border-slate-200 dark:border-slate-700">
        <table class="min-w-full divide-y divide-slate-200 text-left text-xs dark:divide-slate-700">
          <thead class="bg-slate-50 uppercase text-slate-500 dark:bg-slate-800">
            <tr>
              <th class="px-3 py-2.5">Ders</th>
              <th class="px-3 py-2.5">Soru</th>
              <th class="px-3 py-2.5">Doğru Şık</th>
              <th v-if="!isBaseBooklet" class="px-3 py-2.5">Baz Soru (Permütasyon)</th>
              <th class="px-3 py-2.5">MEB Kazanım</th>
              <th class="px-3 py-2.5">Puan</th>
              <th class="px-3 py-2.5 text-right">Durum</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <tr
              v-for="q in visibleQuestions"
              :key="q.q_no"
              :class="q.is_cancelled ? 'bg-rose-50/60 dark:bg-rose-950/20' : ''"
            >
              <td class="px-3 py-2 font-semibold text-slate-600 dark:text-slate-400">{{ q.subject_name || 'Genel' }}</td>
              <td class="px-3 py-2 font-mono font-bold text-slate-900 dark:text-white">{{ q.section_q_no }}</td>
              <td class="px-3 py-2">
                <div class="flex gap-1">
                  <button
                    v-for="opt in options"
                    :key="opt"
                    type="button"
                    :class="[
                      'h-7 w-7 rounded-full border text-xs font-bold transition',
                      q.correct_option === opt
                        ? 'border-brand-600 bg-brand-600 text-white'
                        : 'border-slate-300 text-slate-600 hover:border-brand-400 dark:border-slate-600 dark:text-slate-300',
                    ]"
                    @click="q.correct_option = q.correct_option === opt ? '' : opt"
                  >
                    {{ opt }}
                  </button>
                </div>
              </td>
              <td v-if="!isBaseBooklet" class="px-3 py-2">
                <input v-model.number="q.base_q_no" type="number" min="1" :max="exam.question_count" class="input-field w-20 py-1 text-xs" />
              </td>
              <td class="px-3 py-2">
                <select v-model="q.outcome_id" class="input-field max-w-[260px] py-1 text-xs">
                  <option value="">Kazanım Seçilmedi</option>
                  <optgroup v-for="grp in groupedOutcomes" :key="grp.label" :label="grp.label">
                    <option v-for="o in grp.items" :key="o.id" :value="o.id">
                      {{ o.code }} – {{ o.title }}
                    </option>
                  </optgroup>
                </select>
              </td>
              <td class="px-3 py-2">
                <input v-model.number="q.points" type="number" step="0.5" min="0" class="input-field w-16 py-1 text-xs" />
              </td>
              <td class="px-3 py-2 text-right">
                <button
                  type="button"
                  :class="[
                    'inline-flex items-center gap-1 rounded px-2 py-1 text-[11px] font-semibold',
                    q.is_cancelled
                      ? 'bg-rose-100 text-rose-700 dark:bg-rose-950 dark:text-rose-300'
                      : 'bg-emerald-50 text-emerald-700 hover:bg-rose-50 hover:text-rose-700 dark:bg-emerald-950/40 dark:text-emerald-300',
                  ]"
                  @click="toggleCancel(q)"
                >
                  <Ban v-if="q.is_cancelled" class="h-3 w-3" />
                  <CheckCircle2 v-else class="h-3 w-3" />
                  <span>{{ q.is_cancelled ? 'İptal Edildi' : 'Aktif' }}</span>
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>
