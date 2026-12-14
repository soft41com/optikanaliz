<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { Bar } from 'vue-chartjs'
import '@/components/charts/ChartSetup'
import { downloadChartPng } from '@/components/charts/ChartSetup'
import { analysisApi } from '@/api/analysis'
import { useUiStore } from '@/stores/ui'
import { Eye, EyeOff, Download, AlertTriangle, Award, Target } from 'lucide-vue-next'

const route = useRoute()
const ui = useUiStore()
const examId = Number(route.params.id)

const data = ref(null)
const loading = ref(true)
const anonymous = ref(false)
const histChartRef = ref(null)
const classChartRef = ref(null)

async function loadData() {
  loading.value = true
  try {
    data.value = await analysisApi.getClassesAndQuality(examId, anonymous.value)
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Sınıf analizi yüklenemedi.', 'error')
  } finally {
    loading.value = false
  }
}

watch(anonymous, loadData)

const histogramData = computed(() => {
  if (!data.value?.histogram) return { labels: [], datasets: [] }
  return {
    labels: data.value.histogram.map((h) => h.label),
    datasets: [
      {
        type: 'bar',
        label: 'Öğrenci Sayısı',
        data: data.value.histogram.map((h) => h.count),
        backgroundColor: 'rgba(37, 99, 235, 0.75)',
        borderRadius: 6,
      },
      {
        type: 'line',
        label: 'Çan Eğrisi (Normal Dağılım)',
        data: data.value.bell_curve || [],
        borderColor: '#f59e0b',
        borderWidth: 2.5,
        tension: 0.4,
        pointRadius: 2,
      },
    ],
  }
})

const classBarData = computed(() => {
  if (!data.value?.classes) return { labels: [], datasets: [] }
  return {
    labels: data.value.classes.map((c) => c.class_label),
    datasets: [
      {
        label: 'Ortalama Puan',
        data: data.value.classes.map((c) => c.avg_score),
        backgroundColor: '#0ea5e9',
        borderRadius: 6,
      },
    ],
  }
})

const chartOpts = {
  responsive: true,
  maintainAspectRatio: false,
  scales: { y: { beginAtZero: true } },
}

onMounted(loadData)
</script>

