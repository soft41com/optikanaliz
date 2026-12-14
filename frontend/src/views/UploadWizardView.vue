<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { examsApi } from '@/api/exams'
import { omrApi } from '@/api/omr'
import { createOmrEngine } from '@/omr/engine'
import { fileToImageData, rasterizePdfPages } from '@/omr/pdfRasterizer'
import { useCamera } from '@/composables/useCamera'
import { useOfflineQueue } from '@/composables/useOfflineQueue'
import { useUiStore } from '@/stores/ui'
import {
  Upload,
  Camera,
  CameraOff,
  CheckCircle2,
  AlertTriangle,
  ArrowRight,
  KeyRound,
  Trash2,
  Loader2,
  WifiOff,
  CloudUpload,
  Eye,
  ChevronDown,
  ChevronUp,
} from 'lucide-vue-next'

const route = useRoute()
const router = useRouter()
const ui = useUiStore()
const camera = useCamera()

const examId = Number(route.params.id)
const offlineQueue = useOfflineQueue(examId)
const exam = ref(null)
const template = ref(null)
const loading = ref(true)
const processing = ref(false)
const saving = ref(false)
const progress = ref({ done: 0, total: 0, label: '' })
const scannedItems = ref([])
const videoRef = ref(null)
const engineMode = ref('')
const answerKeyMode = ref(false)
const keyBooklet = ref('A')
const expandedItemId = ref(null)

const engine = createOmrEngine()

function groupScannedAnswers(answers) {
  const sections = Array.isArray(exam.value?.sections) && exam.value.sections.length > 0
    ? exam.value.sections.map((s) => ({
        title: s.subject_name || 'Genel',
        from: Number(s.from_q),
        to: Number(s.to_q),
      }))
    : ((template.value?.definition?.fields || []).find((f) => f.type === 'answers')?.blocks || []).map((b, i) => ({
        title: b.title || `Bölüm ${i + 1}`,
        from: Number(b.from),
        to: Number(b.to),
      }))

  if (!sections.length) {
    return [{ title: 'Tüm Sorular', items: answers.map((a) => ({ ...a, displayNo: a.q })) }]
  }

  return sections
    .map((sec) => ({
      title: sec.title,
      items: answers
        .filter((a) => a.q >= sec.from && a.q <= sec.to)
        .map((a) => ({ ...a, displayNo: a.q - sec.from + 1 })),
    }))
    .filter((g) => g.items.length > 0)
}

function formatMarked(ans) {
  if (ans.state === 'BLANK') return '—'
  if (Array.isArray(ans.marked)) return ans.marked.join(',')
  return ans.marked || '—'
}

const issueCount = computed(() =>
  scannedItems.value.filter(
    (item) =>
      !item.result.studentNo?.value ||
      item.result.quality?.alignment !== 'ok' ||
      item.result.answers.some((a) => a.state === 'MULTI' || a.state === 'UNCERTAIN')
  ).length
)

async function loadExamAndTemplate() {
  loading.value = true
  try {
    exam.value = await examsApi.getExam(examId)
    if (exam.value.template_id) {
      template.value = await examsApi.getTemplate(exam.value.template_id)
    } else {
      const list = await examsApi.listTemplates()
      template.value = list[0] || null
    }
    engineMode.value = await engine.init()
    // Restore any unfinished/offline scans from IndexedDB so page refresh never loses progress
    const savedQueue = await offlineQueue.listQueuedForExam(examId)
    if (savedQueue.length > 0) {
      scannedItems.value = savedQueue.map((q) => ({
        id: `idb_${q.id}`,
        queueId: q.id,
        fileName: q.fileName,
        blob: q.blob,
        previewUrl: q.previewUrl,
        result: q.result,
      }))
      ui.notify(`Yerel kuyruktan ${savedQueue.length} tamamlanmamış okuma geri yüklendi.`, 'info')
    }
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Sınav veya şablon yüklenemedi.', 'error')
  } finally {
    loading.value = false
  }
}

