<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { Bar } from 'vue-chartjs'
import '@/components/charts/ChartSetup'
import { downloadChartPng } from '@/components/charts/ChartSetup'
import { analysisApi } from '@/api/analysis'
import { useUiStore } from '@/stores/ui'
import { AlertTriangle, Download, RefreshCw, BarChart3 } from 'lucide-vue-next'

const route = useRoute()
const ui = useUiStore()
const examId = Number(route.params.id)

const data = ref(null)
const loading = ref(true)
const recalculating = ref(false)
const selectedQNo = ref(1)
const selectedSubject = ref('ALL')
const onlyWarnings = ref(false)
const chartRef = ref(null)

const subjectFilters = computed(() => {
  if (!data.value?.questions) return []
  return [...new Set(data.value.questions.map((q) => q.subject_name || 'Genel'))]
})

const filteredQuestions = computed(() => {
  if (!data.value) return []
  return data.value.questions.filter((q) => {
    if (selectedSubject.value !== 'ALL' && (q.subject_name || 'Genel') !== selectedSubject.value) return false
    if (onlyWarnings.value && q.warnings.length === 0 && !q.suspected_key_error) return false
    return true
  })
})

const selectedQ = computed(() => {
  if (!data.value) return null
  return data.value.questions.find((q) => q.base_q_no === selectedQNo.value) || data.value.questions[0] || null
})

const barData = computed(() => {
  const q = selectedQ.value
  if (!q) return { labels: [], datasets: [] }
  const keys = ['A', 'B', 'C', 'D', 'E', 'BLANK', 'MULTI']
  const labels = ['A', 'B', 'C', 'D', 'E', 'Boş', 'Çoklu']
  const counts = keys.map((k) => q.distribution[k]?.count || 0)
  const colors = keys.map((k) => {
    if (k === q.correct_option) return '#10b981' // correct green
    if (k === 'BLANK') return '#94a3b8'
    if (k === 'MULTI') return '#f43f5e'
    return q.strong_distractors.includes(k) ? '#f59e0b' : '#3b82f6'
  })

  return {
    labels,
    datasets: [
      {
        label: 'Öğrenci Sayısı',
        data: counts,
        backgroundColor: colors,
        borderRadius: 6,
      },
    ],
  }
})

const barOptions = {
  responsive: true,
  maintainAspectRatio: false,
  plugins: {
    legend: { display: false },
  },
  scales: {
    y: { beginAtZero: true, ticks: { precision: 0 } },
  },
}

async function loadData() {
  loading.value = true
  try {
    data.value = await analysisApi.getQuestions(examId)
    if (data.value.questions?.length) {
      selectedQNo.value = data.value.questions[0].base_q_no
    }
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Soru analizi yüklenemedi.', 'error')
  } finally {
    loading.value = false
  }
}

async function handleRecalculate() {
  recalculating.value = true
  try {
    const res = await analysisApi.recalculate(examId)
    ui.notify(`${res.scored_results} sonuç yeniden hesaplandı (${res.duration_ms} ms).`, 'success')
    await loadData()
  } catch {
    ui.notify('Yeniden hesaplama başarısız.', 'error')
  } finally {
    recalculating.value = false
  }
}

function heatBg(pct) {
  if (pct === undefined || pct === null) return 'bg-slate-100 text-slate-400 dark:bg-slate-800'
  if (pct >= 75) return 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/70 dark:text-emerald-300'
  if (pct >= 50) return 'bg-sky-100 text-sky-800 dark:bg-sky-950/70 dark:text-sky-300'
  if (pct >= 30) return 'bg-amber-100 text-amber-800 dark:bg-amber-950/70 dark:text-amber-300'
  return 'bg-rose-100 text-rose-800 dark:bg-rose-950/70 dark:text-rose-300'
}

onMounted(loadData)
</script>

