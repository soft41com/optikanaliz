<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { examsApi } from '@/api/exams'
import { omrApi } from '@/api/omr'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'
import { Download, Plus, ScanLine, Upload, Trash2, Save, ArrowRight, CheckCircle2, Lock, Building2, Move } from 'lucide-vue-next'

const router = useRouter()
const auth = useAuthStore()
const ui = useUiStore()

const templates = ref([])
const loading = ref(true)
const activeCategory = ref('ALL') // ALL | LGS | TYT | AYT | KPSS | OTHER
const editorOpen = ref(false)
const saving = ref(false)
const downloadingId = ref(null)

// Visual template editor state
const canvasEl = ref(null)
const sampleImgUrl = ref('')
const activeTool = ref('answer_block')
const drawStart = ref(null)
const currentRect = ref(null)
const regions = ref([])
const selectedRegionId = ref(null)
const interaction = ref(null) // { mode: 'draw' | 'move' | 'resize', regionId, handle, startPt, origRect }

const TOOL_LABELS = {
  student_no: 'Öğrenci No',
  booklet: 'Kitapçık',
  answer_block: 'Cevap Bloğu',
}

const RESIZE_HANDLES = [
  { id: 'nw', cls: '-left-1.5 -top-1.5 cursor-nwse-resize' },
  { id: 'n', cls: 'left-1/2 -top-1.5 -translate-x-1/2 cursor-ns-resize' },
  { id: 'ne', cls: '-right-1.5 -top-1.5 cursor-nesw-resize' },
  { id: 'e', cls: '-right-1.5 top-1/2 -translate-y-1/2 cursor-ew-resize' },
  { id: 'se', cls: '-right-1.5 -bottom-1.5 cursor-nwse-resize' },
  { id: 's', cls: 'left-1/2 -bottom-1.5 -translate-x-1/2 cursor-ns-resize' },
  { id: 'sw', cls: '-left-1.5 -bottom-1.5 cursor-nesw-resize' },
  { id: 'w', cls: '-left-1.5 top-1/2 -translate-y-1/2 cursor-ew-resize' },
]

const selectedRegion = computed(() =>
  regions.value.find((r) => r.id === selectedRegionId.value) || null
)

const editorForm = ref({
  name: '',
  code: '',
  examType: 'ozel',
  pageWidth: 210,
  pageHeight: 297,
  marked: 0.42,
  blank: 0.18,
  doubleDiff: 0.12,
  options: 'A,B,C,D,E',
  questionsPerBlock: 25,
})

function getExamType(tpl) {
  const explicit = tpl.definition?.examType
  if (explicit) return explicit.toUpperCase()
  const code = String(tpl.code || '').toUpperCase()
  if (code.startsWith('LGS')) return 'LGS'
  if (code.startsWith('TYT')) return 'TYT'
  if (code.startsWith('AYT')) return 'AYT'
  if (code.startsWith('KPSS')) return 'KPSS'
  return 'GENEL'
}

function getAnswersField(tpl) {
  return (tpl.definition?.fields || []).find((f) => f.type === 'answers') || null
}

function getQuestionCount(tpl) {
  return tpl.definition?.questionCount || getAnswersField(tpl)?.to || 100
}

function getOptions(tpl) {
  return getAnswersField(tpl)?.options || ['A', 'B', 'C', 'D', 'E']
}

function getBlocks(tpl) {
  return getAnswersField(tpl)?.blocks || []
}

const badgeStyle = {
  LGS: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/80 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800',
  TYT: 'bg-brand-100 text-brand-800 dark:bg-brand-950/80 dark:text-brand-300 border-brand-200 dark:border-brand-800',
  AYT: 'bg-violet-100 text-violet-800 dark:bg-violet-950/80 dark:text-violet-300 border-violet-200 dark:border-violet-800',
  KPSS: 'bg-amber-100 text-amber-800 dark:bg-amber-950/80 dark:text-amber-300 border-amber-200 dark:border-amber-800',
  GENEL: 'bg-sky-100 text-sky-800 dark:bg-sky-950/80 dark:text-sky-300 border-sky-200 dark:border-sky-800',
}

const filteredTemplates = computed(() => {
  if (activeCategory.value === 'ALL') return templates.value
  if (activeCategory.value === 'OTHER') {
    return templates.value.filter((t) => !['LGS', 'TYT', 'AYT', 'KPSS'].includes(getExamType(t)))
  }
  return templates.value.filter((t) => getExamType(t) === activeCategory.value)
})