async function processFiles(fileList) {
  if (!template.value) {
    ui.notify('Bu sınava bağlı bir optik form şablonu yok.', 'error')
    return
  }
  const files = Array.from(fileList || [])
  if (!files.length) return

  processing.value = true
  progress.value = { done: 0, total: files.length, label: 'Dosyalar hazırlanıyor...' }

  try {
    for (const file of files) {
      const isPdf = file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf')
      if (isPdf) {
        for await (const page of rasterizePdfPages(file)) {
          progress.value.label = `${file.name} – Sayfa ${page.pageIndex + 1}/${page.totalPages} okunuyor...`
          const result = await engine.read(page.imageData, template.value, {
            pageIndex: page.pageIndex,
            questionCount: exam.value.question_count,
          })
          const fName = `${file.name} (S.${page.pageIndex + 1})`
          const qId = await offlineQueue.enqueueScan({
            examId,
            fileName: fName,
            blob: page.blob,
            previewUrl: page.previewUrl,
            result,
          })
          scannedItems.value.push({
            id: `idb_${qId}`,
            queueId: qId,
            fileName: fName,
            blob: page.blob,
            previewUrl: page.previewUrl,
            result,
          })
        }
      } else {
        progress.value.label = `${file.name} okunuyor...`
        const { imageData, previewUrl } = await fileToImageData(file)
        const result = await engine.read(imageData, template.value, {
          pageIndex: 0,
          questionCount: exam.value.question_count,
        })
        const qId = await offlineQueue.enqueueScan({
          examId,
          fileName: file.name,
          blob: file,
          previewUrl,
          result,
        })
        scannedItems.value.push({
          id: `idb_${qId}`,
          queueId: qId,
          fileName: file.name,
          blob: file,
          previewUrl,
          result,
        })
      }
      progress.value.done++
    }
    ui.notify(`${scannedItems.value.length} form başarıyla okundu.`, 'success')
  } catch (err) {
    ui.notify('Okuma hatası: ' + (err?.message || 'Bilinmeyen hata'), 'error')
  } finally {
    processing.value = false
    progress.value.label = ''
  }
}

async function onFileInputChange(event) {
  const input = event.target
  await processFiles(input.files)
  input.value = ''
}

async function removeScannedItem(idx) {
  const [removed] = scannedItems.value.splice(idx, 1)
  if (removed?.queueId) {
    await offlineQueue.removeQueued(removed.queueId)
  }
}

async function toggleCamera() {
  if (camera.active.value) {
    camera.stop()
  } else {
    await camera.start(videoRef.value)
  }
}

async function captureFromCamera() {
  const frame = await camera.captureFrame(videoRef.value)
  if (!frame || !template.value) return
  processing.value = true
  try {
    const result = await engine.read(frame.imageData, template.value, {
      pageIndex: scannedItems.value.length,
      questionCount: exam.value.question_count,
    })
    scannedItems.value.unshift({
      id: `${Date.now()}_${Math.random()}`,
      fileName: `Kamera_${new Date().toLocaleTimeString('tr-TR')}.jpg`,
      blob: frame.blob,
      previewUrl: frame.previewUrl,
      result,
    })
    ui.notify('Form kameradan okundu!', 'success')
  } catch (err) {
    ui.notify('Kamera görüntüsü okunamadı: ' + err.message, 'error')
  } finally {
    processing.value = false
  }
}

async function saveBatch() {
  if (!scannedItems.value.length) return
  saving.value = true

  try {
    if (answerKeyMode.value) {
      const first = scannedItems.value[0]
      const questions = first.result.answers
        .filter((a) => a.state === 'MARKED' && typeof a.marked === 'string')
        .map((a) => ({ q_no: a.q, correct_option: a.marked }))
      await examsApi.updateAnswerKey(examId, {
        booklet: keyBooklet.value,
        questions,
      })
      ui.notify(`${keyBooklet.value} kitapçığı cevap anahtarı optik formdan kaydedildi!`, 'success')
      router.push(`/exams/${examId}`)
      return
    }

    const bulkPayload = []
    for (let i = 0; i < scannedItems.value.length; i++) {
      const item = scannedItems.value[i]
      progress.value = { done: i + 1, total: scannedItems.value.length, label: `${item.fileName} yükleniyor...` }
      const fileToSend = item.blob instanceof File
        ? item.blob
        : new File([item.blob], item.fileName.replace(/[^a-zA-Z0-9._-]/g, '_') + '.jpg', { type: 'image/jpeg' })
      const uploaded = await omrApi.uploadFile(examId, fileToSend, 1)
      bulkPayload.push({
        ...item.result,
        upload_id: uploaded.id,
      })
    }

    const saved = await omrApi.bulkSaveResults(examId, bulkPayload)
    for (const item of scannedItems.value) {
      if (item.queueId) await offlineQueue.removeQueued(item.queueId)
    }
    ui.notify(
      `${saved.saved_count} form kaydedildi (${saved.needs_review_count} doğrulama bekliyor).`,
      saved.needs_review_count > 0 ? 'warning' : 'success'
    )
    router.push(`/exams/${examId}/review`)
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Kaydetme sırasında hata oluştu.', 'error')
  } finally {
    saving.value = false
    progress.value.label = ''
  }
}

