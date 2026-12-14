<script setup>
import { onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import QRCode from 'qrcode'
import { examsApi } from '@/api/exams'
import { sharingApi } from '@/api/sharing'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'
import SmsProviderConfigCard from '@/components/sms/SmsProviderConfigCard.vue'
import { Link2, Send, Eye, QrCode, Copy, MessageCircle, RefreshCw, ShieldCheck, X, Settings } from 'lucide-vue-next'

const route = useRoute()
const auth = useAuthStore()
const ui = useUiStore()

const activeTab = ref('share') // share | logs | config
const smsConfig = ref(null)
const exams = ref([])
const selectedExamId = ref(route.params.id ? Number(route.params.id) : '')
const links = ref([])
const logs = ref([])
const preview = ref(null)
const loading = ref(false)
const sending = ref(false)

const linkSettings = ref({
  expires_days: 14,
  max_views: 50,
  verify_mode: 'none',
  publish_exam: true,
})

const smsForm = ref({
  target: 'parent',
  template: 'Sayin veli, {ad} adli ogrencinin {sinav} sonucu hazir: {link}',
})

const qrModal = ref({ open: false, title: '', url: '', dataUrl: '' })

async function loadExams() {
  exams.value = await examsApi.listExams()
  if (!selectedExamId.value && exams.value.length) {
    selectedExamId.value = exams.value[0].id
  }
}

async function loadLinksAndLogs() {
  loading.value = true
  try {
    const [lnk, lg] = await Promise.all([
      selectedExamId.value ? sharingApi.listLinks(selectedExamId.value) : Promise.resolve([]),
      sharingApi.listSmsLogs(),
    ])
    links.value = lnk
    logs.value = lg
  } finally {
    loading.value = false
  }
}

async function generateLinks() {
  if (!selectedExamId.value) return
  try {
    const res = await sharingApi.generateLinks(selectedExamId.value, linkSettings.value)
    ui.notify(`${res.generated_count} öğrenci için güvenli paylaşım linki oluşturuldu.`, 'success')
    await loadLinksAndLogs()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Link üretilemedi.', 'error')
  }
}

async function handlePreviewSms() {
  if (!selectedExamId.value) return
  try {
    preview.value = await sharingApi.previewSms({
      exam_id: Number(selectedExamId.value),
      target: smsForm.value.target,
      template: smsForm.value.template,
    })
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'SMS önizleme başarısız.', 'error')
  }
}

async function handleSendSms() {
  if (!selectedExamId.value) return
  const ok = await ui.confirm({
    title: 'Toplu SMS Gönderimini Onayla',
    message: 'Önizlenen alıcılara SMS gönderimi başlatılsın mı?',
    detail: 'Mesajlar seçili okul SMS sağlayıcınız üzerinden kuyruğa alınarak gönderilecektir.',
    confirmText: 'SMS Gönder',
    variant: 'primary',
  })
  if (!ok) return
  sending.value = true
  try {
    const res = await sharingApi.sendSms({
      exam_id: Number(selectedExamId.value),
      target: smsForm.value.target,
      template: smsForm.value.template,
      process_now: true,
    })
    ui.notify(`SMS kuyruğu işlendi: ${res.queued} kuyruğa alındı, ${res.processed?.sent || 0} gönderildi.`, 'success')
    preview.value = null
    await loadLinksAndLogs()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'SMS gönderilemedi.', 'error')
  } finally {
    sending.value = false
  }
}

async function openQr(row) {
  const dataUrl = await QRCode.toDataURL(row.url, { width: 260, margin: 2 })
  qrModal.value = { open: true, title: `${row.name} ${row.surname}`, url: row.url, dataUrl }
}

async function copyUrl(url) {
  await navigator.clipboard.writeText(url)
  ui.notify('Bağlantı panoya kopyalandı.', 'info')
}

watch(selectedExamId, () => {
  preview.value = null
  loadLinksAndLogs()
})

async function loadSmsConfig() {
  if (!auth.hasRole(['super_admin', 'school_admin'])) return
  try {
    smsConfig.value = await sharingApi.getSmsConfig()
  } catch {
    smsConfig.value = null
  }
}

onMounted(async () => {
  await Promise.all([loadExams(), loadSmsConfig()])
  await loadLinksAndLogs()
})
</script>