async function loadTemplates() {
  loading.value = true
  try {
    templates.value = await examsApi.listTemplates()
  } catch {
    ui.notify('Şablonlar yüklenemedi.', 'error')
  } finally {
    loading.value = false
  }
}

async function handleDownloadPdf(tpl) {
  downloadingId.value = tpl.id
  try {
    await omrApi.downloadTemplatePdf(tpl.id, tpl.code, tpl.name)
    ui.notify(`${tpl.name} PDF indirildi.`, 'success')
  } catch {
    ui.notify('PDF oluşturulamadı.', 'error')
  } finally {
    downloadingId.value = null
  }
}

function useTemplateForExam(tpl) {
  router.push({
    name: 'exam-new',
    query: { template_id: String(tpl.id), exam_type: getExamType(tpl) },
  })
}

async function handleDeleteTemplate(tpl) {
  const ok = await ui.confirm({
    title: 'Form Şablonunu Sil',
    message: `"${tpl.name}" şablonunu silmek istediğinize emin misiniz?`,
    detail: Number(tpl.is_system)
      ? 'Bu şablon tüm okullar tarafından görülebilen bir sistem şablonudur ve kalıcı olarak kaldırılacaktır.'
      : 'Bu özel şablon okulunuzdan kalıcı olarak silinecektir.',
    confirmText: 'Şablonu Sil',
    variant: 'danger',
  })
  if (!ok) return
  try {
    await examsApi.deleteTemplate(tpl.id)
    ui.notify('Form şablonu silindi.', 'info')
    await loadTemplates()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Şablon silinemedi.', 'error')
  }
}

function handleSampleUpload(e) {
  const file = e.target.files?.[0]
  if (!file) return
  if (sampleImgUrl.value) URL.revokeObjectURL(sampleImgUrl.value)
  sampleImgUrl.value = URL.createObjectURL(file)
}

function getRelPoint(e) {
  const el = canvasEl.value || e.currentTarget
  const rect = el.getBoundingClientRect()
  const x = Math.max(0, Math.min(1, (e.clientX - rect.left) / rect.width))
  const y = Math.max(0, Math.min(1, (e.clientY - rect.top) / rect.height))
  return { x, y }
}

function clamp(val, min, max) {
  return Math.max(min, Math.min(max, val))
}

function onCanvasPointerDown(e) {
  // Start drawing a new region on empty canvas
  selectedRegionId.value = null
  const pt = getRelPoint(e)
  drawStart.value = pt
  currentRect.value = { x: pt.x, y: pt.y, w: 0, h: 0 }
  interaction.value = { mode: 'draw', startPt: pt }
  e.currentTarget.setPointerCapture?.(e.pointerId)
}

function startMoveRegion(e, region) {
  e.stopPropagation()
  selectedRegionId.value = region.id
  const pt = getRelPoint(e)
  interaction.value = {
    mode: 'move',
    regionId: region.id,
    startPt: pt,
    origRect: { x: region.x, y: region.y, w: region.w, h: region.h },
  }
  canvasEl.value?.setPointerCapture?.(e.pointerId)
}

function startResizeRegion(e, region, handle) {
  e.stopPropagation()
  selectedRegionId.value = region.id
  const pt = getRelPoint(e)
  interaction.value = {
    mode: 'resize',
    regionId: region.id,
    handle,
    startPt: pt,
    origRect: { x: region.x, y: region.y, w: region.w, h: region.h },
  }
  canvasEl.value?.setPointerCapture?.(e.pointerId)
}

function onCanvasPointerMove(e) {
  const act = interaction.value
  if (!act) return
  const pt = getRelPoint(e)

  if (act.mode === 'draw' && drawStart.value) {
    currentRect.value = {
      x: Math.min(drawStart.value.x, pt.x),
      y: Math.min(drawStart.value.y, pt.y),
      w: Math.abs(pt.x - drawStart.value.x),
      h: Math.abs(pt.y - drawStart.value.y),
    }
    return
  }

  const target = regions.value.find((r) => r.id === act.regionId)
  if (!target) return

  const dx = pt.x - act.startPt.x
  const dy = pt.y - act.startPt.y
  const o = act.origRect
  const minW = 0.03
  const minH = 0.025

  if (act.mode === 'move') {
    target.x = clamp(o.x + dx, 0, 1 - o.w)
    target.y = clamp(o.y + dy, 0, 1 - o.h)
    return
  }

  if (act.mode === 'resize') {
    let left = o.x
    let top = o.y
    let right = o.x + o.w
    let bottom = o.y + o.h
    const h = act.handle

    if (h.includes('w')) left = clamp(o.x + dx, 0, right - minW)
    if (h.includes('e')) right = clamp(o.x + o.w + dx, left + minW, 1)
    if (h.includes('n')) top = clamp(o.y + dy, 0, bottom - minH)
    if (h.includes('s')) bottom = clamp(o.y + o.h + dy, top + minH, 1)

    target.x = left
    target.y = top
    target.w = right - left
    target.h = bottom - top
  }
}

