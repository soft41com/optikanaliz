<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { examsApi } from '@/api/exams'
import { managementApi } from '@/api/management'
import { useUiStore } from '@/stores/ui'
import { Save, ArrowRight, BookOpen, Layers, Check, Printer, FileDown } from 'lucide-vue-next'
import apiClient from '@/api/client'

const route = useRoute()
const router = useRouter()
const ui = useUiStore()

const examId = Number(route.params.id)
const loading = ref(true)
const saving = ref(false)
const generatingPersonalized = ref(false)
const preBubbleStudentNo = ref(true)
const exam = ref(null)
const classes = ref([])
const templates = ref([])

const form = ref({
  name: '',
  exam_type: 'TYT',
  exam_date: '',
  status: 'draft',
  template_id: '',
  wrong_penalty_ratio: 0.25,
  class_ids: [],
  scoring: { mode: 'percent_100', base_score: 0, max_score: 100 },
})

const examTypes = [
  { value: 'LGS', label: 'LGS Denemesi' },
  { value: 'TYT', label: 'TYT Denemesi' },
  { value: 'AYT', label: 'AYT Denemesi' },
  { value: 'KPSS', label: 'KPSS Denemesi' },
  { value: 'deneme', label: 'Genel Deneme' },
  { value: 'yazili', label: 'Yazılı Sınav' },
  { value: 'quiz', label: 'Quiz / Tarama' },
  { value: 'ozel', label: 'Özel Sınav' },
]

const statuses = [
  { value: 'draft', label: 'Taslak' },
  { value: 'key_ready', label: 'Anahtar Hazır' },
  { value: 'scanning', label: 'Okunuyor' },
  { value: 'review', label: 'Doğrulamada' },
  { value: 'published', label: 'Yayında' },
  { value: 'archived', label: 'Arşiv' },
]

const selectedTemplate = computed(() =>
  templates.value.find((t) => Number(t.id) === Number(form.value.template_id)) || null
)

const selectedStudentCount = computed(() =>
  classes.value
    .filter((c) => form.value.class_ids.includes(Number(c.id)))
    .reduce((sum, c) => sum + Number(c.student_count || 0), 0)
)

function toggleClass(id) {
  const idx = form.value.class_ids.indexOf(id)
  if (idx >= 0) form.value.class_ids.splice(idx, 1)
  else form.value.class_ids.push(id)
}

async function loadData() {
  loading.value = true
  try {
    const [ex, cls, tpls] = await Promise.all([
      examsApi.getExam(examId),
      managementApi.listClasses(),
      examsApi.listTemplates(),
    ])
    exam.value = ex
    classes.value = cls
    templates.value = tpls

    const scoring = ex.scoring && typeof ex.scoring === 'object' ? ex.scoring : {}
    form.value = {
      name: ex.name || '',
      exam_type: ex.exam_type || 'TYT',
      exam_date: ex.exam_date || '',
      status: ex.status || 'draft',
      template_id: ex.template_id ? Number(ex.template_id) : '',
      wrong_penalty_ratio: Number(ex.wrong_penalty_ratio ?? 0.25),
      class_ids: (ex.classes || []).map((c) => Number(c.id)),
      scoring: {
        mode: scoring.mode || 'percent_100',
        base_score: Number(scoring.base_score ?? 0),
        max_score: Number(scoring.max_score ?? 100),
      },
    }
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Sınav bilgileri yüklenemedi.', 'error')
  } finally {
    loading.value = false
  }
}

async function saveInfo() {
  saving.value = true
  try {
    const updated = await examsApi.updateExam(examId, {
      name: form.value.name,
      exam_type: form.value.exam_type,
      exam_date: form.value.exam_date,
      status: form.value.status,
      template_id: form.value.template_id ? Number(form.value.template_id) : null,
      wrong_penalty_ratio: Number(form.value.wrong_penalty_ratio),
      class_ids: form.value.class_ids,
      scoring: form.value.scoring,
    })
    exam.value = updated
    ui.notify('Sınav bilgileri güncellendi.', 'success')
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Sınav bilgileri kaydedilemedi.', 'error')
  } finally {
    saving.value = false
  }
}

async function downloadPrintableForm() {
  if (!form.value.template_id) return
  try {
    const res = await apiClient.get(`/templates/${form.value.template_id}/pdf`, {
      params: { exam_name: form.value.name || 'Optik Form' },
      responseType: 'blob',
    })
    const url = URL.createObjectURL(res.data)
    window.open(url, '_blank')
  } catch {
    ui.notify('Optik form PDF indirilemedi.', 'error')
  }
}