<template>
  <div class="space-y-5">
    <!-- Top navigation bar -->
    <div class="card flex flex-wrap items-center justify-between gap-3 p-4">
      <div>
        <h2 class="text-lg font-bold text-slate-900 dark:text-white">
          Soru Bazlı Analiz · {{ data?.exam_name }}
        </h2>
        <p class="text-xs text-slate-500">
          {{ data?.student_count || 0 }} öğrenci · Şık dağılımı, güçlük (p), ayırt edicilik (D), point-biserial ve çeldirici analizi
        </p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <RouterLink :to="`/exams/${examId}/analysis/classes`" class="btn-secondary text-xs">
          <BarChart3 class="h-4 w-4" /> Sınıf & KR-20 Analizi
        </RouterLink>
        <button type="button" class="btn-primary text-xs" :disabled="recalculating" @click="handleRecalculate">
          <RefreshCw :class="['h-4 w-4', recalculating ? 'animate-spin' : '']" />
          <span>Yeniden Hesapla</span>
        </button>
      </div>
    </div>

    <div v-if="loading" class="card p-10 text-center text-sm text-slate-400">Analiz hesaplanıyor...</div>
    <div v-else-if="!data || data.student_count === 0" class="card p-10 text-center text-sm text-slate-500">
      Bu sınav için puanlanmış öğrenci sonucu bulunamadı. Önce formları yükleyip "Yeniden Hesapla" yapın.
    </div>

    <template v-else>
      <!-- Key Error Alerts Banner -->
      <div v-if="data.key_alerts.length > 0" class="rounded-xl border border-rose-200 bg-rose-50 p-4 dark:border-rose-800 dark:bg-rose-950/50">
        <div class="flex items-center gap-2 text-sm font-bold text-rose-800 dark:text-rose-200">
          <AlertTriangle class="h-5 w-5" />
          <span>Cevap Anahtarı Hatası Şüphesi ({{ data.key_alerts.length }} Soru)</span>
        </div>
        <div class="mt-2 flex flex-wrap gap-2">
          <button
            v-for="alert in data.key_alerts"
            :key="alert.base_q_no"
            type="button"
            class="rounded-lg bg-white px-3 py-1.5 text-xs font-semibold text-rose-700 shadow-sm hover:bg-rose-100 dark:bg-slate-900 dark:text-rose-300"
            @click="selectedQNo = alert.base_q_no"
          >
            Soru {{ alert.subject_name ? `${alert.subject_name} S${alert.section_q_no}` : alert.base_q_no }}: Mevcut {{ alert.current_key }} → Önerilen {{ alert.suggested_key }}
          </button>
        </div>
      </div>

      <!-- Main split: Question list + Selected Question Deep Dive -->
      <div class="grid gap-5 lg:grid-cols-12">
        <div class="card flex max-h-[70vh] flex-col overflow-hidden lg:col-span-4">
          <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-3 py-2.5 text-xs dark:border-slate-800">
            <span class="font-bold">Sorular ({{ filteredQuestions.length }})</span>
            <label class="inline-flex items-center gap-1.5 text-slate-600 dark:text-slate-300">
              <input v-model="onlyWarnings" type="checkbox" class="rounded text-brand-600" />
              Sadece Uyarılılar
            </label>
          </div>
          <div v-if="subjectFilters.length > 1" class="flex flex-wrap gap-1 border-b border-slate-100 p-2 dark:border-slate-800">
            <button
              type="button"
              :class="['rounded-lg px-2 py-1 text-[11px] font-bold', selectedSubject === 'ALL' ? 'bg-brand-600 text-white' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300']"
              @click="selectedSubject = 'ALL'"
            >
              Tümü
            </button>
            <button
              v-for="sf in subjectFilters"
              :key="sf"
              type="button"
              :class="['rounded-lg px-2 py-1 text-[11px] font-bold', selectedSubject === sf ? 'bg-brand-600 text-white' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300']"
              @click="selectedSubject = sf"
            >
              {{ sf }}
            </button>
          </div>
          <div class="flex-1 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-800">
            <button
              v-for="q in filteredQuestions"
              :key="q.base_q_no"
              type="button"
              :class="[
                'flex w-full items-center justify-between px-3 py-2.5 text-left text-xs transition',
                selectedQ?.base_q_no === q.base_q_no ? 'bg-brand-50 dark:bg-brand-950/60' : 'hover:bg-slate-50 dark:hover:bg-slate-800/50',
              ]"
              @click="selectedQNo = q.base_q_no"
            >
              <div>
                <span class="text-slate-500">{{ q.subject_name }}</span>
                <span class="ml-1.5 font-mono font-bold text-slate-900 dark:text-white">S{{ q.section_q_no ?? q.base_q_no }}</span>
                <span v-if="q.correct_option" class="ml-1.5 rounded bg-emerald-100 px-1.5 py-0.5 font-mono text-[10px] font-bold text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">
                  {{ q.correct_option }}
                </span>
              </div>
              <div class="flex items-center gap-2">
                <span class="font-mono font-semibold" :class="q.correct_pct < 30 ? 'text-rose-600' : 'text-slate-700 dark:text-slate-300'">
                  %{{ q.correct_pct }}
                </span>
                <AlertTriangle v-if="q.warnings.length > 0" class="h-3.5 w-3.5 text-amber-500" />
              </div>
            </button>
          </div>
        </div>

        <!-- Deep Dive Panel -->
        <div v-if="selectedQ" class="space-y-4 lg:col-span-8">
          <div class="card p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
              <div>
                <h3 class="text-base font-bold text-slate-900 dark:text-white">
                  {{ selectedQ.subject_name }} · Soru {{ selectedQ.section_q_no ?? selectedQ.base_q_no }}
                </h3>
                <p v-if="selectedQ.outcome_code" class="mt-0.5 text-xs text-slate-500">
                  Kazanım: <strong>{{ selectedQ.outcome_code }}</strong> · {{ selectedQ.outcome_title }}
                </p>
              </div>
              <button
                type="button"
                class="btn-secondary px-2.5 py-1 text-xs"
                @click="downloadChartPng(chartRef, `soru_${selectedQ.base_q_no}_dagilim.png`)"
              >
                <Download class="h-3.5 w-3.5" /> PNG İndir
              </button>
            </div>

            <!-- Psychometric KPI pills -->
            <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
              <div class="rounded-lg bg-slate-50 p-3 dark:bg-slate-800/70">
                <div class="text-[11px] text-slate-500">Güçlük (p)</div>
                <div class="mt-1 text-lg font-bold text-slate-900 dark:text-white">{{ selectedQ.difficulty_p }}</div>
                <div class="text-[11px] font-semibold text-brand-600">{{ selectedQ.difficulty_label }}</div>
              </div>
              <div class="rounded-lg bg-slate-50 p-3 dark:bg-slate-800/70">
                <div class="text-[11px] text-slate-500">Ayırt Edicilik (D)</div>
                <div class="mt-1 text-lg font-bold" :class="selectedQ.discrimination_d < 0 ? 'text-rose-600' : 'text-slate-900 dark:text-white'">
                  {{ selectedQ.discrimination_d }}
                </div>
                <div class="text-[11px] font-semibold text-slate-500">{{ selectedQ.discrimination_label }}</div>
              </div>
              <div class="rounded-lg bg-slate-50 p-3 dark:bg-slate-800/70">
                <div class="text-[11px] text-slate-500">Point-Biserial (r_pb)</div>
                <div class="mt-1 text-lg font-bold text-slate-900 dark:text-white">{{ selectedQ.point_biserial }}</div>
                <div class="text-[11px] text-slate-500">Korelasyon</div>
              </div>
              <div class="rounded-lg bg-slate-50 p-3 dark:bg-slate-800/70">
                <div class="text-[11px] text-slate-500">Doğru / Yanlış / Boş</div>
                <div class="mt-1 text-base font-bold text-slate-900 dark:text-white">
                  <span class="text-emerald-600">{{ selectedQ.correct_count }}</span> /
                  <span class="text-rose-600">{{ selectedQ.wrong_count }}</span> /
                  <span class="text-slate-500">{{ selectedQ.blank_count }}</span>
                </div>
                <div class="text-[11px] text-slate-500">Doğru Şık: {{ selectedQ.correct_option || '—' }}</div>
              </div>
            </div>

            <!-- Bar Chart -->
            <div class="mt-5 h-56">
              <Bar ref="chartRef" :data="barData" :options="barOptions" />
            </div>

            <!-- Distractor & Warnings -->
            <div class="mt-4 space-y-2 text-xs">
              <div v-if="selectedQ.strong_distractors.length" class="rounded-lg bg-amber-50 p-2.5 text-amber-800 dark:bg-amber-950/50 dark:text-amber-200">
                <strong>Güçlü Çeldiriciler (%25+):</strong> {{ selectedQ.strong_distractors.join(', ') }}
              </div>
              <div v-if="selectedQ.unused_distractors.length" class="rounded-lg bg-slate-100 p-2.5 text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                <strong>Hiç Seçilmeyen Çeldiriciler:</strong> {{ selectedQ.unused_distractors.join(', ') }}
              </div>
              <div
                v-for="(w, wi) in selectedQ.warnings"
                :key="wi"
                class="rounded-lg border border-rose-200 bg-rose-50 p-2.5 font-medium text-rose-700 dark:border-rose-800 dark:bg-rose-950/50 dark:text-rose-200"
              >
                {{ w }}
              </div>
            </div>
          </div>

          <!-- Class x Question Heatmap -->
          <div class="card p-5">
            <h4 class="mb-3 text-sm font-bold text-slate-900 dark:text-white">Şubeler Arası Soru Başarı Haritası (%)</h4>
            <div class="overflow-x-auto">
              <table class="min-w-full text-center text-xs">
                <thead>
                  <tr class="border-b border-slate-200 dark:border-slate-800">
                    <th class="px-2 py-2 text-left">Soru</th>
                    <th v-for="cl in data.classes" :key="cl" class="px-2 py-2 font-semibold">{{ cl }}</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                  <tr v-for="q in filteredQuestions.slice(0, 40)" :key="q.base_q_no">
                    <td class="px-2 py-1.5 text-left font-bold">{{ q.subject_name }} <span class="font-mono">S{{ q.section_q_no ?? q.base_q_no }}</span></td>
                    <td v-for="cl in data.classes" :key="cl" class="p-1">
                      <span :class="['inline-block w-14 rounded py-1 font-mono font-semibold', heatBg(q.class_accuracy[cl])]">
                        {{ q.class_accuracy[cl] !== undefined ? `${q.class_accuracy[cl]}%` : '—' }}
                      </span>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </template>
  </div>
</template>
