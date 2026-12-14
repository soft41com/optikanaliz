<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { sharingApi } from '@/api/sharing'
import { ShieldCheck, Lock, Printer, CheckCircle2, XCircle, MinusCircle, AlertTriangle } from 'lucide-vue-next'

const route = useRoute()
const code = String(route.params.code || '')

const loading = ref(true)
const error = ref('')
const data = ref(null)
const verifyInput = ref('')
const verifying = ref(false)
let robotsMetaEl = null

async function loadPublic() {
  loading.value = true
  error.value = ''
  try {
    data.value = await sharingApi.getPublicResult(code)
  } catch (err) {
    error.value = err.response?.data?.error?.message || 'Sonuç sayfasına erişilemedi.'
  } finally {
    loading.value = false
  }
}

async function submitVerification() {
  if (!verifyInput.value.trim()) return
  verifying.value = true
  error.value = ''
  try {
    data.value = await sharingApi.verifyPublicResult(code, verifyInput.value.trim())
  } catch (err) {
    error.value = err.response?.data?.error?.message || 'Doğrulama başarısız.'
  } finally {
    verifying.value = false
  }
}

function printPage() {
  window.print()
}

onMounted(() => {
  // Enforce noindex, nofollow on public share links
  robotsMetaEl = document.createElement('meta')
  robotsMetaEl.name = 'robots'
  robotsMetaEl.content = 'noindex, nofollow'
  document.head.appendChild(robotsMetaEl)
  loadPublic()
})

onBeforeUnmount(() => {
  if (robotsMetaEl && robotsMetaEl.parentNode) {
    robotsMetaEl.parentNode.removeChild(robotsMetaEl)
  }
})
</script>