async function downloadPersonalizedForms() {
  if (form.value.class_ids.length === 0) {
    ui.notify('Önce en az bir katılımcı şube seçin.', 'warning')
    return
  }
  generatingPersonalized.value = true
  try {
    const count = await examsApi.downloadPersonalizedFormsPdf(examId, {
      class_ids: form.value.class_ids,
      template_id: form.value.template_id ? Number(form.value.template_id) : undefined,
      exam_name: form.value.name || undefined,
      exam_date: form.value.exam_date || undefined,
      pre_bubble_student_no: preBubbleStudentNo.value,
    })
    ui.notify(
      count > 0
        ? `${count} öğrenci için kişiye özel optik formlar PDF olarak indirildi.`
        : 'Kişiye özel optik formlar PDF olarak indirildi.',
      'success'
    )
  } catch (err) {
    let msg = 'Kişiye özel optik formlar hazırlanamadı.'
    if (err.response?.data instanceof Blob) {
      try {
        const text = await err.response.data.text()
        const parsed = JSON.parse(text)
        msg = parsed?.error?.message || msg
      } catch {
        // ignore parse failure
      }
    } else if (err.response?.data?.error?.message) {
      msg = err.response.data.error.message
    }
    ui.notify(msg, 'error')
  } finally {
    generatingPersonalized.value = false
  }
}

onMounted(loadData)
</script>

