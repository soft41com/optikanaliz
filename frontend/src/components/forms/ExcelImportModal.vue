<script setup>
import { computed, ref } from 'vue'
import { managementApi } from '@/api/management'
import { useUiStore } from '@/stores/ui'
import { Upload, Download, CheckCircle2, AlertTriangle, X, FileSpreadsheet } from 'lucide-vue-next'

const props = defineProps({
  open: { type: Boolean, default: false },
  type: { type: String, required: true }, // students | classes | subjects | outcomes | teachers
  title: { type: String, default: 'Excel ile Toplu İçe Aktar' },
})

const emit = defineEmits(['close', 'imported'])
const ui = useUiStore()

const loading = ref(false)
const committing = ref(false)
const preview = ref(null)
const error = ref('')
const onlyErrors = ref(false)

const visibleRows = computed(() => {
  if (!preview.value) return []
  return onlyErrors.value ? preview.value.rows.filter((r) => !r.valid) : preview.value.rows
})

function reset() {
  preview.value = null
  error.value = ''
  onlyErrors.value = false
}

function handleClose() {
  reset()
  emit('close')
}

async function handleDownloadTemplate() {
  try {
    await managementApi.downloadTemplate(props.type)
  } catch {
    ui.notify('Şablon indirilemedi.', 'error')
  }
}

async function handleFileChange(event) {
  const file = event.target.files?.[0]
  if (!file) return
  error.value = ''
  loading.value = true
  try {
    preview.value = await managementApi.previewImport(props.type, file)
  } catch (err) {
    error.value = err.response?.data?.error?.message || 'Dosya çözümlenemedi.'
  } finally {
    loading.value = false
    event.target.value = ''
  }
}

async function handleCommit() {
  if (!preview.value) return
  const validRows = preview.value.rows.filter((r) => r.valid).map((r) => r.data)
  if (validRows.length === 0) {
    ui.notify('Kaydedilecek geçerli satır bulunamadı.', 'warning')
    return
  }

  committing.value = true
  try {
    const res = await managementApi.commitImport(props.type, validRows)
    ui.notify(`Aktarım tamamlandı: ${res.inserted} eklendi, ${res.updated} güncellendi.`, 'success')
    emit('imported', res)
    handleClose()
  } catch (err) {
    error.value = err.response?.data?.error?.message || 'Kayıt sırasında hata oluştu.'
  } finally {
    committing.value = false
  }
}
</script>