function onCanvasPointerUp(e) {
  const act = interaction.value
  if (act?.mode === 'draw' && currentRect.value && currentRect.value.w > 0.025 && currentRect.value.h > 0.02) {
    const newId = Date.now() + Math.floor(Math.random() * 1000)
    const answerCount = regions.value.filter((r) => r.tool === 'answer_block').length
    regions.value.push({
      id: newId,
      tool: activeTool.value,
      title: activeTool.value === 'answer_block' ? `BLOK ${answerCount + 1}` : '',
      ...currentRect.value,
    })
    selectedRegionId.value = newId
  }
  drawStart.value = null
  currentRect.value = null
  interaction.value = null
  if (canvasEl.value?.hasPointerCapture?.(e.pointerId)) {
    canvasEl.value.releasePointerCapture(e.pointerId)
  }
}

function updateSelectedMm(field, rawValue) {
  const r = selectedRegion.value
  if (!r) return
  const val = Number(rawValue)
  if (!Number.isFinite(val)) return
  const pw = Number(editorForm.value.pageWidth) || 210
  const ph = Number(editorForm.value.pageHeight) || 297
  if (field === 'x') r.x = clamp(val / pw, 0, 1 - r.w)
  if (field === 'y') r.y = clamp(val / ph, 0, 1 - r.h)
  if (field === 'w') r.w = clamp(val / pw, 0.03, 1 - r.x)
  if (field === 'h') r.h = clamp(val / ph, 0.025, 1 - r.y)
}

function deleteRegionById(id) {
  regions.value = regions.value.filter((r) => r.id !== id)
  if (selectedRegionId.value === id) selectedRegionId.value = null
}

function handleEditorKeydown(e) {
  if (!editorOpen.value || !selectedRegion.value) return
  if (['INPUT', 'SELECT', 'TEXTAREA'].includes(e.target?.tagName)) return
  const r = selectedRegion.value
  const pw = Number(editorForm.value.pageWidth) || 210
  const ph = Number(editorForm.value.pageHeight) || 297
  const stepMm = e.shiftKey ? 5 : 1

  if (e.key === 'ArrowLeft') {
    e.preventDefault()
    r.x = clamp(r.x - stepMm / pw, 0, 1 - r.w)
  } else if (e.key === 'ArrowRight') {
    e.preventDefault()
    r.x = clamp(r.x + stepMm / pw, 0, 1 - r.w)
  } else if (e.key === 'ArrowUp') {
    e.preventDefault()
    r.y = clamp(r.y - stepMm / ph, 0, 1 - r.h)
  } else if (e.key === 'ArrowDown') {
    e.preventDefault()
    r.y = clamp(r.y + stepMm / ph, 0, 1 - r.h)
  } else if (e.key === 'Delete' || e.key === 'Backspace') {
    e.preventDefault()
    deleteRegionById(r.id)
  }
}