<template>
  <div v-if="loading" class="card p-8 text-center text-sm text-slate-400">Sınav bilgileri yükleniyor...</div>

  <div v-else-if="exam" class="space-y-5">
    <!-- Main editable exam metadata card -->
    <form class="card space-y-5 p-5" @submit.prevent="saveInfo">
      <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4 dark:border-slate-800">
        <div>
          <h2 class="text-lg font-bold text-slate-900 dark:text-white">Sınav Bilgileri ve Ayarları</h2>
          <p class="mt-0.5 text-xs text-slate-500">
            Sınav adı, tarih, şablon, yanlış düşüm oranı, puanlama ve katılımcı şubeleri düzenleyin.
          </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <button
            v-if="form.template_id"
            type="button"
            class="btn-secondary text-xs"
            @click="downloadPrintableForm"
          >
            <Printer class="h-4 w-4" /> Optik Form PDF
          </button>
          <button type="submit" class="btn-primary text-xs" :disabled="saving">
            <Save class="h-4 w-4" />
            <span>{{ saving ? 'Kaydediliyor...' : 'Bilgileri Kaydet' }}</span>
          </button>
        </div>
      </div>

      <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <div class="sm:col-span-2 lg:col-span-2">
          <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">Sınav Adı</label>
          <input v-model="form.name" required class="input-field" placeholder="Örn: 12. Sınıf 1. TYT Denemesi" />
        </div>

        <div>
          <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">Sınav Tarihi</label>
          <input v-model="form.exam_date" type="date" required class="input-field" />
        </div>

        <div>
          <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">Sınav Türü</label>
          <select v-model="form.exam_type" class="input-field">
            <option v-for="t in examTypes" :key="t.value" :value="t.value">{{ t.label }}</option>
          </select>
        </div>

        <div>
          <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">Durum</label>
          <select v-model="form.status" class="input-field">
            <option v-for="s in statuses" :key="s.value" :value="s.value">{{ s.label }}</option>
          </select>
        </div>

        <div>
          <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">Yanlış Düşüm Oranı</label>
          <select v-model.number="form.wrong_penalty_ratio" class="input-field">
            <option :value="0">0 (Yanlış doğruyu götürmez)</option>
            <option :value="0.25">0.25 (4 yanlış 1 doğru — TYT/AYT)</option>
            <option :value="0.3333">0.3333 (3 yanlış 1 doğru — LGS)</option>
          </select>
        </div>

        <div class="sm:col-span-2">
          <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">Optik Form Şablonu</label>
          <select v-model="form.template_id" class="input-field">
            <option value="">Şablon seçilmedi</option>
            <option v-for="tpl in templates" :key="tpl.id" :value="Number(tpl.id)">
              {{ tpl.name }} ({{ tpl.code.toUpperCase() }})
            </option>
          </select>
          <p v-if="selectedTemplate" class="mt-1 text-[11px] text-slate-500">
            Aktif şablon kodu: <strong class="font-mono uppercase">{{ selectedTemplate.code }}</strong>
          </p>
        </div>

        <div>
          <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">Tavan Puan</label>
          <input v-model.number="form.scoring.max_score" type="number" min="1" max="1000" class="input-field" />
        </div>
      </div>

      <!-- Participating classes & Personalized Optical Forms PDF -->
      <div class="space-y-3 border-t border-slate-100 pt-4 dark:border-slate-800">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">
            Katılımcı Şubeler
            <span v-if="form.class_ids.length" class="ml-1 font-normal text-slate-400">
              ({{ form.class_ids.length }} şube · {{ selectedStudentCount }} öğrenci)
            </span>
          </label>
        </div>

        <div class="flex flex-wrap gap-2">
          <button
            v-for="cls in classes"
            :key="cls.id"
            type="button"
            :class="[
              'inline-flex items-center gap-1.5 rounded-[5px] border px-3 py-1.5 text-xs font-semibold transition',
              form.class_ids.includes(Number(cls.id))
                ? 'border-[#0067c0] bg-[#eff6fc] text-[#0067c0] dark:border-[#60cdff] dark:bg-[#0067c0]/20 dark:text-[#60cdff]'
                : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300',
            ]"
            @click="toggleClass(Number(cls.id))"
          >
            <Check v-if="form.class_ids.includes(Number(cls.id))" class="h-3.5 w-3.5" />
            <span>{{ cls.grade }}. Sınıf / {{ cls.section }}</span>
            <span class="rounded bg-black/[0.06] px-1.5 py-0.5 text-[10px] font-medium dark:bg-white/[0.08]">
              {{ cls.student_count }}
            </span>
          </button>
        </div>

        <!-- Personalized Optical Form PDF Generator Strip -->
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-[6px] border border-[#0067c0]/25 bg-[#eff6fc]/70 p-3.5 dark:border-[#60cdff]/25 dark:bg-[#0067c0]/10">
          <div class="space-y-1">
            <div class="text-xs font-semibold text-[#1a1a1a] dark:text-white">
              Kişiye Özel Optik Formlar (Toplu PDF)
            </div>
            <p class="text-[11px] text-[#5c5c5c] dark:text-[#b0b0b0]">
              Seçili şubelerdeki her öğrenci için ad-soyad, sınıf/şube ve öğrenci numarası yazılı ayrı A4 optik form sayfası üretilir.
            </p>
            <label class="inline-flex cursor-pointer items-center gap-1.5 pt-0.5 text-[11.5px] font-medium text-[#1a1a1a] dark:text-[#e0e0e0]">
              <input v-model="preBubbleStudentNo" type="checkbox" class="h-3.5 w-3.5 rounded" />
              <span>Öğrenci numarası baloncuklarını otomatik kodla (Önerilen)</span>
            </label>
          </div>
          <button
            type="button"
            class="btn-primary shrink-0 text-xs"
            :disabled="generatingPersonalized || form.class_ids.length === 0 || selectedStudentCount === 0"
            :title="form.class_ids.length === 0 ? 'Önce en az bir şube seçin' : 'Seçili şubelerdeki tüm öğrenciler için kişiye özel PDF indir'"
            @click="downloadPersonalizedForms"
          >
            <FileDown class="h-4 w-4" />
            <span>
              {{
                generatingPersonalized
                  ? 'PDF Hazırlanıyor...'
                  : `Kişiye Özel Optik Formlar PDF (${selectedStudentCount} Öğrenci)`
              }}
            </span>
          </button>
        </div>
      </div>
    </form>

    <!-- Structure summary: Question count, booklets, and subject sections -->
    <div class="grid gap-5 lg:grid-cols-2">
      <div class="card p-5">
        <div class="flex items-center gap-2 text-sm font-bold text-slate-900 dark:text-white">
          <BookOpen class="h-4 w-4 text-brand-600" />
          <span>Ders ve Soru Dağılımı (Toplam {{ exam.question_count }} Soru)</span>
        </div>
        <div class="mt-3 divide-y divide-slate-100 dark:divide-slate-800">
          <div
            v-for="sec in exam.sections || []"
            :key="sec.id"
            class="flex items-center justify-between py-2.5 text-xs"
          >
            <div>
              <span class="font-bold text-slate-800 dark:text-slate-100">{{ sec.subject_name }}</span>
              <span class="ml-2 text-slate-400">Katsayı: {{ Number(sec.coefficient || 1) }}</span>
            </div>
            <span class="rounded-full bg-brand-50 px-2.5 py-0.5 font-mono font-bold text-brand-700 dark:bg-brand-950/60 dark:text-brand-300">
              1–{{ Number(sec.to_q) - Number(sec.from_q) + 1 }} ({{ Number(sec.to_q) - Number(sec.from_q) + 1 }} soru)
            </span>
          </div>
          <div v-if="!(exam.sections || []).length" class="py-4 text-xs text-slate-400">
            Ders bölümü tanımlanmamış.
          </div>
        </div>
      </div>

      <div class="card flex flex-col justify-between p-5">
        <div>
          <div class="flex items-center gap-2 text-sm font-bold text-slate-900 dark:text-white">
            <Layers class="h-4 w-4 text-indigo-600" />
            <span>Kitapçıklar ve Özet</span>
          </div>
          <div class="mt-3 flex flex-wrap gap-2">
            <span
              v-for="b in exam.booklets || []"
              :key="b.id"
              class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-bold text-slate-800 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
            >
              Kitapçık {{ b.code }}
              <span v-if="Number(b.is_base)" class="ml-1 text-[10px] font-semibold text-brand-600 dark:text-brand-400">(Ana)</span>
            </span>
          </div>
        </div>

        <div class="mt-5 flex justify-end border-t border-slate-100 pt-4 dark:border-slate-800">
          <button type="button" class="btn-primary text-xs" @click="router.push(`/exams/${examId}`)">
            <span>2. Cevap Anahtarına Geç</span>
            <ArrowRight class="h-4 w-4" />
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
