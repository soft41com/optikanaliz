<script setup>
import { onMounted, ref } from 'vue'
import { examsApi } from '@/api/exams'
import { analysisApi } from '@/api/analysis'
import { reportsApi } from '@/api/reports'
import { useUiStore } from '@/stores/ui'
import { FileSpreadsheet, FileArchive, FileText, Printer, Layers } from 'lucide-vue-next'

const ui = useUiStore()
const exams = ref([])
const selectedExamId = ref('')
const busy = ref('')

// Combined multi-exam report state
const selectedCombinedIds = ref([])
const combinedReport = ref(null)

async function loadExams() {
  exams.value = await examsApi.listExams()
  if (exams.value.length) selectedExamId.value = exams.value[0].id
}

async function runExport(key, fn) {
  if (!selectedExamId.value) return
  busy.value = key
  try {
    await fn(selectedExamId.value)
    ui.notify('Rapor indirildi.', 'success')
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Rapor oluşturulamadı (sonuç olmayabilir).', 'error')
  } finally {
    busy.value = ''
  }
}

function toggleCombined(id) {
  const idx = selectedCombinedIds.value.indexOf(id)
  if (idx >= 0) selectedCombinedIds.value.splice(idx, 1)
  else selectedCombinedIds.value.push(id)
}

async function generateCombined() {
  if (selectedCombinedIds.value.length < 2) {
    ui.notify('Birleşik karne için en az 2 sınav seçin.', 'warning')
    return
  }
  try {
    combinedReport.value = await analysisApi.getCombinedReport(selectedCombinedIds.value)
  } catch {
    ui.notify('Birleşik rapor üretilemedi.', 'error')
  }
}

function printPage() {
  window.print()
}

onMounted(loadExams)
</script>

