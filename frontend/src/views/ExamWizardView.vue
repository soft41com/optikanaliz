<script setup>
import { onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { examsApi } from '@/api/exams'
import { managementApi } from '@/api/management'
import { useUiStore } from '@/stores/ui'
import { ArrowLeft, ArrowRight, Check, Plus, Trash2 } from 'lucide-vue-next'

const route = useRoute()
const router = useRouter()
const ui = useUiStore()

const step = ref(1)
const saving = ref(false)
const classes = ref([])
const subjects = ref([])
const templates = ref([])

const form = ref({
  name: '',
  exam_type: 'deneme',
  exam_date: new Date().toISOString().slice(0, 10),
  template_id: '',
  question_count: 40,
  wrong_penalty_ratio: 0.25,
  class_ids: [],
  sections: [],
  booklets: ['A', 'B'],
  scoring: { mode: 'percent_100', base_score: 0, max_score: 100 },
  open_ended: [],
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

function toggleClass(id) {
  const idx = form.value.class_ids.indexOf(id)
  if (idx >= 0) form.value.class_ids.splice(idx, 1)
  else form.value.class_ids.push(id)
}

function toggleBooklet(code) {
  const idx = form.value.booklets.indexOf(code)
  if (idx >= 0 && form.value.booklets.length > 1) form.value.booklets.splice(idx, 1)
  else if (idx < 0) form.value.booklets.push(code)
}

function addSection() {
  const lastTo = form.value.sections.length
    ? Math.min(form.value.question_count, form.value.sections[form.value.sections.length - 1].to_q)
    : 0
  form.value.sections.push({
    subject_id: subjects.value[0]?.id || '',
    from_q: Math.min(form.value.question_count, lastTo + 1),
    to_q: Math.min(form.value.question_count, lastTo + 20),
    coefficient: 1,
  })
}

function addOpenEnded() {
  form.value.open_ended.push({
    label: `Açık Uçlu ${form.value.open_ended.length + 1}`,
    max_points: 10,
  })
}

async function handleSubmit() {
  saving.value = true
  try {
    const payload = {
      ...form.value,
      template_id: form.value.template_id ? Number(form.value.template_id) : null,
      question_count: Number(form.value.question_count),
      wrong_penalty_ratio: Number(form.value.wrong_penalty_ratio),
      sections: form.value.sections.map((s) => ({
        subject_id: Number(s.subject_id),
        from_q: Number(s.from_q),
        to_q: Number(s.to_q),
        coefficient: Number(s.coefficient || 1),
      })),
    }
    const created = await examsApi.createExam(payload)
    ui.notify('Sınav oluşturuldu! Şimdi cevap anahtarını girebilirsiniz.', 'success')
    router.push(`/exams/${created.id}`)
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Sınav oluşturulamadı.', 'error')
  } finally {
    saving.value = false
  }
}

function applyExamTypePreset(type) {
  const presets = {
    LGS: { code: 'lgs-90q-v1', qCount: 90, wrongRatio: 0.3333, maxScore: 500 },
    TYT: { code: 'tyt-120q-v1', qCount: 120, wrongRatio: 0.25, maxScore: 500 },
    AYT: { code: 'ayt-160q-v1', qCount: 160, wrongRatio: 0.25, maxScore: 500 },
    KPSS: { code: 'kpss-120q-v1', qCount: 120, wrongRatio: 0.25, maxScore: 100 },
  }
  const preset = presets[type]
  if (!preset) return
  form.value.question_count = preset.qCount
  form.value.wrong_penalty_ratio = preset.wrongRatio
  form.value.scoring.max_score = preset.maxScore
  const matchedTpl = templates.value.find((t) => t.code === preset.code)
  if (matchedTpl) {
    form.value.template_id = matchedTpl.id
    // Auto-populate sections matching template blocks (each subject starts at 1!)
    const ansField = (matchedTpl.definition?.fields || []).find((f) => f.type === 'answers')
    if (ansField?.blocks?.length && subjects.value.length) {
      form.value.sections = ansField.blocks.map((blk, idx) => {
        const subMatch =
          subjects.value.find((s) => s.code?.toUpperCase() === blk.subjectCode?.toUpperCase()) ||
          subjects.value[idx % subjects.value.length]
        return {
          subject_id: subMatch.id,
          from_q: blk.from,
          to_q: blk.to,
          coefficient: 1,
        }
      })
    }
  }
}

watch(
  () => form.value.exam_type,
  (nextType) => {
    applyExamTypePreset(nextType)
  }
)

onMounted(async () => {
  try {
    const [cls, subs, tpls] = await Promise.all([
      managementApi.listClasses(),
      managementApi.listSubjects(),
      examsApi.listTemplates(),
    ])
    classes.value = cls
    subjects.value = subs
    templates.value = tpls

    const qType = typeof route.query.exam_type === 'string' ? route.query.exam_type : ''
    const qTplId = route.query.template_id ? Number(route.query.template_id) : null
    if (['LGS', 'TYT', 'AYT', 'KPSS'].includes(qType)) {
      form.value.exam_type = qType
      applyExamTypePreset(qType)
    }
    if (qTplId && tpls.some((t) => Number(t.id) === qTplId)) {
      form.value.template_id = qTplId
    } else if (!form.value.template_id && tpls.length) {
      form.value.template_id = tpls[0].id
    }

    if (subs.length) {
      form.value.sections.push({
        subject_id: subs[0].id,
        from_q: 1,
        to_q: Math.min(20, form.value.question_count),
        coefficient: 1,
      })
    }
  } catch {
    ui.notify('Yardımcı veriler yüklenemedi.', 'error')
  }
})
</script>

<template>
  <div class="mx-auto max-w-4xl space-y-6">
    <!-- Wizard progress -->
    <div class="card flex items-center justify-between p-4">
      <div
        v-for="s in [
          { num: 1, label: '1. Genel Bilgiler & Sınıflar' },
          { num: 2, label: '2. Ders Bölümleri & Puanlama' },
          { num: 3, label: '3. Kitapçık & Açık Uçlu' },
        ]"
        :key="s.num"
        :class="[
          'flex items-center gap-2 text-xs font-semibold sm:text-sm',
          step >= s.num ? 'text-brand-600 dark:text-brand-400' : 'text-slate-400',
        ]"
      >
        <span
          :class="[
            'flex h-6 w-6 items-center justify-center rounded-full text-xs',
            step > s.num
              ? 'bg-emerald-600 text-white'
              : step === s.num
                ? 'bg-brand-600 text-white'
                : 'bg-slate-200 text-slate-600 dark:bg-slate-800',
          ]"
        >
          <Check v-if="step > s.num" class="h-3.5 w-3.5" />
          <span v-else>{{ s.num }}</span>
        </span>
        <span class="hidden sm:inline">{{ s.label }}</span>
      </div>
    </div>

    <div class="card p-6">
      <!-- STEP 1 -->
      <div v-if="step === 1" class="space-y-4">
        <h3 class="text-base font-bold text-slate-900 dark:text-white">Sınav Temel Bilgileri</h3>
        <div class="grid gap-4 sm:grid-cols-2">
          <div class="sm:col-span-2">
            <label class="mb-1 block text-xs font-medium">Sınav Adı *</label>
            <input v-model="form.name" required placeholder="Örn: 12. Sınıf 1. TYT Deneme Sınavı" class="input-field" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-medium">Sınav Türü</label>
            <select v-model="form.exam_type" class="input-field">
              <option v-for="et in examTypes" :key="et.value" :value="et.value">{{ et.label }}</option>
            </select>
          </div>
          <div>
            <label class="mb-1 block text-xs font-medium">Sınav Tarihi</label>
            <input v-model="form.exam_date" type="date" required class="input-field" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-medium">Toplam Soru Sayısı (1-200)</label>
            <input v-model="form.question_count" type="number" min="1" max="200" required class="input-field" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-medium">Optik Form Şablonu</label>
            <select v-model="form.template_id" class="input-field">
              <option value="">Şablon Seçilmedi</option>
              <option v-for="t in templates" :key="t.id" :value="t.id">{{ t.name }}</option>
            </select>
          </div>
        </div>

        <div>
          <label class="mb-2 block text-xs font-medium">Sınava Katılacak Sınıflar</label>
          <div class="flex flex-wrap gap-2">
            <button
              v-for="cls in classes"
              :key="cls.id"
              type="button"
              :class="[
                'rounded-lg border px-3 py-1.5 text-xs font-semibold transition',
                form.class_ids.includes(cls.id)
                  ? 'border-brand-600 bg-brand-50 text-brand-700 dark:bg-brand-950/60 dark:text-brand-300'
                  : 'border-slate-200 text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300',
              ]"
              @click="toggleClass(cls.id)"
            >
              {{ cls.grade }}-{{ cls.section }}
            </button>
          </div>
        </div>
      </div>

      <!-- STEP 2 -->
      <div v-if="step === 2" class="space-y-5">
        <div class="grid gap-4 sm:grid-cols-3">
          <div>
            <label class="mb-1 block text-xs font-medium">Yanlış-Doğru Düşüm Oranı</label>
            <select v-model="form.wrong_penalty_ratio" class="input-field">
              <option :value="0.25">4 Yanlış 1 Doğruyu Götürür (0.25)</option>
              <option :value="0.3333">3 Yanlış 1 Doğruyu Götürür (0.33)</option>
              <option :value="0">Yanlış Doğruyu Götürmez (0)</option>
            </select>
          </div>
          <div>
            <label class="mb-1 block text-xs font-medium">Taban Puan</label>
            <input v-model="form.scoring.base_score" type="number" class="input-field" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-medium">Tavan Puan</label>
            <input v-model="form.scoring.max_score" type="number" class="input-field" />
          </div>
        </div>

        <div class="space-y-3">
          <div class="flex items-center justify-between">
            <h4 class="text-sm font-semibold text-slate-900 dark:text-white">Ders Bölümleri (Soru Aralıkları)</h4>
            <button type="button" class="btn-secondary px-3 py-1 text-xs" @click="addSection">
              <Plus class="h-3.5 w-3.5" /> Bölüm Ekle
            </button>
          </div>

          <div v-for="(sec, idx) in form.sections" :key="idx" class="grid items-end gap-2 rounded-lg border border-slate-200 p-3 dark:border-slate-700 sm:grid-cols-12">
            <div class="sm:col-span-5">
              <label class="mb-1 block text-[11px] text-slate-500">Ders</label>
              <select v-model="sec.subject_id" class="input-field">
                <option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.name }}</option>
              </select>
            </div>
            <div class="sm:col-span-2">
              <label class="mb-1 block text-[11px] text-slate-500">Başlangıç</label>
              <input v-model="sec.from_q" type="number" min="1" :max="form.question_count" class="input-field" />
            </div>
            <div class="sm:col-span-2">
              <label class="mb-1 block text-[11px] text-slate-500">Bitiş</label>
              <input v-model="sec.to_q" type="number" min="1" :max="form.question_count" class="input-field" />
            </div>
            <div class="sm:col-span-2">
              <label class="mb-1 block text-[11px] text-slate-500">Katsayı</label>
              <input v-model="sec.coefficient" type="number" step="0.1" min="0.1" class="input-field" />
            </div>
            <div class="flex justify-end sm:col-span-1">
              <button type="button" class="rounded p-2 text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/40" @click="form.sections.splice(idx, 1)">
                <Trash2 class="h-4 w-4" />
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- STEP 3 -->
      <div v-if="step === 3" class="space-y-5">
        <div>
          <h4 class="mb-2 text-sm font-semibold text-slate-900 dark:text-white">Kitapçık Türleri</h4>
          <p class="mb-3 text-xs text-slate-500">İlk seçili kitapçık baz kitapçık kabul edilir; diğer kitapçıklarda soru permütasyonu tanımlanabilir.</p>
          <div class="flex gap-2">
            <button
              v-for="code in ['A', 'B', 'C', 'D']"
              :key="code"
              type="button"
              :class="[
                'h-11 w-14 rounded-lg border text-sm font-bold transition',
                form.booklets.includes(code)
                  ? 'border-brand-600 bg-brand-600 text-white'
                  : 'border-slate-300 text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300',
              ]"
              @click="toggleBooklet(code)"
            >
              {{ code }}
            </button>
          </div>
        </div>

        <div class="space-y-3 border-t border-slate-200 pt-4 dark:border-slate-800">
          <div class="flex items-center justify-between">
            <div>
              <h4 class="text-sm font-semibold text-slate-900 dark:text-white">Açık Uçlu / Yazılı Soruları (Opsiyonel)</h4>
              <p class="text-xs text-slate-500">Optik okumaya ek olarak klasik puan girilecekse tanımlayın.</p>
            </div>
            <button type="button" class="btn-secondary px-3 py-1 text-xs" @click="addOpenEnded">
              <Plus class="h-3.5 w-3.5" /> Açık Uçlu Ekle
            </button>
          </div>

          <div v-for="(oe, idx) in form.open_ended" :key="idx" class="flex items-center gap-2">
            <input v-model="oe.label" placeholder="Soru etiketi" class="input-field flex-1" />
            <input v-model="oe.max_points" type="number" min="1" placeholder="Max Puan" class="input-field w-28" />
            <button type="button" class="rounded p-2 text-rose-500 hover:bg-rose-50" @click="form.open_ended.splice(idx, 1)">
              <Trash2 class="h-4 w-4" />
            </button>
          </div>
        </div>
      </div>

      <!-- Navigation buttons -->
      <div class="mt-6 flex items-center justify-between border-t border-slate-200 pt-4 dark:border-slate-800">
        <button v-if="step > 1" type="button" class="btn-secondary" @click="step--">
          <ArrowLeft class="h-4 w-4" /> Geri
        </button>
        <RouterLink v-else to="/exams" class="btn-secondary">İptal</RouterLink>

        <button v-if="step < 3" type="button" class="btn-primary" :disabled="step === 1 && !form.name.trim()" @click="step++">
          İleri <ArrowRight class="h-4 w-4" />
        </button>
        <button v-else type="button" class="btn-primary" :disabled="saving" @click="handleSubmit">
          {{ saving ? 'Oluşturuluyor...' : 'Sınavı Oluştur ve Cevap Anahtarına Geç' }}
        </button>
      </div>
    </div>
  </div>
</template>