<template>
  <div v-if="open" class="fixed inset-0 z-50 flex items-center justify-center bg-black/45 p-4 backdrop-blur-[2px]">
    <div class="win-dialog flex max-h-[90vh] w-full max-w-4xl flex-col overflow-hidden">
      <div class="flex h-10 items-center justify-between border-b border-black/[0.08] bg-[#f3f3f3] pl-4 pr-0 dark:border-white/[0.08] dark:bg-[#202020]">
        <div class="flex items-center gap-2">
          <FileSpreadsheet class="h-4 w-4 text-[#0067c0] dark:text-[#60cdff]" />
          <h3 class="text-[13px] font-semibold text-[#1a1a1a] dark:text-[#f3f3f3]">{{ title }}</h3>
        </div>
        <button type="button" class="win-caption-close h-10" @click="handleClose">
          <X class="h-4 w-4" />
        </button>
      </div>

      <div class="flex-1 space-y-4 overflow-y-auto p-5">
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-800/60">
          <div class="text-sm text-slate-600 dark:text-slate-300">
            Önce örnek Excel şablonunu indirip doldurun, ardından <code>.xlsx</code>, <code>.xls</code> veya <code>.csv</code> dosyasını yükleyin.
          </div>
          <button type="button" class="btn-secondary shrink-0" @click="handleDownloadTemplate">
            <Download class="h-4 w-4" />
            <span>Örnek Şablon İndir</span>
          </button>
        </div>

        <label class="flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-slate-300 p-8 text-center transition hover:border-brand-500 hover:bg-brand-50/30 dark:border-slate-700 dark:hover:border-brand-500">
          <Upload class="h-8 w-8 text-brand-600" />
          <span class="mt-2 text-sm font-semibold text-slate-800 dark:text-slate-200">
            {{ loading ? 'Dosya analiz ediliyor...' : 'Excel veya CSV dosyası seçin' }}
          </span>
          <span class="mt-1 text-xs text-slate-500">Desteklenen biçimler: .xlsx, .xls, .csv</span>
          <input type="file" class="hidden" accept=".xlsx,.xls,.csv" :disabled="loading" @change="handleFileChange" />
        </label>

        <div v-if="error" class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-700 dark:border-rose-800 dark:bg-rose-950/60 dark:text-rose-200">
          {{ error }}
        </div>

        <template v-if="preview">
          <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2 text-xs font-semibold">
              <span class="rounded-full bg-slate-100 px-3 py-1 text-slate-700 dark:bg-slate-800 dark:text-slate-300">
                Toplam: {{ preview.total_rows }}
              </span>
              <span class="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-3 py-1 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">
                <CheckCircle2 class="h-3.5 w-3.5" /> Geçerli: {{ preview.valid_count }}
              </span>
              <span v-if="preview.error_count > 0" class="inline-flex items-center gap-1 rounded-full bg-rose-100 px-3 py-1 text-rose-700 dark:bg-rose-950 dark:text-rose-300">
                <AlertTriangle class="h-3.5 w-3.5" /> Hatalı: {{ preview.error_count }}
              </span>
            </div>

            <label v-if="preview.error_count > 0" class="inline-flex items-center gap-2 text-xs font-medium text-slate-600 dark:text-slate-300">
              <input v-model="onlyErrors" type="checkbox" class="rounded border-slate-300 text-brand-600" />
              Sadece hatalı satırları göster
            </label>
          </div>

          <div class="overflow-x-auto rounded-lg border border-slate-200 dark:border-slate-700">
            <table class="min-w-full divide-y divide-slate-200 text-left text-xs dark:divide-slate-700">
              <thead class="bg-slate-50 dark:bg-slate-800">
                <tr>
                  <th class="px-3 py-2 font-semibold">Satır</th>
                  <th class="px-3 py-2 font-semibold">Durum</th>
                  <th class="px-3 py-2 font-semibold">Özet Veri</th>
                  <th class="px-3 py-2 font-semibold">Hatalar</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <tr v-for="r in visibleRows" :key="r.row" :class="r.valid ? '' : 'bg-rose-50/50 dark:bg-rose-950/20'">
                  <td class="px-3 py-2 font-mono">{{ r.row }}</td>
                  <td class="px-3 py-2">
                    <span
                      :class="r.valid
                        ? 'rounded bg-emerald-100 px-2 py-0.5 font-semibold text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300'
                        : 'rounded bg-rose-100 px-2 py-0.5 font-semibold text-rose-700 dark:bg-rose-950 dark:text-rose-300'"
                    >
                      {{ r.valid ? 'Geçerli' : 'Hatalı' }}
                    </span>
                  </td>
                  <td class="px-3 py-2 text-slate-700 dark:text-slate-300">
                    <template v-if="type === 'students'">
                      <strong>{{ r.data.student_no }}</strong> — {{ r.data.name }} {{ r.data.surname }}
                      <span v-if="r.data.grade" class="text-slate-500">({{ r.data.grade }}-{{ r.data.section }})</span>
                    </template>
                    <template v-else-if="type === 'classes'">
                      {{ r.data.grade }}-{{ r.data.section }}
                    </template>
                    <template v-else-if="type === 'subjects'">
                      <strong class="font-mono text-brand-600 dark:text-brand-400">{{ r.data.code }}</strong> — {{ r.data.name }}
                    </template>
                    <template v-else-if="type === 'outcomes'">
                      <strong class="font-mono text-brand-600 dark:text-brand-400">{{ r.data.code }}</strong>
                      <span class="mx-1 text-slate-500">({{ r.data.subject_name || r.data.subject_code }} · {{ r.data.grade }}. Sınıf)</span>
                      — {{ r.data.title }}
                    </template>
                    <template v-else>
                      {{ r.data.name }} {{ r.data.surname }} ({{ r.data.phone || r.data.email }})
                    </template>
                  </td>
                  <td class="px-3 py-2 text-rose-600 dark:text-rose-400">
                    {{ r.errors.join(' · ') || '—' }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>
      </div>

      <div class="flex items-center justify-end gap-2 border-t border-black/[0.08] bg-[#f3f3f3] px-5 py-3 dark:border-white/[0.08] dark:bg-[#202020]">
        <button type="button" class="btn-secondary" @click="handleClose">Vazgeç</button>
        <button
          type="button"
          class="btn-primary"
          :disabled="!preview || preview.valid_count === 0 || committing"
          @click="handleCommit"
        >
          {{ committing ? 'Kaydediliyor...' : `${preview?.valid_count || 0} Geçerli Kaydı İçe Aktar` }}
        </button>
      </div>
    </div>
  </div>
</template>
