<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { Radar, Line } from 'vue-chartjs'
import '@/components/charts/ChartSetup'
import { analysisApi } from '@/api/analysis'
import { reportsApi } from '@/api/reports'
import { useUiStore } from '@/stores/ui'
import { Sparkles, Target, Sliders, AlertCircle, CheckCircle2, XCircle, MinusCircle, Download } from 'lucide-vue-next'

const route = useRoute()
const ui = useUiStore()
const examId = Number(route.params.id)
const studentId = Number(route.params.studentId)

const data = ref(null)
const loading = ref(true)

// Net simulator inputs
const simBlanksToCorrect = ref(0)
const simWrongsToBlank = ref(0)

// Target form
const targetScoreInput = ref('')
const savingTarget = ref(false)

const simulatedNet = computed(() => {
  if (!data.value) return 0
  const s = data.value.summary
  const ratio = data.value.exam.wrong_penalty_ratio || 0.25
  const newCorrect = s.correct + simBlanksToCorrect.value
  const newWrong = Math.max(0, s.wrong - simWrongsToBlank.value)
  return Math.round((newCorrect - newWrong * ratio) * 100) / 100
})

const simulatedScore = computed(() => {
  if (!data.value) return 0
  const qCount = Math.max(1, data.value.exam.question_count)
  return Math.min(100, Math.max(0, Math.round((simulatedNet.value / qCount) * 100 * 100) / 100))
})

const radarData = computed(() => {
  if (!data.value?.subjects?.length) return null
  return {
    labels: data.value.subjects.map((s) => s.subject_name),
    datasets: [
      {
        label: 'Öğrenci Neti',
        data: data.value.subjects.map((s) => s.net),
        backgroundColor: 'rgba(37, 99, 235, 0.25)',
        borderColor: '#2563eb',
        borderWidth: 2,
      },
      {
        label: 'Okul Ortalaması',
        data: data.value.subjects.map((s) => s.school_avg_net),
        backgroundColor: 'rgba(148, 163, 184, 0.2)',
        borderColor: '#64748b',
        borderWidth: 2,
      },
    ],
  }
})

const trendData = computed(() => {
  if (!data.value?.trend?.length) return null
  return {
    labels: data.value.trend.map((t) => t.exam_name),
    datasets: [
      {
        label: 'Puan Gelişimi',
        data: data.value.trend.map((t) => t.score),
        borderColor: '#10b981',
        backgroundColor: 'rgba(16, 185, 129, 0.15)',
        fill: true,
        tension: 0.3,
      },
    ],
  }
})

async function loadReport() {
  loading.value = true
  try {
    data.value = await analysisApi.getStudentExam(examId, studentId)
    targetScoreInput.value = data.value.target?.target_score ?? ''
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Öğrenci karnesi yüklenemedi.', 'error')
  } finally {
    loading.value = false
  }
}

async function saveTarget() {
  if (!targetScoreInput.value || !data.value) return
  savingTarget.value = true
  try {
    data.value.target = await analysisApi.saveStudentTarget(studentId, {
      exam_type: data.value.exam.exam_type,
      target_score: Number(targetScoreInput.value),
    })
    ui.notify('Hedef puan kaydedildi.', 'success')
  } catch {
    ui.notify('Hedef kaydedilemedi.', 'error')
  } finally {
    savingTarget.value = false
  }
}

onMounted(loadReport)
</script>