onMounted(loadExamAndTemplate)
onBeforeUnmount(() => {
  camera.stop()
  engine.dispose()
})
</script>

<template>
  <div v-if="loading" class="card p-8 text-center text-sm text-slate-400">Yükleniyor...</div>

  <div v-else-if="exam" class="space-y-5">
    <!-- Offline warning banner -->
    <div
      v-if="!offlineQueue.isOnline.value"
      class="flex items-center justify-between gap-3 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-xs font-medium text-amber-900 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-200"
      role="status"
    >
      <div class="flex items-center gap-2">
        <WifiOff class="h-4 w-4 shrink-0" />
        <span>Çevrimdışı mod aktif: Form okumaları cihazınızda (IndexedDB) güvenle saklanır, bağlantı gelince otomatik senkronize edilir.</span>
      </div>
      <span class="rounded-full bg-amber-200 px-2.5 py-0.5 font-bold dark:bg-amber-900">{{ offlineQueue.pendingCount.value }} kuyrukta</span>
    </div>

    <!-- Top bar -->
    <div class="card flex flex-wrap items-center justify-between gap-3 p-5">
      <div>
        <div class="flex items-center gap-2">
          <span class="rounded bg-brand-50 px-2 py-0.5 text-xs font-bold text-brand-700 dark:bg-brand-950/60 dark:text-brand-300">
            OMR Okuma
          </span>
          <span class="text-xs text-slate-500">Motor: {{ engineMode }}</span>
        </div>
        <h2 class="mt-1 text-lg font-bold text-slate-900 dark:text-white">{{ exam.name }}</h2>
        <div class="mt-1 flex flex-wrap items-center gap-2 text-xs text-slate-500">
          <span>
            Şablon:
            <strong class="text-slate-800 dark:text-slate-200">{{ template?.name || 'Seçilmedi' }}</strong>
            <span
              v-if="template?.code"
              class="ml-1 rounded bg-slate-200 px-1.5 py-0.5 font-mono text-[11px] font-bold uppercase text-slate-700 dark:bg-slate-800 dark:text-slate-200"
            >
              {{ template.code }}
            </span>
          </span>
          <span>·</span>
          <span>
            Sınav Soru Sayısı:
            <strong class="text-slate-800 dark:text-slate-200">{{ exam.question_count }} Soru</strong>
          </span>
        </div>
        <p class="mt-1 text-[11px] text-amber-600 dark:text-amber-400">
          Yüklediğiniz optik formun sağ üst köşesindeki şablon kodunun
          <strong class="font-mono uppercase">{{ template?.code || '—' }}</strong> ile eşleştiğinden emin olun (sınavda tanımlı ilk {{ exam.question_count }} soru okunur).
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <label class="inline-flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-xs font-medium dark:border-slate-700">
          <input v-model="answerKeyMode" type="checkbox" class="rounded text-brand-600" />
          <KeyRound class="h-3.5 w-3.5 text-amber-500" />
          <span>Cevap Anahtarı Olarak Oku</span>
        </label>
        <select v-if="answerKeyMode" v-model="keyBooklet" class="input-field w-20 py-1.5 text-xs">
          <option v-for="b in exam.booklets" :key="b.id" :value="b.code">{{ b.code }}</option>
        </select>
        <RouterLink :to="`/exams/${examId}/review`" class="btn-secondary text-xs">
          Doğrulama Ekranı <ArrowRight class="h-4 w-4" />
        </RouterLink>
      </div>
    </div>

    <!-- Upload & Camera cards -->
    <div class="grid gap-5 lg:grid-cols-2">
      <!-- Drag & drop -->
      <label
        class="card flex cursor-pointer flex-col items-center justify-center border-2 border-dashed border-slate-300 p-8 text-center transition hover:border-brand-500 hover:bg-brand-50/20 dark:border-slate-700"
        @dragover.prevent
        @drop.prevent="processFiles($event.dataTransfer.files)"
      >
        <Upload class="h-10 w-10 text-brand-600" />
        <span class="mt-3 text-sm font-bold text-slate-800 dark:text-slate-100">
          Optik Formları Sürükleyip Bırakın veya Seçin
        </span>
        <span class="mt-1 text-xs text-slate-500">
          Çoklu JPG, PNG veya çok sayfalı PDF (her sayfa 1 öğrenci formu olarak okunur)
        </span>
        <input
          type="file"
          multiple
          accept=".jpg,.jpeg,.png,.pdf"
          class="hidden"
          :disabled="processing"
          @change="onFileInputChange"
        />
      </label>

      <!-- Live Camera Scanner -->
      <div class="card flex flex-col justify-between p-5">
        <div class="flex items-center justify-between">
          <div>
            <h3 class="text-sm font-bold text-slate-900 dark:text-white">Telefon / Web Kamerası ile Tara</h3>
            <p class="text-xs text-slate-500">4 köşe siyah karesini yeşil kılavuz çerçeveye hizalayın.</p>
          </div>
          <button type="button" class="btn-secondary text-xs" @click="toggleCamera">
            <CameraOff v-if="camera.active.value" class="h-4 w-4 text-rose-500" />
            <Camera v-else class="h-4 w-4 text-brand-600" />
            <span>{{ camera.active.value ? 'Kamerayı Kapat' : 'Kamerayı Aç' }}</span>
          </button>
        </div>

        <div v-if="camera.error.value" class="mt-3 rounded-lg bg-rose-50 p-2.5 text-xs text-rose-700 dark:bg-rose-950/60 dark:text-rose-200">
          {{ camera.error.value }}
        </div>

        <div v-show="camera.active.value" class="relative mt-3 overflow-hidden rounded-lg bg-black">
          <video ref="videoRef" playsinline muted class="aspect-[3/4] w-full object-cover" />
          <!-- Alignment guide overlay -->
          <div class="pointer-events-none absolute inset-4 rounded-lg border-2 border-emerald-400/90 shadow-[0_0_0_9999px_rgba(0,0,0,0.28)]">
            <div class="absolute left-2 top-2 h-5 w-5 border-l-4 border-t-4 border-emerald-400" />
            <div class="absolute right-2 top-2 h-5 w-5 border-r-4 border-t-4 border-emerald-400" />
            <div class="absolute bottom-2 left-2 h-5 w-5 border-b-4 border-l-4 border-emerald-400" />
            <div class="absolute bottom-2 right-2 h-5 w-5 border-b-4 border-r-4 border-emerald-400" />
          </div>
          <button
            type="button"
            class="btn-primary absolute bottom-3 left-1/2 -translate-x-1/2"
            :disabled="processing"
            @click="captureFromCamera"
          >
            <Camera class="h-4 w-4" /> Formu Çek ve Oku
          </button>
        </div>
      </div>
    </div>

    <!-- Progress banner -->
    <div v-if="processing || saving" class="card flex items-center gap-3 p-4 text-sm text-brand-700 dark:text-brand-300">
      <Loader2 class="h-5 w-5 animate-spin" />
      <span class="font-medium">{{ progress.label || 'İşleniyor...' }}</span>
      <span v-if="progress.total" class="ml-auto font-mono text-xs">{{ progress.done }} / {{ progress.total }}</span>
    </div>

    <!-- Scanned batch table -->
    <div v-if="scannedItems.length > 0" class="card overflow-hidden">
      <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
        <div class="flex items-center gap-3 text-sm">
          <span class="font-bold text-slate-900 dark:text-white">Okunan Formlar ({{ scannedItems.length }})</span>
          <span v-if="issueCount > 0" class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-700 dark:bg-amber-950 dark:text-amber-300">
            {{ issueCount }} İnceleme Gerektiriyor
          </span>
        </div>
        <button type="button" class="btn-primary" :disabled="saving" @click="saveBatch">
          {{ saving ? 'Sunucuya Kaydediliyor...' : answerKeyMode ? 'Cevap Anahtarı Olarak Kaydet' : 'Tümünü Kaydet ve Doğrulamaya Geç' }}
        </button>
      </div>

      <div class="divide-y divide-slate-100 dark:divide-slate-800">
        <div v-for="(item, idx) in scannedItems" :key="item.id" class="p-4">
          <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-3">
              <img :src="item.previewUrl" alt="Önizleme" class="h-14 w-10 rounded border border-slate-200 object-cover dark:border-slate-700" />
              <div>
                <div class="text-sm font-semibold text-slate-900 dark:text-white">{{ item.fileName }}</div>
                <div class="mt-0.5 flex flex-wrap gap-2 text-xs text-slate-500">
                  <span>Öğrenci No: <strong class="font-mono text-slate-800 dark:text-slate-200">{{ item.result.studentNo?.value || 'Okunamadı' }}</strong></span>
                  <span>Kitapçık: <strong>{{ item.result.booklet?.value || '—' }}</strong></span>
                  <span>Netlik: <strong>{{ Math.round((item.result.quality?.blur || 0) * 100) }}%</strong></span>
                  <span>Hizalama: <strong>{{ item.result.quality?.alignment }}</strong></span>
                </div>
                <div v-if="item.result.quality?.warnings?.length" class="mt-1 text-xs text-amber-600 dark:text-amber-400">
                  {{ item.result.quality.warnings.join(' · ') }}
                </div>
              </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
              <span class="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">
                <CheckCircle2 class="h-3.5 w-3.5" />
                {{ item.result.answers.filter((a) => a.state === 'MARKED').length }} işaretli
              </span>
              <span class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                {{ item.result.answers.filter((a) => a.state === 'BLANK').length }} boş
              </span>
              <span
                v-if="item.result.answers.some((a) => a.state === 'MULTI' || a.state === 'UNCERTAIN')"
                class="inline-flex items-center gap-1 rounded-full bg-rose-100 px-2.5 py-1 text-xs font-semibold text-rose-700 dark:bg-rose-950 dark:text-rose-300"
              >
                <AlertTriangle class="h-3.5 w-3.5" />
                {{ item.result.answers.filter((a) => a.state === 'MULTI' || a.state === 'UNCERTAIN').length }} çift/belirsiz
              </span>
              <button
                type="button"
                class="btn-secondary px-2.5 py-1 text-xs"
                @click="expandedItemId = expandedItemId === item.id ? null : item.id"
              >
                <Eye class="h-3.5 w-3.5" />
                <span>{{ expandedItemId === item.id ? 'Gizle' : 'Yanıtları Gör' }}</span>
                <ChevronUp v-if="expandedItemId === item.id" class="h-3.5 w-3.5" />
                <ChevronDown v-else class="h-3.5 w-3.5" />
              </button>
              <button type="button" class="rounded p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600" @click="removeScannedItem(idx)">
                <Trash2 class="h-4 w-4" />
              </button>
            </div>
          </div>

          <!-- Expandable full read answers preview -->
          <div
            v-if="expandedItemId === item.id"
            class="mt-4 space-y-3 rounded-xl border border-slate-200 bg-slate-50/80 p-3 dark:border-slate-800 dark:bg-slate-900/60"
          >
            <div v-for="grp in groupScannedAnswers(item.result.answers)" :key="grp.title" class="space-y-1.5">
              <div class="text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300">
                {{ grp.title }} ({{ grp.items.length }} soru)
              </div>
              <div class="flex flex-wrap gap-1.5">
                <div
                  v-for="ans in grp.items"
                  :key="ans.q"
                  :class="[
                    'inline-flex items-center gap-1 rounded-md border px-2 py-0.5 font-mono text-[11px]',
                    ans.state === 'MULTI'
                      ? 'border-rose-300 bg-rose-100 font-bold text-rose-700 dark:border-rose-800 dark:bg-rose-950/70 dark:text-rose-300'
                      : ans.state === 'UNCERTAIN'
                        ? 'border-amber-300 bg-amber-100 font-bold text-amber-700 dark:border-amber-800 dark:bg-amber-950/70 dark:text-amber-300'
                        : ans.state === 'BLANK'
                          ? 'border-slate-200 bg-white text-slate-400 dark:border-slate-700 dark:bg-slate-900'
                          : 'border-emerald-200 bg-white font-bold text-slate-800 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100',
                  ]"
                >
                  <span class="text-slate-400">{{ ans.displayNo }}.</span>
                  <span>{{ formatMarked(ans) }}</span>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