<template>
  <div class="space-y-5">
    <div class="card flex flex-wrap items-center justify-between gap-3 p-4">
      <div>
        <h2 class="text-lg font-bold text-slate-900 dark:text-white">
          Sınıf, Okul & Sınav Kalite Raporu · {{ data?.exam_name }}
        </h2>
        <p class="text-xs text-slate-500">Dağılım histogramı, çan eğrisi, şube karşılaştırma, KR-20 güvenilirlik ve kazanım haritası</p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <button type="button" class="btn-secondary text-xs" @click="anonymous = !anonymous">
          <EyeOff v-if="anonymous" class="h-4 w-4 text-amber-500" />
          <Eye v-else class="h-4 w-4" />
          <span>{{ anonymous ? 'Anonim Mod: AÇIK' : 'Anonim Sıralama Modu' }}</span>
        </button>
        <RouterLink :to="`/exams/${examId}/analysis/questions`" class="btn-primary text-xs">
          Soru Bazlı Analiz
        </RouterLink>
      </div>
    </div>

    <div v-if="loading" class="card p-10 text-center text-sm text-slate-400">Analiz yükleniyor...</div>
    <div v-else-if="!data?.summary" class="card p-10 text-center text-sm text-slate-500">
      Henüz puanlanmış sonuç yok.
    </div>

    <template v-else>
      <!-- Descriptive & Quality KPIs -->
      <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
        <div class="card p-4">
          <div class="text-xs text-slate-500">Ortalama Puan</div>
          <div class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">{{ data.summary.mean_score }}</div>
          <div class="text-[11px] text-slate-500">Medyan: {{ data.summary.median_score }}</div>
        </div>
        <div class="card p-4">
          <div class="text-xs text-slate-500">Std. Sapma (σ)</div>
          <div class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">{{ data.summary.std_dev }}</div>
          <div class="text-[11px] text-slate-500">Ort. Net: {{ data.summary.mean_net }}</div>
        </div>
        <div class="card p-4">
          <div class="text-xs text-slate-500">En Yüksek / En Düşük</div>
          <div class="mt-1 text-xl font-bold text-emerald-600">{{ data.summary.max_score }} <span class="text-sm text-rose-500">/ {{ data.summary.min_score }}</span></div>
          <div class="text-[11px] text-slate-500">{{ data.summary.student_count }} öğrenci</div>
        </div>
        <div class="card p-4">
          <div class="text-xs text-slate-500">KR-20 / Cronbach α</div>
          <div class="mt-1 text-2xl font-bold text-brand-600">{{ data.quality.kr20 }}</div>
          <div class="text-[11px] font-semibold text-slate-500">{{ data.quality.reliability_label }}</div>
        </div>
        <div class="card p-4">
          <div class="text-xs text-slate-500">Ort. Güçlük / Ayırt.</div>
          <div class="mt-1 text-xl font-bold text-slate-900 dark:text-white">{{ data.quality.avg_difficulty_p }} / {{ data.quality.avg_discrimination_d }}</div>
          <div class="text-[11px] text-slate-500">p / D ortalaması</div>
        </div>
        <div class="card p-4">
          <div class="text-xs text-slate-500">Ölçme Hatası (SEM)</div>
          <div class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">{{ data.quality.sem }}</div>
          <div class="text-[11px] text-slate-500">{{ data.quality.question_count }} soru</div>
        </div>
      </div>

      <!-- Charts row -->
      <div class="grid gap-5 lg:grid-cols-2">
        <div class="card p-5">
          <div class="mb-3 flex items-center justify-between">
            <h3 class="text-sm font-bold text-slate-900 dark:text-white">Puan Dağılım Histogramı ve Çan Eğrisi</h3>
            <button type="button" class="btn-secondary px-2 py-1 text-xs" @click="downloadChartPng(histChartRef, 'puan_histogram.png')">
              <Download class="h-3.5 w-3.5" /> PNG
            </button>
          </div>
          <div class="h-64">
            <Bar ref="histChartRef" :data="histogramData" :options="chartOpts" />
          </div>
        </div>

        <div class="card p-5">
          <div class="mb-3 flex items-center justify-between">
            <h3 class="text-sm font-bold text-slate-900 dark:text-white">Şubeler Arası Ortalama Puan</h3>
            <button type="button" class="btn-secondary px-2 py-1 text-xs" @click="downloadChartPng(classChartRef, 'sube_karsilastirma.png')">
              <Download class="h-3.5 w-3.5" /> PNG
            </button>
          </div>
          <div class="h-64">
            <Bar ref="classChartRef" :data="classBarData" :options="chartOpts" />
          </div>
        </div>
      </div>

      <!-- Remediation outcomes & Risk students -->
      <div class="grid gap-5 lg:grid-cols-2">
        <div class="card p-5">
          <h3 class="mb-3 flex items-center gap-2 text-sm font-bold text-slate-900 dark:text-white">
            <Target class="h-4 w-4 text-amber-500" /> Tekrar Edilmesi Gereken Kazanımlar
          </h3>
          <div v-if="data.outcome_mastery.length === 0" class="text-xs text-slate-500">Bu sınavda soru-kazanım eşleştirmesi yapılmamış.</div>
          <div v-else class="space-y-2">
            <div v-for="o in data.outcome_mastery" :key="o.outcome_id" class="rounded-lg border border-slate-200 p-2.5 text-xs dark:border-slate-800">
              <div class="flex items-center justify-between">
                <span class="font-mono font-bold text-brand-700 dark:text-brand-300">{{ o.outcome_code }} ({{ o.subject_name }})</span>
                <span :class="o.needs_remediation ? 'font-bold text-rose-600' : 'font-bold text-emerald-600'">%{{ o.mastery_pct }}</span>
              </div>
              <p class="mt-0.5 text-slate-600 dark:text-slate-400">{{ o.outcome_title }}</p>
            </div>
          </div>
        </div>

        <div class="card p-5">
          <h3 class="mb-3 flex items-center gap-2 text-sm font-bold text-slate-900 dark:text-white">
            <AlertTriangle class="h-4 w-4 text-rose-500" /> Destek / Risk Altındaki Öğrenciler ({{ data.risk_students.length }})
          </h3>
          <div v-if="data.risk_students.length === 0" class="text-xs text-slate-500">Risk eşiğinin altında öğrenci bulunmuyor.</div>
          <div v-else class="divide-y divide-slate-100 text-xs dark:divide-slate-800">
            <div v-for="rs in data.risk_students.slice(0, 8)" :key="rs.result_id" class="flex items-center justify-between py-2">
              <div>
                <div class="font-semibold text-slate-900 dark:text-white">{{ rs.full_name }} ({{ rs.class_label }})</div>
                <div class="text-[11px] text-slate-500">{{ rs.reason }}</div>
              </div>
              <span class="font-mono font-bold text-rose-600">{{ rs.score }} puan</span>
            </div>
          </div>
        </div>
      </div>

      <!-- Full Ranking Table -->
      <div class="card overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-5 py-3.5 dark:border-slate-800">
          <h3 class="flex items-center gap-2 text-sm font-bold text-slate-900 dark:text-white">
            <Award class="h-4 w-4 text-brand-600" /> Sıralama Listesi
          </h3>
          <div v-if="Array.isArray(data.assigned_classes)" class="flex flex-wrap items-center gap-1.5 text-[11px]">
            <span class="font-semibold text-slate-500">Detay Yetkili Sınıflarınız:</span>
            <span
              v-for="cls in data.assigned_classes"
              :key="cls.id"
              class="rounded-full bg-brand-50 px-2.5 py-0.5 font-bold text-brand-700 dark:bg-brand-950/60 dark:text-brand-300"
            >
              {{ cls.label }}
            </span>
            <span v-if="data.assigned_classes.length === 0" class="rounded-full bg-amber-100 px-2.5 py-0.5 font-semibold text-amber-700 dark:bg-amber-950 dark:text-amber-300">
              Sınıf ataması yok (yalnızca genel özet)
            </span>
          </div>
        </div>
        <div class="overflow-x-auto">
          <table class="min-w-full divide-y divide-slate-200 text-left text-xs dark:divide-slate-800">
            <thead class="bg-slate-50 uppercase text-slate-500 dark:bg-slate-800">
              <tr>
                <th class="px-4 py-2.5">Sıra</th>
                <th class="px-4 py-2.5">Öğrenci</th>
                <th class="px-4 py-2.5">Şube</th>
                <th class="px-4 py-2.5">D / Y / B</th>
                <th class="px-4 py-2.5">Net</th>
                <th class="px-4 py-2.5">Puan</th>
                <th class="px-4 py-2.5">Dilim</th>
                <th class="px-4 py-2.5 text-right">Karne</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
              <tr v-for="r in data.ranking" :key="r.result_id" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                <td class="px-4 py-2.5 font-mono font-bold">{{ r.rank_school }}</td>
                <td class="px-4 py-2.5 font-semibold text-slate-900 dark:text-white">
                  {{ r.full_name }} <span class="ml-1 font-mono text-[11px] text-slate-400">{{ r.student_no }}</span>
                </td>
                <td class="px-4 py-2.5">{{ r.class_label }}</td>
                <td class="px-4 py-2.5 font-mono">
                  <span class="text-emerald-600">{{ r.correct }}</span> /
                  <span class="text-rose-600">{{ r.wrong }}</span> /
                  <span class="text-slate-500">{{ r.blank }}</span>
                </td>
                <td class="px-4 py-2.5 font-mono font-semibold">{{ r.net }}</td>
                <td class="px-4 py-2.5 font-mono font-bold text-brand-600 dark:text-brand-400">{{ r.score }}</td>
                <td class="px-4 py-2.5">%{{ r.percentile }}</td>
                <td class="px-4 py-2.5 text-right">
                  <RouterLink
                    v-if="r.student_id && !anonymous && r.can_view_detail !== false"
                    :to="`/exams/${examId}/analysis/students/${r.student_id}`"
                    class="font-semibold text-brand-600 hover:underline dark:text-brand-400"
                  >
                    Detaylı Karne →
                  </RouterLink>
                  <span
                    v-else-if="r.can_view_detail === false"
                    class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-500 dark:bg-slate-800 dark:text-slate-400"
                    title="Yalnızca atandığınız sınıfların detaylı karnesini görüntüleyebilirsiniz"
                  >
                    Başka Şube
                  </span>
                  <span v-else class="text-slate-400">—</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </template>
  </div>
</template>