<template>
  <div v-if="loading" class="card p-10 text-center text-sm text-slate-400">Öğrenci karnesi yükleniyor...</div>
  <div v-else-if="data" class="space-y-5">
    <!-- Header -->
    <div class="card flex flex-wrap items-center justify-between gap-4 p-5">
      <div>
        <div class="text-xs font-semibold text-brand-600 dark:text-brand-400">
          {{ data.exam.name }} · {{ data.exam.exam_date }}
        </div>
        <h2 class="mt-1 text-xl font-bold text-slate-900 dark:text-white">
          {{ data.student.full_name }}
        </h2>
        <p class="text-xs text-slate-500">
          No: {{ data.student.student_no }} · Şube: {{ data.student.class_label }} · Kitapçık: {{ data.student.booklet_code || 'A' }}
        </p>
        <button
          type="button"
          class="no-print btn-secondary mt-3 text-xs"
          @click="reportsApi.downloadStudentPdf(examId, studentId)"
        >
          <Download class="h-3.5 w-3.5" /> PDF Karne İndir (QR Kodlu)
        </button>
      </div>
      <div class="grid grid-cols-4 gap-3 text-center">
        <div class="rounded-lg bg-brand-50 px-3 py-2 dark:bg-brand-950/60">
          <div class="text-[11px] text-slate-500">Puan</div>
          <div class="text-lg font-bold text-brand-700 dark:text-brand-300">{{ data.summary.score }}</div>
        </div>
        <div class="rounded-lg bg-slate-50 px-3 py-2 dark:bg-slate-800">
          <div class="text-[11px] text-slate-500">Net</div>
          <div class="text-lg font-bold text-slate-900 dark:text-white">{{ data.summary.net }}</div>
        </div>
        <div class="rounded-lg bg-slate-50 px-3 py-2 dark:bg-slate-800">
          <div class="text-[11px] text-slate-500">Okul Sıra</div>
          <div class="text-lg font-bold text-slate-900 dark:text-white">#{{ data.summary.rank_school }}</div>
        </div>
        <div class="rounded-lg bg-slate-50 px-3 py-2 dark:bg-slate-800">
          <div class="text-[11px] text-slate-500">Yüzdelik</div>
          <div class="text-lg font-bold text-emerald-600">%{{ data.summary.percentile }}</div>
        </div>
      </div>
    </div>

    <!-- Comment Engine & Target Tracker -->
    <div class="grid gap-5 lg:grid-cols-3">
      <div class="card p-5 lg:col-span-2">
        <h3 class="mb-3 flex items-center gap-2 text-sm font-bold text-slate-900 dark:text-white">
          <Sparkles class="h-4 w-4 text-brand-600" /> Otomatik Değerlendirme & Çalışma Önerileri
        </h3>
        <ul class="space-y-2 text-sm text-slate-700 dark:text-slate-300">
          <li v-for="(c, idx) in data.comments" :key="idx" class="rounded-lg bg-slate-50 p-3 dark:bg-slate-800/60">
            {{ c }}
          </li>
        </ul>
      </div>

      <div class="card space-y-3 p-5">
        <h3 class="flex items-center gap-2 text-sm font-bold text-slate-900 dark:text-white">
          <Target class="h-4 w-4 text-emerald-600" /> Hedef Puan Takibi
        </h3>
        <div class="flex gap-2">
          <input v-model="targetScoreInput" type="number" min="0" max="500" placeholder="Hedef puan (örn: 85)" class="input-field" />
          <button type="button" class="btn-primary px-3 text-xs" :disabled="savingTarget" @click="saveTarget">Kaydet</button>
        </div>
        <div v-if="data.target?.target_score" class="space-y-1.5 pt-2">
          <div class="flex justify-between text-xs">
            <span>Mevcut: <strong>{{ data.summary.score }}</strong></span>
            <span>Hedef: <strong>{{ data.target.target_score }}</strong></span>
          </div>
          <div class="h-2.5 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800">
            <div
              class="h-full rounded-full bg-emerald-500 transition-all"
              :style="{ width: `${Math.min(100, Math.round((data.summary.score / data.target.target_score) * 100))}%` }"
            />
          </div>
        </div>
      </div>
    </div>

    <!-- Charts: Radar + Trend -->
    <div class="grid gap-5 lg:grid-cols-2">
      <div v-if="radarData" class="card p-5">
        <h3 class="mb-3 text-sm font-bold text-slate-900 dark:text-white">Ders Bazlı Net Karşılaştırması</h3>
        <div class="h-64">
          <Radar :data="radarData" :options="{ responsive: true, maintainAspectRatio: false }" />
        </div>
      </div>

      <div v-if="trendData" class="card p-5">
        <h3 class="mb-3 text-sm font-bold text-slate-900 dark:text-white">Sınavlar Arası Gelişim Grafiği</h3>
        <div class="h-64">
          <Line :data="trendData" :options="{ responsive: true, maintainAspectRatio: false }" />
        </div>
      </div>
    </div>

    <!-- Net Simulator + Critical ROI Mistakes -->
    <div class="grid gap-5 lg:grid-cols-2">
      <div class="card space-y-4 p-5">
        <h3 class="flex items-center gap-2 text-sm font-bold text-slate-900 dark:text-white">
          <Sliders class="h-4 w-4 text-brand-600" /> Net & Puan Simülatörü
        </h3>
        <div class="space-y-3 text-xs">
          <div>
            <div class="flex justify-between">
              <span>Boşlardan doğruya dönen soru: <strong>{{ simBlanksToCorrect }}</strong></span>
              <span class="text-slate-400">Max: {{ data.summary.blank }}</span>
            </div>
            <input v-model.number="simBlanksToCorrect" type="range" min="0" :max="data.summary.blank" class="mt-1 w-full accent-brand-600" />
          </div>
          <div>
            <div class="flex justify-between">
              <span>Yanlışlardan boş bırakılsaydı: <strong>{{ simWrongsToBlank }}</strong></span>
              <span class="text-slate-400">Max: {{ data.summary.wrong }}</span>
            </div>
            <input v-model.number="simWrongsToBlank" type="range" min="0" :max="data.summary.wrong" class="mt-1 w-full accent-emerald-600" />
          </div>
        </div>
        <div class="grid grid-cols-2 gap-3 rounded-lg bg-brand-50 p-3 text-center dark:bg-brand-950/50">
          <div>
            <div class="text-[11px] text-slate-500">Simüle Edilen Net</div>
            <div class="text-xl font-bold text-brand-700 dark:text-brand-300">{{ simulatedNet }}</div>
          </div>
          <div>
            <div class="text-[11px] text-slate-500">Tahmini Puan</div>
            <div class="text-xl font-bold text-emerald-600">{{ simulatedScore }}</div>
          </div>
        </div>
      </div>

      <div class="card p-5">
        <h3 class="mb-3 flex items-center gap-2 text-sm font-bold text-slate-900 dark:text-white">
          <AlertCircle class="h-4 w-4 text-amber-500" /> Hangi Sorulara Yatırım Yapmalıyım? (Kritik Hatalar)
        </h3>
        <div v-if="data.critical_mistakes.length === 0" class="text-xs text-slate-500">
          Sınıfın %70+ yaptığı kolay sorularda kritik hata bulunmadı!
        </div>
        <div v-else class="space-y-2 text-xs">
          <div v-for="m in data.critical_mistakes.slice(0, 6)" :key="m.base_q_no" class="flex items-center justify-between rounded-lg border border-amber-200 bg-amber-50/70 p-2.5 dark:border-amber-800 dark:bg-amber-950/40">
            <div>
              <strong>{{ m.subject_name }} S{{ m.section_q_no ?? m.base_q_no }}</strong> · Senin: {{ m.marked_option || 'Boş' }} / Doğru: {{ m.correct_option }}
            </div>
            <span class="font-bold text-amber-700 dark:text-amber-300">Sınıf %{{ m.school_correct_pct }}</span>
          </div>
        </div>
      </div>
    </div>

    <!-- Question-by-question table -->
    <div class="card overflow-hidden">
      <div class="border-b border-slate-200 px-5 py-3.5 text-sm font-bold dark:border-slate-800">
        Soru Soru Karne
      </div>
      <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-left text-xs dark:divide-slate-800">
          <thead class="bg-slate-50 uppercase text-slate-500 dark:bg-slate-800">
            <tr>
              <th class="px-4 py-2.5">Ders</th>
              <th class="px-4 py-2.5">Soru</th>
              <th class="px-4 py-2.5">Cevabın</th>
              <th class="px-4 py-2.5">Doğru</th>
              <th class="px-4 py-2.5">Sonuç</th>
              <th class="px-4 py-2.5">Okul Doğru %</th>
              <th class="px-4 py-2.5">Kazanım</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <tr v-for="q in data.questions" :key="q.base_q_no" :class="q.is_critical_mistake ? 'bg-amber-50/50 dark:bg-amber-950/20' : ''">
              <td class="px-4 py-2 font-medium">{{ q.subject_name }}</td>
              <td class="px-4 py-2 font-mono font-bold">S{{ q.section_q_no ?? q.base_q_no }}</td>
              <td class="px-4 py-2 font-mono font-semibold">{{ q.marked_option || 'Boş' }}</td>
              <td class="px-4 py-2 font-mono font-bold text-emerald-600">{{ q.correct_option || '—' }}</td>
              <td class="px-4 py-2">
                <CheckCircle2 v-if="q.is_correct === true" class="h-4 w-4 text-emerald-500" />
                <XCircle v-else-if="q.is_correct === false" class="h-4 w-4 text-rose-500" />
                <MinusCircle v-else class="h-4 w-4 text-slate-400" />
              </td>
              <td class="px-4 py-2 font-mono">%{{ q.school_correct_pct }}</td>
              <td class="px-4 py-2 text-slate-500">{{ q.outcome_code || '—' }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>