async function saveCustomTemplate() {
  if (!editorForm.value.name || !editorForm.value.code) {
    ui.notify('Şablon adı ve kodu zorunludur.', 'warning')
    return
  }
  const pw = Number(editorForm.value.pageWidth)
  const ph = Number(editorForm.value.pageHeight)
  const opts = editorForm.value.options.split(',').map((s) => s.trim().toUpperCase()).filter(Boolean)
  const qPerBlock = Number(editorForm.value.questionsPerBlock)

  const fields = []
  const stReg = regions.value.find((r) => r.tool === 'student_no')
  if (stReg) {
    fields.push({
      type: 'student_no',
      digits: 8,
      origin: { x: round1(stReg.x * pw), y: round1(stReg.y * ph) },
      bubbleRadius: 2.0,
      bubbleGap: { x: round1((stReg.w * pw) / 8), y: round1((stReg.h * ph) / 10) },
    })
  }
  const bkReg = regions.value.find((r) => r.tool === 'booklet')
  if (bkReg) {
    fields.push({
      type: 'booklet',
      options: ['A', 'B', 'C', 'D'],
      origin: { x: round1(bkReg.x * pw), y: round1(bkReg.y * ph) },
      bubbleRadius: 2.2,
      bubbleGap: { x: round1((bkReg.w * pw) / 4), y: 6 },
    })
  }

  const answerRegs = regions.value.filter((r) => r.tool === 'answer_block')
  if (answerRegs.length > 0) {
    let cursor = 1
    const blocks = answerRegs.map((reg, idx) => {
      const from = cursor
      const to = cursor + qPerBlock - 1
      cursor = to + 1
      return {
        title: reg.title?.trim() || `BLOK ${idx + 1} (${from}–${to})`,
        from,
        to,
        origin: { x: round1(reg.x * pw), y: round1(reg.y * ph) },
      }
    })
    const first = answerRegs[0]
    fields.push({
      type: 'answers',
      from: 1,
      to: cursor - 1,
      options: opts,
      bubbleRadius: 1.9,
      bubbleGap: {
        x: round1((first.w * pw) / Math.max(1, opts.length)),
        y: round1((first.h * ph) / Math.max(1, qPerBlock)),
      },
      blocks,
    })
  } else {
    ui.notify('En az bir cevap bloğu çizmeniz gerekir.', 'warning')
    return
  }

  saving.value = true
  try {
    await examsApi.createTemplate({
      name: editorForm.value.name,
      code: editorForm.value.code,
      definition: {
        id: editorForm.value.code,
        examType: editorForm.value.examType.toUpperCase(),
        name: editorForm.value.name,
        questionCount: answerRegs.length * qPerBlock,
        page: { width: pw, height: ph, unit: 'mm' },
        anchors: [
          { id: 'TL', x: 10, y: 10, size: 8 },
          { id: 'TR', x: pw - 10, y: 10, size: 8 },
          { id: 'BL', x: 10, y: ph - 10, size: 8 },
          { id: 'BR', x: pw - 10, y: ph - 10, size: 8 },
        ],
        fields,
        thresholds: {
          marked: Number(editorForm.value.marked),
          blank: Number(editorForm.value.blank),
          doubleDiff: Number(editorForm.value.doubleDiff),
        },
      },
    })
    ui.notify('Yeni optik form şablonu kaydedildi.', 'success')
    editorOpen.value = false
    regions.value = []
    await loadTemplates()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Şablon kaydedilemedi.', 'error')
  } finally {
    saving.value = false
  }
}

function round1(v) {
  return Math.round(v * 10) / 10
}

onMounted(() => {
  loadTemplates()
  window.addEventListener('keydown', handleEditorKeydown)
})

onUnmounted(() => {
  window.removeEventListener('keydown', handleEditorKeydown)
})
</script>