<template>
  <div class="min-h-screen bg-slate-50 px-3 py-6 dark:bg-slate-950 sm:px-6">
    <div class="mx-auto max-w-3xl space-y-5">
      <!-- Brand Header -->
      <div class="flex items-center justify-between">
        <div class="flex items-center gap-2">
          <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-brand-600 text-xs font-bold text-white">OA</div>
          <div>
            <div class="text-sm font-bold text-slate-900 dark:text-white">{{ data?.school?.name || data?.school_name || 'OptikAnaliz' }}</div>
            <div class="text-[11px] text-slate-500">Güvenli Sınav Sonuç Karnesi</div>
          </div>
        </div>
        <button v-if="data && !data.requires_verification" type="button" class="no-print btn-secondary text-xs" @click="printPage">
          <Printer class="h-4 w-4" /> Yazdır / PDF
        </button>
      </div>

      <div v-if="loading" class="card p-10 text-center text-sm text-slate-500">Sonuç karnesi yükleniyor...</div>

      <!-- Error / Expired / Limit -->
      <div v-else-if="error && !data?.requires_verification" class="card p-8 text-center">
        <AlertTriangle class="mx-auto h-10 w-10 text-amber-500" />
        <h1 class="mt-3 text-lg font-bold text-slate-900 dark:text-white">Sonuç Görüntülenemiyor</h1>
        <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">{{ error }}</p>
      </div>

      <!-- Optional Verification Gate -->
      <div v-else-if="data?.requires_verification" class="card mx-auto max-w-md p-6 text-center">
        <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-brand-50 text-brand-600 dark:bg-brand-950 dark:text-brand-400">
          <Lock class="h-6 w-6" />
        </div>
        <h1 class="text-lg font-bold text-slate-900 dark:text-white">{{ data.exam_name }}</h1>
        <p class="mt-1 text-xs text-slate-500">
          {{
            data.verify_mode === 'student_no_last4'
              ? 'Devam etmek için öğrenci numarasının son 4 hanesini girin.'
              : 'Devam etmek için öğrencinin doğum yılını (örn. 2009) girin.'
          }}
        </p>

        <div v-if="error" class="mt-3 rounded-lg bg-rose-50 p-2.5 text-xs text-rose-700 dark:bg-rose-950/60 dark:text-rose-200">
          {{ error }}
        </div>

        <form class="mt-4 space-y-3" @submit.prevent="submitVerification">
          <input
            v-model="verifyInput"
            type="text"
            inputmode="numeric"
            maxlength="8"
            required
            placeholder="Doğrulama kodu"
            class="input-field text-center font-mono text-lg tracking-widest"
          />
          <button type="submit" class="btn-primary w-full" :disabled="verifying">
            {{ verifying ? 'Doğrulanıyor...' : 'Sonucu Görüntüle' }}
          </button>
        </form>
      </div>

      <!-- Result Content -->
      <template v-else-if="data?.report">
        <div class="card p-5">
          <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
              <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">
                <ShieldCheck class="h-3.5 w-3.5" /> {{ data.report.exam.exam_type }} · {{ data.report.exam.exam_date }}
              </span>
              <h1 class="mt-2 text-xl font-bold text-slate-900 dark:text-white">{{ data.report.exam.name }}</h1>
              <p class="text-sm font-medium text-slate-600 dark:text-slate-300">
                {{ data.report.student.full_name }} · {{ data.report.student.class_label }} · No: {{ data.report.student.student_no }}
              </p>
            </div>
          </div>

          <div class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="rounded-xl bg-brand-50 p-3 text-center dark:bg-brand-950/50">
              <div class="text-xs text-slate-500">Puan</div>
              <div class="mt-1 text-2xl font-bold text-brand-700 dark:text-brand-300">{{ data.report.summary.score }}</div>
            </div>
            <div class="rounded-xl bg-slate-50 p-3 text-center dark:bg-slate-800">
              <div class="text-xs text-slate-500">Toplam Net</div>
              <div class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">{{ data.report.summary.net }}</div>
            </div>
            <div class="rounded-xl bg-slate-50 p-3 text-center dark:bg-slate-800">
              <div class="text-xs text-slate-500">D / Y / B</div>
              <div class="mt-1 text-lg font-bold">
                <span class="text-emerald-600">{{ data.report.summary.correct }}</span> /
                <span class="text-rose-600">{{ data.report.summary.wrong }}</span> /
                <span class="text-slate-500">{{ data.report.summary.blank }}</span>
              </div>
            </div>
            <div class="rounded-xl bg-slate-50 p-3 text-center dark:bg-slate-800">
              <div class="text-xs text-slate-500">Okul Sıra / Dilim</div>
              <div class="mt-1 text-lg font-bold text-slate-900 dark:text-white">
                #{{ data.report.summary.rank_school }} <span class="text-xs text-emerald-600">(%{{ data.report.summary.percentile }})</span>
              </div>
            </div>
          </div>
        </div>

        <!-- Subject Comparison -->
        <div class="card p-5">
          <h2 class="mb-3 text-sm font-bold text-slate-900 dark:text-white">Ders Bazlı Netler (Okul Ortalamasıyla Karşılaştırma)</h2>
          <div class="space-y-3">
            <div v-for="sub in data.report.subjects" :key="sub.subject_name" class="space-y-1 text-xs">
              <div class="flex justify-between">
                <span class="font-semibold text-slate-800 dark:text-slate-200">{{ sub.subject_name }}</span>
                <span>
                  Öğrenci: <strong class="text-brand-600">{{ sub.net }}</strong> ·
                  Okul Ort: <strong class="text-slate-500">{{ sub.school_avg_net }}</strong>
                </span>
              </div>
              <div class="h-2 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800">
                <div class="h-full rounded-full bg-brand-600" :style="{ width: `${Math.min(100, Math.max(0, sub.success_pct))}%` }" />
              </div>
            </div>
          </div>
        </div>

        <!-- Pedagogical Comments -->
        <div v-if="data.report.comments?.length" class="card p-5">
          <h2 class="mb-2.5 text-sm font-bold text-slate-900 dark:text-white">Değerlendirme Notları</h2>
          <ul class="space-y-2 text-xs text-slate-700 dark:text-slate-300">
            <li v-for="(c, idx) in data.report.comments" :key="idx" class="rounded-lg bg-slate-50 p-2.5 dark:bg-slate-800/60">
              {{ c }}
            </li>
          </ul>
        </div>

        <!-- Question-by-question table -->
        <div class="card overflow-hidden">
          <div class="border-b border-slate-200 px-5 py-3 text-sm font-bold dark:border-slate-800">
            Soru Bazlı Karne
          </div>
          <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-xs dark:divide-slate-800">
              <thead class="bg-slate-50 text-slate-500 dark:bg-slate-800">
                <tr>
                  <th class="px-3 py-2">Ders</th>
                  <th class="px-3 py-2">Soru</th>
                  <th class="px-3 py-2">Cevap</th>
                  <th class="px-3 py-2">Doğru</th>
                  <th class="px-3 py-2">Durum</th>
                  <th class="px-3 py-2">Okul %</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <tr v-for="q in data.report.questions" :key="q.base_q_no">
                  <td class="px-3 py-2 font-medium">{{ q.subject_name }}</td>
                  <td class="px-3 py-2 font-mono font-bold">S{{ q.section_q_no ?? q.base_q_no }}</td>
                  <td class="px-3 py-2 font-mono">{{ q.marked_option || 'Boş' }}</td>
                  <td class="px-3 py-2 font-mono font-bold text-emerald-600">{{ q.correct_option || '—' }}</td>
                  <td class="px-3 py-2">
                    <CheckCircle2 v-if="q.is_correct === true" class="h-4 w-4 text-emerald-500" />
                    <XCircle v-else-if="q.is_correct === false" class="h-4 w-4 text-rose-500" />
                    <MinusCircle v-else class="h-4 w-4 text-slate-400" />
                  </td>
                  <td class="px-3 py-2 font-mono">%{{ q.school_correct_pct }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </template>
    </div>
  </div>
</template>