<template>
  <div class="space-y-6">
    <div class="card space-y-4 p-5">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 class="text-lg font-bold text-slate-900 dark:text-white">Raporlar ve Dışa Aktarma</h2>
          <p class="text-xs text-slate-500">QR kodlu tekli/toplu PDF karneler, çok sekmeli Excel analizleri ve yazdırılabilir listeler</p>
        </div>
        <select v-model="selectedExamId" class="input-field w-auto min-w-[260px]">
          <option value="">Sınav Seçin</option>
          <option v-for="ex in exams" :key="ex.id" :value="ex.id">{{ ex.name }} ({{ ex.exam_date }})</option>
        </select>
      </div>

      <div class="grid gap-4 sm:grid-cols-3">
        <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
          <FileSpreadsheet class="h-7 w-7 text-emerald-600" />
          <h3 class="mt-2.5 text-sm font-bold text-slate-900 dark:text-white">Excel Analiz Paketi (.xlsx)</h3>
          <p class="mt-1 text-xs text-slate-500">3 sekmeli dosya: Ham Sonuçlar, Soru Analizi (p/D/çeldirici), Şube Karşılaştırma & KR-20.</p>
          <button
            type="button"
            class="btn-primary mt-4 w-full text-xs"
            :disabled="!selectedExamId || busy !== ''"
            @click="runExport('excel', reportsApi.downloadExcel)"
          >
            {{ busy === 'excel' ? 'Hazırlanıyor...' : 'Excel İndir' }}
          </button>
        </div>

        <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
          <FileArchive class="h-7 w-7 text-brand-600" />
          <h3 class="mt-2.5 text-sm font-bold text-slate-900 dark:text-white">Toplu PDF Karneler (.zip)</h3>
          <p class="mt-1 text-xs text-slate-500">Her öğrenci için okul markalı, grafikli ve online sonuç QR kodlu ayrı PDF karneleri ZIP olarak indirir.</p>
          <button
            type="button"
            class="btn-primary mt-4 w-full text-xs"
            :disabled="!selectedExamId || busy !== ''"
            @click="runExport('zip', reportsApi.downloadBulkZip)"
          >
            {{ busy === 'zip' ? 'ZIP Oluşturuluyor...' : 'Toplu ZIP İndir' }}
          </button>
        </div>

        <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
          <FileText class="h-7 w-7 text-indigo-600" />
          <h3 class="mt-2.5 text-sm font-bold text-slate-900 dark:text-white">Sınıf Sonuç Listesi (.pdf)</h3>
          <p class="mt-1 text-xs text-slate-500">Pano ve öğretmenler odası için yazdırmaya uygun sıralı okul/şube sonuç çizelgesi.</p>
          <button
            type="button"
            class="btn-secondary mt-4 w-full text-xs"
            :disabled="!selectedExamId || busy !== ''"
            @click="runExport('list', reportsApi.downloadClassListPdf)"
          >
            {{ busy === 'list' ? 'Hazırlanıyor...' : 'Sonuç Listesi PDF İndir' }}
          </button>
        </div>
      </div>
    </div>

    <!-- Multi-Exam Combined Report -->
    <div class="card space-y-4 p-5">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h3 class="flex items-center gap-2 text-base font-bold text-slate-900 dark:text-white">
            <Layers class="h-4 w-4 text-brand-600" /> Çoklu Sınav Birleşik Karne & Gelişim Raporu
          </h3>
          <p class="text-xs text-slate-500">Birden fazla deneme sınavını seçip öğrencilerin kümülatif ortalamasını karşılaştırın.</p>
        </div>
        <div class="no-print flex gap-2">
          <button type="button" class="btn-primary text-xs" @click="generateCombined">Birleşik Rapor Üret</button>
          <button v-if="combinedReport" type="button" class="btn-secondary text-xs" @click="printPage">
            <Printer class="h-4 w-4" /> Yazdır
          </button>
        </div>
      </div>

      <div class="no-print flex flex-wrap gap-2">
        <button
          v-for="ex in exams"
          :key="ex.id"
          type="button"
          :class="[
            'rounded-lg border px-3 py-1.5 text-xs font-semibold transition',
            selectedCombinedIds.includes(ex.id)
              ? 'border-brand-600 bg-brand-50 text-brand-700 dark:bg-brand-950/60 dark:text-brand-300'
              : 'border-slate-200 text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300',
          ]"
          @click="toggleCombined(ex.id)"
        >
          {{ ex.name }}
        </button>
      </div>

      <div v-if="combinedReport" class="overflow-x-auto rounded-lg border border-slate-200 dark:border-slate-800">
        <table class="min-w-full divide-y divide-slate-200 text-left text-xs dark:divide-slate-800">
          <thead class="bg-slate-50 uppercase text-slate-500 dark:bg-slate-800">
            <tr>
              <th class="px-3 py-2">#</th>
              <th class="px-3 py-2">Öğrenci</th>
              <th class="px-3 py-2">Şube</th>
              <th v-for="ex in combinedReport.exams" :key="ex.id" class="px-3 py-2">{{ ex.name }}</th>
              <th class="px-3 py-2">Ort. Net</th>
              <th class="px-3 py-2">Ort. Puan</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <tr v-for="(st, idx) in combinedReport.students" :key="st.student_id">
              <td class="px-3 py-2 font-mono font-bold">{{ idx + 1 }}</td>
              <td class="px-3 py-2 font-semibold">{{ st.full_name }}</td>
              <td class="px-3 py-2">{{ st.class_label }}</td>
              <td v-for="ex in combinedReport.exams" :key="ex.id" class="px-3 py-2 font-mono">
                {{ st.exams[ex.id] ? `${st.exams[ex.id].score} (${st.exams[ex.id].net}N)` : '—' }}
              </td>
              <td class="px-3 py-2 font-mono font-semibold">{{ st.avg_net }}</td>
              <td class="px-3 py-2 font-mono font-bold text-brand-600">{{ st.avg_score }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>