<template>
  <div class="space-y-5">
    <!-- Top Controls -->
    <div class="card flex flex-wrap items-center justify-between gap-3 p-4">
      <div class="flex flex-wrap items-center gap-3">
        <select v-model="selectedExamId" class="input-field w-auto min-w-[240px]">
          <option value="">Sınav Seçin</option>
          <option v-for="ex in exams" :key="ex.id" :value="ex.id">{{ ex.name }} ({{ ex.exam_date }})</option>
        </select>
        <div class="flex flex-wrap gap-1">
          <button
            type="button"
            :class="['rounded-[4px] border px-3 py-1.5 text-xs font-semibold transition', activeTab === 'share' ? 'border-[#0067c0] bg-[#0067c0] text-white dark:border-[#0078d4] dark:bg-[#0078d4]' : 'border-black/[0.08] bg-[#f9f9f9] text-[#333] hover:bg-[#f0f0f0] dark:border-white/[0.08] dark:bg-[#252525] dark:text-[#e0e0e0]']"
            @click="activeTab = 'share'"
          >
            Paylaşım &amp; SMS Gönder
          </button>
          <button
            type="button"
            :class="['rounded-[4px] border px-3 py-1.5 text-xs font-semibold transition', activeTab === 'logs' ? 'border-[#0067c0] bg-[#0067c0] text-white dark:border-[#0078d4] dark:bg-[#0078d4]' : 'border-black/[0.08] bg-[#f9f9f9] text-[#333] hover:bg-[#f0f0f0] dark:border-white/[0.08] dark:bg-[#252525] dark:text-[#e0e0e0]']"
            @click="activeTab = 'logs'"
          >
            SMS Logları ({{ logs.length }})
          </button>
          <button
            v-if="auth.hasRole(['super_admin', 'school_admin'])"
            type="button"
            :class="['inline-flex items-center gap-1.5 rounded-[4px] border px-3 py-1.5 text-xs font-semibold transition', activeTab === 'config' ? 'border-[#0067c0] bg-[#0067c0] text-white dark:border-[#0078d4] dark:bg-[#0078d4]' : 'border-black/[0.08] bg-[#f9f9f9] text-[#333] hover:bg-[#f0f0f0] dark:border-white/[0.08] dark:bg-[#252525] dark:text-[#e0e0e0]']"
            @click="activeTab = 'config'"
          >
            <Settings class="h-3.5 w-3.5" />
            <span>SMS Sağlayıcı Ayarları</span>
            <span
              v-if="smsConfig"
              class="rounded-[3px] bg-black/15 px-1.5 py-0.5 font-mono text-[10px] uppercase"
            >
              {{ smsConfig.provider }}
            </span>
          </button>
        </div>
      </div>
      <button type="button" class="btn-secondary text-xs" @click="loadLinksAndLogs">
        <RefreshCw class="h-4 w-4" /> Yenile
      </button>
    </div>

    <template v-if="activeTab === 'share'">
      <!-- 1. Generate Secure Links -->
      <div class="grid gap-5 lg:grid-cols-2">
        <div class="card space-y-4 p-5">
          <h3 class="flex items-center gap-2 text-sm font-bold text-slate-900 dark:text-white">
            <Link2 class="h-4 w-4 text-brand-600" /> 1. Güvenli Sonuç Linkleri Üret
          </h3>
          <div class="grid gap-3 sm:grid-cols-3">
            <div>
              <label class="mb-1 block text-xs text-slate-500">Geçerlilik (Gün)</label>
              <input v-model.number="linkSettings.expires_days" type="number" min="1" max="365" class="input-field" />
            </div>
            <div>
              <label class="mb-1 block text-xs text-slate-500">Maks. Görüntüleme</label>
              <input v-model.number="linkSettings.max_views" type="number" min="1" max="500" class="input-field" />
            </div>
            <div>
              <label class="mb-1 block text-xs text-slate-500">Ek Doğrulama</label>
              <select v-model="linkSettings.verify_mode" class="input-field">
                <option value="none">Yok (Doğrudan Aç)</option>
                <option value="student_no_last4">Öğrenci No Son 4 Hane</option>
                <option value="birth_year">Doğum Yılı</option>
              </select>
            </div>
          </div>
          <button type="button" class="btn-primary w-full" :disabled="!selectedExamId" @click="generateLinks">
            Paylaşım Linklerini Üret ve Sınavı Yayınla
          </button>
        </div>

        <!-- 2. SMS Composer -->
        <div class="card space-y-4 p-5">
          <div class="flex items-center justify-between">
            <h3 class="flex items-center gap-2 text-sm font-bold text-slate-900 dark:text-white">
              <Send class="h-4 w-4 text-emerald-600" /> 2. Toplu SMS Gönderimi
            </h3>
            <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">
              <ShieldCheck class="h-3.5 w-3.5" /> KVKK Korumalı
            </span>
          </div>

          <div class="grid gap-3 sm:grid-cols-2">
            <div>
              <label class="mb-1 block text-xs text-slate-500">Alıcı Grubu</label>
              <select v-model="smsForm.target" class="input-field">
                <option value="parent">Veli 1 Telefonları</option>
                <option value="student">Öğrenci Telefonları</option>
                <option value="both">Veli + Öğrenci (İkisi)</option>
              </select>
            </div>
            <div class="flex items-end">
              <button type="button" class="btn-secondary w-full text-xs" :disabled="!selectedExamId" @click="handlePreviewSms">
                <Eye class="h-4 w-4" /> Önizle & Maliyet Hesapla
              </button>
            </div>
          </div>

          <div>
            <label class="mb-1 block text-xs text-slate-500">Mesaj Şablonu (Değişkenler: <code>{ad}</code>, <code>{sinav}</code>, <code>{link}</code>)</label>
            <textarea v-model="smsForm.template" rows="2" class="input-field text-xs" />
          </div>

          <div v-if="preview" class="space-y-2 rounded-lg border border-brand-200 bg-brand-50/50 p-3 text-xs dark:border-brand-800 dark:bg-brand-950/30">
            <div class="flex flex-wrap justify-between gap-2 font-semibold">
              <span>Sağlayıcı: <strong class="uppercase">{{ preview.provider }}</strong></span>
              <span>Alıcı: {{ preview.recipient_count }}</span>
              <span>Toplam SMS: {{ preview.total_sms_parts }}</span>
              <span v-if="preview.using_own_subscription" class="text-emerald-600 dark:text-emerald-400">Okul Aboneliği</span>
              <span v-else class="text-amber-600 dark:text-amber-400">Test / Simülasyon Modu</span>
            </div>
            <div v-if="preview.samples?.[0]" class="rounded bg-white p-2 font-mono text-[11px] text-slate-700 dark:bg-slate-900 dark:text-slate-300">
              Örnek ({{ preview.samples[0].masked_phone }}): {{ preview.samples[0].message }}
            </div>
            <div v-for="(w, wi) in preview.kvkk_warnings" :key="wi" class="text-amber-700 dark:text-amber-300">{{ w }}</div>
            <button
              type="button"
              class="btn-primary w-full"
              :disabled="sending || preview.recipient_count === 0"
              @click="handleSendSms"
            >
              {{ sending ? 'Gönderiliyor...' : 'Onayla ve SMS Kuyruğuna Gönder' }}
            </button>
          </div>
        </div>
      </div>

      <!-- Parent Read Report & Links Table -->
      <div class="card overflow-hidden">
        <div class="border-b border-slate-200 px-5 py-3.5 text-sm font-bold dark:border-slate-800">
          Veli Bilgilendirme & Okuma Raporu ({{ links.length }} Link)
        </div>
        <div class="overflow-x-auto">
          <table class="min-w-full divide-y divide-slate-200 text-left text-xs dark:divide-slate-800">
            <thead class="bg-slate-50 uppercase text-slate-500 dark:bg-slate-800">
              <tr>
                <th class="px-4 py-2.5">Öğrenci</th>
                <th class="px-4 py-2.5">Kısa Link</th>
                <th class="px-4 py-2.5">Okunma</th>
                <th class="px-4 py-2.5">Son Açılma</th>
                <th class="px-4 py-2.5 text-right">Paylaş</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
              <tr v-if="links.length === 0">
                <td colspan="5" class="px-4 py-8 text-center text-slate-400">Bu sınav için henüz paylaşım linki üretilmedi.</td>
              </tr>
              <tr v-for="l in links" :key="l.id">
                <td class="px-4 py-2.5 font-semibold text-slate-900 dark:text-white">
                  {{ l.name }} {{ l.surname }} <span class="font-mono text-slate-400">({{ l.student_no }})</span>
                </td>
                <td class="px-4 py-2.5">
                  <RouterLink :to="`/s/${l.short_code}`" target="_blank" class="font-mono text-brand-600 hover:underline dark:text-brand-400">
                    /s/{{ l.short_code }}
                  </RouterLink>
                </td>
                <td class="px-4 py-2.5">
                  <span
                    :class="Number(l.view_count) > 0
                      ? 'rounded-full bg-emerald-100 px-2 py-0.5 font-semibold text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300'
                      : 'rounded-full bg-slate-100 px-2 py-0.5 text-slate-500 dark:bg-slate-800'"
                  >
                    {{ Number(l.view_count) > 0 ? `Okundu (${l.view_count}/${l.max_views})` : 'Okunmadı' }}
                  </span>
                </td>
                <td class="px-4 py-2.5 text-slate-500">{{ l.last_viewed_at || '—' }}</td>
                <td class="px-4 py-2.5 text-right">
                  <div class="inline-flex items-center gap-1">
                    <button type="button" class="rounded p-1.5 text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800" title="Kopyala" @click="copyUrl(l.url)">
                      <Copy class="h-4 w-4" />
                    </button>
                    <button type="button" class="rounded p-1.5 text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800" title="QR Kod" @click="openQr(l)">
                      <QrCode class="h-4 w-4" />
                    </button>
                    <a :href="l.whatsapp_url" target="_blank" rel="noopener" class="rounded p-1.5 text-emerald-600 hover:bg-emerald-50 dark:hover:bg-emerald-950/40" title="WhatsApp ile Paylaş">
                      <MessageCircle class="h-4 w-4" />
                    </a>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </template>

    <!-- SMS Provider Config Tab -->
    <SmsProviderConfigCard
      v-else-if="activeTab === 'config'"
      @updated="(cfg) => (smsConfig = cfg)"
    />

    <!-- SMS Logs Tab -->
    <div v-else class="card overflow-hidden">
      <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-left text-xs dark:divide-slate-800">
          <thead class="bg-slate-50 uppercase text-slate-500 dark:bg-slate-800">
            <tr>
              <th class="px-4 py-2.5">Tarih</th>
              <th class="px-4 py-2.5">Alıcı (Maskeli)</th>
              <th class="px-4 py-2.5">Mesaj</th>
              <th class="px-4 py-2.5">Sağlayıcı</th>
              <th class="px-4 py-2.5">Durum</th>
              <th class="px-4 py-2.5">Maliyet</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <tr v-if="logs.length === 0">
              <td colspan="6" class="px-4 py-8 text-center text-slate-400">Henüz SMS gönderim kaydı yok.</td>
            </tr>
            <tr v-for="log in logs" :key="log.id">
              <td class="px-4 py-2.5 text-slate-500">{{ log.sent_at || log.created_at }}</td>
              <td class="px-4 py-2.5 font-mono">{{ log.masked_phone }}</td>
              <td class="max-w-xs truncate px-4 py-2.5">{{ log.message }}</td>
              <td class="px-4 py-2.5 uppercase">{{ log.provider }}</td>
              <td class="px-4 py-2.5">
                <span class="rounded-full bg-emerald-100 px-2 py-0.5 font-semibold text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">
                  {{ log.status }}
                </span>
              </td>
              <td class="px-4 py-2.5 font-mono">₺{{ log.cost }} ({{ log.sms_parts }} SMS)</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- QR Modal -->
    <div v-if="qrModal.open" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-sm">
      <div class="card w-full max-w-xs p-5 text-center">
        <div class="flex items-center justify-between">
          <h4 class="text-sm font-bold text-slate-900 dark:text-white">{{ qrModal.title }}</h4>
          <button type="button" @click="qrModal.open = false"><X class="h-4 w-4" /></button>
        </div>
        <img :src="qrModal.dataUrl" alt="Sonuç QR Kodu" class="mx-auto my-4 rounded-lg border border-slate-200" />
        <p class="break-all font-mono text-[11px] text-slate-500">{{ qrModal.url }}</p>
      </div>
    </div>
  </div>
</template>