<template>
  <div class="space-y-6">
    <!-- Top Header & Category Filter -->
    <div class="flex flex-wrap items-center justify-between gap-4">
      <div>
        <h2 class="text-xl font-extrabold tracking-tight text-slate-900 dark:text-white">
          Optik Form Şablonları
        </h2>
        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
          Resmi <strong>LGS (90 soru)</strong>, <strong>TYT (120 soru)</strong> ve <strong>AYT (160 soru)</strong> yazdırılabilir optik formlarını indirin veya kendi şablonunuzu çizin.
        </p>
      </div>
      <button
        v-if="auth.hasRole(['super_admin', 'school_admin'])"
        type="button"
        class="btn-primary text-xs"
        @click="editorOpen = !editorOpen"
      >
        <Plus class="h-4 w-4" />
        <span>{{ editorOpen ? 'Editörü Kapat' : 'Özel Şablon Çiz' }}</span>
      </button>
    </div>

    <!-- Category Pills -->
    <div class="flex flex-wrap gap-2">
      <button
        v-for="cat in [
          { id: 'ALL', label: 'Tümü' },
          { id: 'LGS', label: 'LGS (90 Soru · 4 Şık)' },
          { id: 'TYT', label: 'TYT (120 Soru · 5 Şık)' },
          { id: 'AYT', label: 'AYT (160 Soru · 5 Şık)' },
          { id: 'KPSS', label: 'KPSS (120 Soru · 5 Şık)' },
          { id: 'OTHER', label: 'Standart / Özel' },
        ]"
        :key="cat.id"
        type="button"
        :class="[
          'rounded-2xl px-4 py-2 text-xs font-bold transition-all duration-200',
          activeCategory === cat.id
            ? 'bg-gradient-to-r from-brand-600 to-indigo-500 text-white shadow-md shadow-brand-600/20'
            : 'border border-slate-200 bg-white text-slate-600 hover:border-brand-300 hover:text-brand-700 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300',
        ]"
        @click="activeCategory = cat.id"
      >
        {{ cat.label }}
      </button>
    </div>

    <!-- Visual Template Editor -->
    <div v-if="editorOpen" class="card animate-fade-up space-y-5 p-5">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-base font-bold text-slate-900 dark:text-white">Görsel Şablon Editörü</h3>
        <span
          v-if="auth.role === 'super_admin'"
          class="inline-flex items-center gap-1.5 rounded-[4px] border border-[#0067c0]/30 bg-[#eff6fc] px-2.5 py-1 text-[11px] font-semibold text-[#0067c0] dark:border-[#60cdff]/30 dark:bg-[#0067c0]/20 dark:text-[#60cdff]"
        >
          <Lock class="h-3.5 w-3.5" /> Genel Sistem Şablonu (Tüm okullar görür, okullar silemez)
        </span>
        <span
          v-else
          class="inline-flex items-center gap-1.5 rounded-[4px] border border-amber-300 bg-amber-50 px-2.5 py-1 text-[11px] font-semibold text-amber-800 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-300"
        >
          <Building2 class="h-3.5 w-3.5" /> Okula Özel Şablon (Yalnızca kendi okulunuz görür)
        </span>
      </div>
      <div class="grid gap-3 sm:grid-cols-4">
        <input v-model="editorForm.name" placeholder="Şablon Adı (örn: 60 Soru Deneme)" class="input-field sm:col-span-2" />
        <input v-model="editorForm.code" placeholder="Kod (örn: ozel-60q)" class="input-field" />
        <select v-model="editorForm.examType" class="input-field">
          <option value="LGS">LGS</option>
          <option value="TYT">TYT</option>
          <option value="AYT">AYT</option>
          <option value="KPSS">KPSS</option>
          <option value="ozel">Özel</option>
        </select>
      </div>

      <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-slate-50 p-3 dark:bg-slate-800/60">
        <div class="flex flex-wrap items-center gap-2">
          <span class="text-xs font-bold text-slate-500">Çizim Aracı:</span>
          <button
            v-for="tool in [
              { id: 'student_no', label: 'Öğrenci No Bloğu', color: 'bg-sky-600' },
              { id: 'booklet', label: 'Kitapçık Bloğu', color: 'bg-amber-600' },
              { id: 'answer_block', label: 'Cevap Bloğu', color: 'bg-emerald-600' },
            ]"
            :key="tool.id"
            type="button"
            :class="[
              'rounded-xl px-3 py-1.5 text-xs font-semibold transition',
              activeTool === tool.id ? `${tool.color} text-white` : 'bg-white text-slate-700 dark:bg-slate-900 dark:text-slate-300',
            ]"
            @click="activeTool = tool.id"
          >
            {{ tool.label }}
          </button>
        </div>

        <label class="btn-secondary cursor-pointer py-1.5 text-xs">
          <Upload class="h-4 w-4" /> Örnek Form Görseli Yükle
          <input type="file" class="hidden" accept="image/*" @change="handleSampleUpload" />
        </label>
      </div>

      <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-2 lg:col-span-2">
          <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-500 dark:text-slate-400">
            <span class="inline-flex items-center gap-1.5">
              <Move class="h-3.5 w-3.5 text-[#0067c0] dark:text-[#60cdff]" />
              Boş alana sürükleyerek yeni blok çizin; mevcut blokları tıklayıp <strong>taşıyın</strong> veya kenar/köşe tutamaçlarından <strong>boyutlandırın</strong>.
            </span>
            <span class="hidden sm:inline">Ok tuşları: 1mm · Shift+Ok: 5mm</span>
          </div>

          <div
            ref="canvasEl"
            class="relative mx-auto aspect-[210/297] w-full max-w-[460px] touch-none select-none overflow-hidden rounded-[6px] border-2 border-dashed border-slate-300 bg-white shadow-inner dark:border-slate-700"
            @pointerdown="onCanvasPointerDown"
            @pointermove="onCanvasPointerMove"
            @pointerup="onCanvasPointerUp"
          >
            <img v-if="sampleImgUrl" :src="sampleImgUrl" alt="Örnek Form" class="pointer-events-none h-full w-full object-contain" />
            <div v-else class="pointer-events-none flex h-full items-center justify-center p-6 text-center text-xs text-slate-400">
              Örnek bir optik form görseli yükleyin veya doğrudan A4 alanı üzerine sürükleyerek baloncuk bloklarını çizin.
            </div>

            <!-- Interactive Draggable & Resizable Regions -->
            <div
              v-for="r in regions"
              :key="r.id"
              :style="{ left: `${r.x * 100}%`, top: `${r.y * 100}%`, width: `${r.w * 100}%`, height: `${r.h * 100}%` }"
              :class="[
                'group absolute cursor-move border-2 transition-shadow',
                r.tool === 'student_no'
                  ? 'border-sky-500 bg-sky-500/15'
                  : r.tool === 'booklet'
                    ? 'border-amber-500 bg-amber-500/15'
                    : 'border-emerald-500 bg-emerald-500/15',
                selectedRegionId === r.id ? 'z-20 ring-2 ring-[#0067c0] ring-offset-1' : 'z-10 hover:ring-1 hover:ring-[#0067c0]/60',
              ]"
              @pointerdown="startMoveRegion($event, r)"
            >
              <div class="pointer-events-none flex items-center justify-between gap-1 bg-slate-900/85 px-1.5 py-0.5 text-[10px] font-semibold text-white">
                <span class="truncate">{{ r.title || TOOL_LABELS[r.tool] || r.tool }}</span>
                <span class="shrink-0 font-mono text-[9px] opacity-80">
                  {{ Math.round(r.w * editorForm.pageWidth) }}×{{ Math.round(r.h * editorForm.pageHeight) }}
                </span>
              </div>

              <!-- 8 Resize Handles (Corners & Edges) -->
              <template v-if="selectedRegionId === r.id">
                <span
                  v-for="h in RESIZE_HANDLES"
                  :key="h.id"
                  :class="[
                    'absolute z-30 h-3 w-3 rounded-[2px] border border-[#0067c0] bg-white shadow-sm transition-transform hover:scale-125',
                    h.cls,
                  ]"
                  @pointerdown="startResizeRegion($event, r, h.id)"
                />
              </template>
            </div>

            <div
              v-if="currentRect"
              :style="{ left: `${currentRect.x * 100}%`, top: `${currentRect.y * 100}%`, width: `${currentRect.w * 100}%`, height: `${currentRect.h * 100}%` }"
              class="pointer-events-none absolute z-30 border-2 border-dashed border-[#0067c0] bg-[#0067c0]/10"
            />
          </div>
        </div>

        <div class="space-y-3">
          <div class="grid grid-cols-2 gap-2">
            <div>
              <label class="block text-[10px] font-bold text-slate-500">Şıklar</label>
              <input v-model="editorForm.options" class="input-field py-1.5 text-xs" placeholder="A,B,C,D,E" />
            </div>
            <div>
              <label class="block text-[10px] font-bold text-slate-500">Blok Başına Soru</label>
              <input v-model.number="editorForm.questionsPerBlock" type="number" min="5" max="50" class="input-field py-1.5 text-xs" />
            </div>
          </div>

          <!-- Precision mm Inspector for Selected Region -->
          <div
            v-if="selectedRegion"
            class="space-y-2.5 rounded-[6px] border border-[#0067c0]/35 bg-[#eff6fc]/60 p-3 dark:border-[#60cdff]/35 dark:bg-[#0067c0]/15"
          >
            <div class="flex items-center justify-between text-xs font-semibold text-[#005a9e] dark:text-[#60cdff]">
              <span>Seçili Blok: {{ TOOL_LABELS[selectedRegion.tool] || selectedRegion.tool }}</span>
              <button
                type="button"
                class="text-rose-600 hover:underline dark:text-rose-400"
                @click="deleteRegionById(selectedRegion.id)"
              >
                Sil
              </button>
            </div>

            <div v-if="selectedRegion.tool === 'answer_block'">
              <label class="mb-0.5 block text-[10px] font-semibold text-slate-500">Blok Başlığı (Ders Adı)</label>
              <input v-model="selectedRegion.title" class="input-field py-1 text-xs" placeholder="Örn: TÜRKÇE, MATEMATİK" />
            </div>

            <div class="grid grid-cols-2 gap-2">
              <div>
                <label class="mb-0.5 block text-[10px] font-semibold text-slate-500">X Konum (mm)</label>
                <input
                  type="number"
                  step="0.5"
                  :value="round1(selectedRegion.x * editorForm.pageWidth)"
                  class="input-field py-1 font-mono text-xs"
                  @input="updateSelectedMm('x', $event.target.value)"
                />
              </div>
              <div>
                <label class="mb-0.5 block text-[10px] font-semibold text-slate-500">Y Konum (mm)</label>
                <input
                  type="number"
                  step="0.5"
                  :value="round1(selectedRegion.y * editorForm.pageHeight)"
                  class="input-field py-1 font-mono text-xs"
                  @input="updateSelectedMm('y', $event.target.value)"
                />
              </div>
              <div>
                <label class="mb-0.5 block text-[10px] font-semibold text-slate-500">Genişlik (mm)</label>
                <input
                  type="number"
                  step="0.5"
                  min="6"
                  :value="round1(selectedRegion.w * editorForm.pageWidth)"
                  class="input-field py-1 font-mono text-xs"
                  @input="updateSelectedMm('w', $event.target.value)"
                />
              </div>
              <div>
                <label class="mb-0.5 block text-[10px] font-semibold text-slate-500">Yükseklik (mm)</label>
                <input
                  type="number"
                  step="0.5"
                  min="6"
                  :value="round1(selectedRegion.h * editorForm.pageHeight)"
                  class="input-field py-1 font-mono text-xs"
                  @input="updateSelectedMm('h', $event.target.value)"
                />
              </div>
            </div>
          </div>

          <h4 class="text-xs font-bold uppercase tracking-wide text-slate-500">Tanımlanan Bloklar ({{ regions.length }})</h4>
          <div class="max-h-56 space-y-1.5 overflow-y-auto">
            <div
              v-for="(r, idx) in regions"
              :key="r.id"
              :class="[
                'flex cursor-pointer items-center justify-between rounded-[5px] border px-3 py-2 text-xs transition',
                selectedRegionId === r.id
                  ? 'border-[#0067c0] bg-[#eff6fc] dark:border-[#60cdff] dark:bg-[#0067c0]/20'
                  : 'border-slate-200 hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800/50',
              ]"
              @click="selectedRegionId = r.id"
            >
              <div class="min-w-0">
                <div class="truncate font-semibold text-slate-800 dark:text-slate-100">
                  {{ idx + 1 }}. {{ r.title || TOOL_LABELS[r.tool] || r.tool }}
                </div>
                <div class="font-mono text-[10px] text-slate-500">
                  X:{{ round1(r.x * editorForm.pageWidth) }} Y:{{ round1(r.y * editorForm.pageHeight) }} ·
                  {{ round1(r.w * editorForm.pageWidth) }}×{{ round1(r.h * editorForm.pageHeight) }} mm
                </div>
              </div>
              <button type="button" class="rounded p-1 text-rose-500 hover:bg-rose-50 hover:text-rose-700" @click.stop="deleteRegionById(r.id)">
                <Trash2 class="h-3.5 w-3.5" />
              </button>
            </div>
          </div>
          <button type="button" class="btn-primary w-full" :disabled="saving" @click="saveCustomTemplate">
            <Save class="h-4 w-4" /> {{ saving ? 'Kaydediliyor...' : 'Şablonu Kaydet' }}
          </button>
        </div>
      </div>
    </div>

    <!-- Template Cards Grid with Live Mini Blueprint SVG -->
    <div v-if="loading" class="grid gap-5 md:grid-cols-2">
      <div v-for="i in 4" :key="i" class="card h-64 animate-pulse p-5" />
    </div>

    <div v-else class="grid gap-5 md:grid-cols-2">
      <div
        v-for="(tpl, idx) in filteredTemplates"
        :key="tpl.id"
        :class="['card-interactive animate-fade-up flex flex-col justify-between gap-4 p-5', `stagger-${(idx % 4) + 1}`]"
      >
        <div class="flex gap-4">
          <!-- Live Mini A4 Optical Blueprint SVG -->
          <div class="hidden w-28 shrink-0 overflow-hidden rounded-xl border border-slate-200 bg-white p-1 shadow-inner dark:border-slate-700 sm:block">
            <svg viewBox="0 0 210 297" class="h-full w-full">
              <rect x="0" y="0" width="210" height="297" fill="#ffffff" />
              <!-- 4 corner anchors -->
              <rect x="6" y="6" width="8" height="8" fill="#0f172a" />
              <rect x="196" y="6" width="8" height="8" fill="#0f172a" />
              <rect x="6" y="283" width="8" height="8" fill="#0f172a" />
              <rect x="196" y="283" width="8" height="8" fill="#0f172a" />
              <!-- Header + Student no + Booklet schematic -->
              <rect x="18" y="14" width="174" height="14" rx="2" fill="#e2e8f0" />
              <rect x="16" y="32" width="56" height="58" rx="2" fill="#e0e7ff" stroke="#6366f1" stroke-width="1" />
              <rect x="80" y="34" width="38" height="16" rx="2" fill="#fef3c7" stroke="#f59e0b" stroke-width="1" />
              <rect x="80" y="54" width="112" height="36" rx="2" fill="#f1f5f9" />
              <!-- Real blocks from template definition -->
              <rect
                v-for="(blk, bi) in getBlocks(tpl)"
                :key="bi"
                :x="Math.max(14, (blk.origin?.x || 22) - 9)"
                :y="Math.max(96, (blk.origin?.y || 105) - 7)"
                :width="Math.max(28, (getOptions(tpl).length - 1) * (getAnswersField(tpl)?.bubbleGap?.x || 5.8) + 14)"
                :height="Math.max(20, ((blk.to - blk.from) * (blk.gapY || getAnswersField(tpl)?.bubbleGap?.y || 6)) + 11)"
                rx="2"
                fill="#ecfdf5"
                stroke="#10b981"
                stroke-width="1.2"
              />
            </svg>
          </div>

          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
              <span :class="['rounded-lg border px-2.5 py-0.5 text-[11px] font-extrabold tracking-wide', badgeStyle[getExamType(tpl)] || badgeStyle.GENEL]">
                {{ getExamType(tpl) }}
              </span>
              <span class="rounded-lg bg-slate-100 px-2 py-0.5 font-mono text-[11px] font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                {{ getQuestionCount(tpl) }} Soru · {{ getOptions(tpl).length }} Şık ({{ getOptions(tpl)[0] }}–{{ getOptions(tpl)[getOptions(tpl).length - 1] }})
              </span>
              <span
                v-if="Number(tpl.is_system)"
                class="inline-flex items-center gap-1 rounded-[4px] border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300"
                title="Süper Admin tarafından yayınlanan genel şablon — okullar tarafından silinemez"
              >
                <Lock class="h-3 w-3" /> Genel Şablon
              </span>
              <span
                v-else
                class="inline-flex items-center gap-1 rounded-[4px] border border-amber-200 bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-800 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-300"
              >
                <Building2 class="h-3 w-3" /> {{ tpl.school_name && auth.role === 'super_admin' ? tpl.school_name : 'Okul Özel' }}
              </span>
            </div>

            <h3 class="mt-2.5 text-base font-extrabold text-slate-900 dark:text-white">{{ tpl.name }}</h3>
            <p class="mt-1 text-xs leading-relaxed text-slate-500 dark:text-slate-400">
              {{ tpl.definition?.description || `${tpl.definition?.page?.width || 210}×${tpl.definition?.page?.height || 297} mm A4 standart optik form.` }}
            </p>

            <!-- Subject block chips -->
            <div v-if="getBlocks(tpl).length" class="mt-3 flex flex-wrap gap-1.5">
              <span
                v-for="(blk, bi) in getBlocks(tpl)"
                :key="bi"
                class="rounded-lg bg-slate-100 px-2 py-1 text-[10px] font-bold text-slate-700 dark:bg-slate-800 dark:text-slate-300"
              >
                {{ blk.title ? `${blk.title} (1–${blk.to - blk.from + 1})` : `S${blk.from}–${blk.to}` }}
              </span>
            </div>
          </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 border-t border-slate-100 pt-3.5 dark:border-slate-800">
          <button
            type="button"
            class="btn-secondary flex-1 py-2 text-xs"
            :disabled="downloadingId === tpl.id"
            @click="handleDownloadPdf(tpl)"
          >
            <Download class="h-4 w-4" />
            <span>{{ downloadingId === tpl.id ? 'PDF Hazırlanıyor...' : 'Yazdırılabilir PDF İndir' }}</span>
          </button>
          <button
            v-if="auth.role !== 'super_admin'"
            type="button"
            class="btn-primary flex-1 py-2 text-xs"
            @click="useTemplateForExam(tpl)"
          >
            <ScanLine class="h-4 w-4" />
            <span>Bu Şablonla Sınav Aç</span>
            <ArrowRight class="h-3.5 w-3.5" />
          </button>
          <button
            v-if="tpl.can_delete"
            type="button"
            class="inline-flex items-center justify-center gap-1 rounded-[4px] border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700 transition hover:bg-rose-100 dark:border-rose-900 dark:bg-rose-950/50 dark:text-rose-300 dark:hover:bg-rose-950"
            title="Şablonu Sil"
            @click="handleDeleteTemplate(tpl)"
          >
            <Trash2 class="h-4 w-4" />
            <span>Sil</span>
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
