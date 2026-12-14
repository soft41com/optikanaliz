<script setup>
import { onMounted, ref } from 'vue'
import apiClient from '@/api/client'
import { managementApi } from '@/api/management'
import { useUiStore } from '@/stores/ui'
import { ShieldCheck, Activity, Database, FileClock, Save, UserX, HardDriveDownload, Plus, ArrowUpRight, CheckCircle2 } from 'lucide-vue-next'
import SmsProviderConfigCard from '@/components/sms/SmsProviderConfigCard.vue'

const ui = useUiStore()
const activeTab = ref('brand') // brand | years | sms | kvkk | audit | health

const school = ref(null)
const brandForm = ref({ name: '', city: '', primaryColor: '#2563eb', kvkkText: '' })
const years = ref([])
const yearForm = ref({ name: '', start_date: '', end_date: '', is_current: false })
const promoteForm = ref({ from_year_id: '', to_year_id: '', max_grade: 12 })
const students = ref([])
const kvkkRequests = ref([])
const auditLogs = ref([])
const health = ref(null)
const backups = ref([])
const selectedStudentId = ref('')
const saving = ref(false)

async function loadAll() {
  try {
    const [cur, yrs, stRes, kvkk, aud, hlth, bkp] = await Promise.all([
      apiClient.get('/school/current').then((r) => r.data.data).catch(() => null),
      managementApi.listAcademicYears().catch(() => []),
      managementApi.listStudents({ page: 1, per_page: 100 }).catch(() => ({ data: [] })),
      apiClient.get('/kvkk/requests').then((r) => r.data.data).catch(() => []),
      apiClient.get('/audit-logs', { params: { limit: 60 } }).then((r) => r.data.data).catch(() => []),
      apiClient.get('/system/health').then((r) => r.data.data).catch(() => null),
      apiClient.get('/system/backups').then((r) => r.data.data).catch(() => []),
    ])
    school.value = cur
    years.value = yrs
    if (cur) {
      brandForm.value = {
        name: cur.name || '',
        city: cur.city || '',
        primaryColor: cur.settings?.primaryColor || '#2563eb',
        kvkkText: cur.settings?.kvkkText || '',
      }
    }
    students.value = stRes.data || []
    kvkkRequests.value = kvkk
    auditLogs.value = aud
    health.value = hlth
    backups.value = bkp
  } catch {
    ui.notify('Ayarlar yüklenemedi.', 'error')
  }
}

async function saveBrand() {
  if (!school.value) return
  saving.value = true
  try {
    await managementApi.updateSchool(school.value.id, {
      name: brandForm.value.name,
      city: brandForm.value.city,
      settings: {
        ...(school.value.settings || {}),
        primaryColor: brandForm.value.primaryColor,
        kvkkText: brandForm.value.kvkkText,
      },
    })
    ui.notify('Okul marka ve KVKK ayarları kaydedildi.', 'success')
    await loadAll()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Kaydedilemedi.', 'error')
  } finally {
    saving.value = false
  }
}

async function addYear() {
  try {
    await managementApi.createAcademicYear(yearForm.value)
    ui.notify('Eğitim yılı oluşturuldu.', 'success')
    yearForm.value = { name: '', start_date: '', end_date: '', is_current: false }
    await loadAll()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Eğitim yılı eklenemedi.', 'error')
  }
}

async function activateYear(id) {
  try {
    await managementApi.setCurrentYear(id)
    ui.notify('Aktif eğitim yılı güncellendi.', 'success')
    await loadAll()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'İşlem başarısız.', 'error')
  }
}

async function runPromote() {
  const ok = await ui.confirm({
    title: 'Yıl Sonu Sınıf Yükseltme',
    message: 'Seçili kaynak yıldaki tüm öğrenciler hedef yılda bir üst sınıfa geçirilsin mi?',
    detail: 'Son sınıftaki öğrenciler mezun durumuna alınır ve diğer öğrenciler yeni eğitim yılı sınıflarına taşınır.',
    confirmText: 'Yükseltmeyi Başlat',
    variant: 'warning',
  })
  if (!ok) return
  try {
    const res = await managementApi.promoteYear({
      from_year_id: Number(promoteForm.value.from_year_id),
      to_year_id: Number(promoteForm.value.to_year_id),
      max_grade: Number(promoteForm.value.max_grade),
    })
    ui.notify(
      `Yükseltme tamamlandı: ${res.created_classes} yeni sınıf, ${res.promoted_students} yükseltilen, ${res.graduated_students} mezun.`,
      'success'
    )
    await loadAll()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Sınıf yükseltme başarısız.', 'error')
  }
}

async function anonymizeSelected() {
  if (!selectedStudentId.value) return
  const ok = await ui.confirm({
    title: 'KVKK Veri Anonimleştirme',
    message: 'Seçili öğrencinin kişisel verileri kalıcı olarak anonimleştirilsin mi?',
    detail: 'Öğrencinin ad, soyad ve telefon bilgileri kalıcı olarak silinir, aktif paylaşım linkleri iptal edilir. Bu işlem geri alınamaz.',
    confirmText: 'Anonimleştir',
    variant: 'danger',
  })
  if (!ok) return
  try {
    await apiClient.post(`/kvkk/anonymize/${selectedStudentId.value}`, { notes: 'KVKK yönetici talebi' })
    ui.notify('Öğrenci verileri KVKK kapsamında anonimleştirildi.', 'success')
    selectedStudentId.value = ''
    await loadAll()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Anonimleştirme başarısız.', 'error')
  }
}

async function createBackup() {
  saving.value = true
  try {
    const res = await apiClient.post('/system/backup')
    ui.notify(`Yedek oluşturuldu: ${res.data.data.filename}`, 'success')
    await loadAll()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Yedek oluşturulamadı.', 'error')
  } finally {
    saving.value = false
  }
}

onMounted(loadAll)
</script>

<template>
  <div class="space-y-5">
    <div class="flex flex-wrap gap-1 border-b border-black/[0.08] pb-0 dark:border-white/[0.08]">
      <button
        v-for="tab in [
          { id: 'brand', label: 'Okul Marka & KVKK Metni' },
          { id: 'years', label: 'Eğitim Yılları & Yükseltme' },
          { id: 'sms', label: 'SMS Sağlayıcı Ayarları' },
          { id: 'kvkk', label: 'KVKK Veri Araçları' },
          { id: 'audit', label: 'Denetim Kaydı' },
          { id: 'health', label: 'Sistem Sağlığı & Yedekleme' },
        ]"
        :key="tab.id"
        type="button"
        :class="[
          'relative rounded-t-[4px] px-3.5 py-2 text-[12.5px] transition sm:text-[13px]',
          activeTab === tab.id
            ? 'bg-white font-semibold text-[#0067c0] dark:bg-[#2b2b2b] dark:text-[#60cdff]'
            : 'text-[#5c5c5c] hover:bg-black/[0.03] hover:text-[#1a1a1a] dark:text-[#b0b0b0] dark:hover:bg-white/[0.04] dark:hover:text-white',
        ]"
        @click="activeTab = tab.id"
      >
        {{ tab.label }}
        <span
          v-if="activeTab === tab.id"
          class="absolute inset-x-1 bottom-0 h-[2.5px] rounded-t-full bg-[#0067c0] dark:bg-[#60cdff]"
        />
      </button>
    </div>

    <!-- Brand & KVKK Text -->
    <form v-if="activeTab === 'brand'" class="card max-w-2xl space-y-4 p-5" @submit.prevent="saveBrand">
      <h3 class="text-base font-bold text-slate-900 dark:text-white">Okul Marka & Aydınlatma Metni</h3>
      <div class="grid gap-4 sm:grid-cols-2">
        <div>
          <label class="mb-1 block text-xs font-medium">Okul Adı</label>
          <input v-model="brandForm.name" required class="input-field" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium">İl</label>
          <input v-model="brandForm.city" class="input-field" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium">PDF Karne Marka Rengi</label>
          <div class="flex items-center gap-2">
            <input v-model="brandForm.primaryColor" type="color" class="h-10 w-14 cursor-pointer rounded border border-slate-300" />
            <input v-model="brandForm.primaryColor" class="input-field font-mono" />
          </div>
        </div>
      </div>
      <div>
        <label class="mb-1 block text-xs font-medium">KVKK Aydınlatma Metni</label>
        <textarea v-model="brandForm.kvkkText" rows="4" class="input-field" />
      </div>
      <button type="submit" class="btn-primary" :disabled="saving">
        <Save class="h-4 w-4" /> {{ saving ? 'Kaydediliyor...' : 'Ayarları Kaydet' }}
      </button>
    </form>

    <!-- Academic Years & Promotion -->
    <div v-else-if="activeTab === 'years'" class="grid gap-6 lg:grid-cols-2">
      <div class="card space-y-4 p-5">
        <h3 class="text-base font-bold text-slate-900 dark:text-white">Eğitim-Öğretim Yılları</h3>
        <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="addYear">
          <input v-model="yearForm.name" required placeholder="2027-2028" class="input-field sm:col-span-2" />
          <input v-model="yearForm.start_date" type="date" required class="input-field" />
          <input v-model="yearForm.end_date" type="date" required class="input-field" />
          <button type="submit" class="btn-primary sm:col-span-2">
            <Plus class="h-4 w-4" /> Eğitim Yılı Ekle
          </button>
        </form>

        <div class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
          <div v-if="years.length === 0" class="py-6 text-center text-xs text-slate-400">
            Henüz eğitim yılı tanımlanmamış.
          </div>
          <div v-for="y in years" :key="y.id" class="flex items-center justify-between py-3">
            <div>
              <div class="font-semibold text-slate-900 dark:text-white">{{ y.name }}</div>
              <div class="text-xs text-slate-500">{{ y.start_date }} – {{ y.end_date }}</div>
            </div>
            <span
              v-if="Number(y.is_current)"
              class="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300"
            >
              <CheckCircle2 class="h-3.5 w-3.5" /> Aktif Yıl
            </span>
            <button v-else type="button" class="btn-secondary px-2.5 py-1 text-xs" @click="activateYear(y.id)">
              Aktif Yap
            </button>
          </div>
        </div>
      </div>

      <div class="card space-y-4 p-5">
        <h3 class="text-base font-bold text-slate-900 dark:text-white">Yıl Sonu Sınıf Yükseltme</h3>
        <p class="text-xs text-slate-500 dark:text-slate-400">
          Kaynak yıldaki sınıfları hedef yılda bir üst sınıf düzeyine kopyalar ve öğrencileri otomatik taşır. Son sınıf (örn. 12) öğrencileri mezun edilerek sınıfsız duruma alınır.
        </p>
        <form class="space-y-3" @submit.prevent="runPromote">
          <div>
            <label class="mb-1 block text-xs font-medium">Kaynak Eğitim Yılı</label>
            <select v-model="promoteForm.from_year_id" required class="input-field">
              <option value="">Seçin</option>
              <option v-for="y in years" :key="y.id" :value="y.id">{{ y.name }}</option>
            </select>
          </div>
          <div>
            <label class="mb-1 block text-xs font-medium">Hedef Eğitim Yılı</label>
            <select v-model="promoteForm.to_year_id" required class="input-field">
              <option value="">Seçin</option>
              <option v-for="y in years" :key="y.id" :value="y.id">{{ y.name }}</option>
            </select>
          </div>
          <div>
            <label class="mb-1 block text-xs font-medium">Mezuniyet Sınıf Düzeyi</label>
            <input v-model="promoteForm.max_grade" type="number" min="4" max="12" class="input-field" />
          </div>
          <button type="submit" class="btn-primary w-full">
            <ArrowUpRight class="h-4 w-4" /> Sınıf Yükseltmeyi Başlat
          </button>
        </form>
      </div>
    </div>

    <!-- SMS Provider Settings -->
    <div v-else-if="activeTab === 'sms'">
      <SmsProviderConfigCard />
    </div>

    <!-- KVKK Tools -->
    <div v-else-if="activeTab === 'kvkk'" class="space-y-5">
      <div class="card space-y-4 p-5">
        <h3 class="flex items-center gap-2 text-base font-bold text-slate-900 dark:text-white">
          <ShieldCheck class="h-5 w-5 text-emerald-600" /> Öğrenci Kişisel Veri Anonimleştirme (Unutulma Hakkı)
        </h3>
        <p class="text-xs text-slate-500">
          Anonimleştirme işlemi öğrencinin ad, soyad ve telefon bilgilerini kalıcı olarak siler, aktif paylaşım linklerini kapatır ancak okulun sınav istatistiklerini bozmaz.
        </p>
        <div class="flex flex-wrap gap-3">
          <select v-model="selectedStudentId" class="input-field max-w-md flex-1">
            <option value="">Öğrenci Seçin</option>
            <option v-for="s in students" :key="s.id" :value="s.id">
              {{ s.student_no }} – {{ s.name }} {{ s.surname }} {{ Number(s.is_anonymized) ? '(Anonim)' : '' }}
            </option>
          </select>
          <button type="button" class="btn-secondary text-rose-600" :disabled="!selectedStudentId" @click="anonymizeSelected">
            <UserX class="h-4 w-4" /> Veriyi Anonimleştir
          </button>
        </div>
      </div>

      <div class="card overflow-hidden">
        <div class="border-b border-slate-200 px-5 py-3 text-sm font-bold dark:border-slate-800">KVKK İşlem Geçmişi</div>
        <div class="divide-y divide-slate-100 text-xs dark:divide-slate-800">
          <div v-if="kvkkRequests.length === 0" class="p-6 text-center text-slate-400">Henüz KVKK talebi işlenmedi.</div>
          <div v-for="kr in kvkkRequests" :key="kr.id" class="flex items-center justify-between p-4">
            <div>
              <span class="rounded bg-emerald-100 px-2 py-0.5 font-semibold uppercase text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">{{ kr.request_type }}</span>
              <span class="ml-2 font-medium">{{ kr.student_no || `#${kr.student_id}` }}</span>
              <span class="ml-2 text-slate-500">{{ kr.notes }}</span>
            </div>
            <span class="text-slate-400">{{ kr.processed_at || kr.created_at }}</span>
          </div>
        </div>
      </div>
    </div>

    <!-- Audit Logs -->
    <div v-else-if="activeTab === 'audit'" class="card overflow-hidden">
      <div class="flex items-center gap-2 border-b border-slate-200 px-5 py-3 text-sm font-bold dark:border-slate-800">
        <FileClock class="h-4 w-4 text-brand-600" /> Denetim Kaydı (Son {{ auditLogs.length }} İşlem)
      </div>
      <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-left text-xs dark:divide-slate-800">
          <thead class="bg-slate-50 uppercase text-slate-500 dark:bg-slate-800">
            <tr>
              <th class="px-4 py-2.5">Tarih</th>
              <th class="px-4 py-2.5">Kullanıcı</th>
              <th class="px-4 py-2.5">İşlem</th>
              <th class="px-4 py-2.5">Varlık</th>
              <th class="px-4 py-2.5">IP</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <tr v-for="a in auditLogs" :key="a.id">
              <td class="px-4 py-2 text-slate-500">{{ a.created_at }}</td>
              <td class="px-4 py-2 font-medium">{{ a.user_email || 'Sistem' }}</td>
              <td class="px-4 py-2 font-mono font-semibold text-brand-600 dark:text-brand-400">{{ a.action }}</td>
              <td class="px-4 py-2">{{ a.entity }} #{{ a.entity_id || '—' }}</td>
              <td class="px-4 py-2 font-mono text-slate-500">{{ a.ip || '—' }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- System Health & Backups -->
    <div v-else-if="activeTab === 'health'" class="grid gap-5 lg:grid-cols-2">
      <div v-if="health" class="card space-y-3 p-5">
        <h3 class="flex items-center gap-2 text-base font-bold text-slate-900 dark:text-white">
          <Activity class="h-5 w-5 text-emerald-600" /> Sistem Sağlığı
        </h3>
        <div class="grid grid-cols-2 gap-3 text-xs">
          <div class="rounded-lg bg-slate-50 p-3 dark:bg-slate-800">
            <div class="text-slate-500">Durum</div>
            <div class="mt-1 font-bold text-emerald-600 uppercase">{{ health.status }}</div>
          </div>
          <div class="rounded-lg bg-slate-50 p-3 dark:bg-slate-800">
            <div class="text-slate-500">PHP / DB</div>
            <div class="mt-1 font-mono font-semibold">{{ health.php_version }}</div>
            <div class="truncate text-[10px] text-slate-400">{{ health.db_version }}</div>
          </div>
          <div class="rounded-lg bg-slate-50 p-3 dark:bg-slate-800">
            <div class="text-slate-500">SMS Sağlayıcı / Kuyruk</div>
            <div class="mt-1 font-semibold uppercase">{{ health.sms_provider }} ({{ health.pending_sms_queue }} bekleyen)</div>
          </div>
          <div class="rounded-lg bg-slate-50 p-3 dark:bg-slate-800">
            <div class="text-slate-500">Boş Disk Alanı</div>
            <div class="mt-1 font-mono font-semibold">{{ health.disk_free_mb }} MB</div>
          </div>
        </div>
      </div>

      <div class="card space-y-4 p-5">
        <div class="flex items-center justify-between">
          <h3 class="flex items-center gap-2 text-base font-bold text-slate-900 dark:text-white">
            <Database class="h-5 w-5 text-brand-600" /> Okul Yedekleme
          </h3>
          <button type="button" class="btn-primary text-xs" :disabled="saving" @click="createBackup">
            <HardDriveDownload class="h-4 w-4" /> Yeni Yedek Al
          </button>
        </div>
        <div class="divide-y divide-slate-100 text-xs dark:divide-slate-800">
          <div v-if="backups.length === 0" class="py-6 text-center text-slate-400">Henüz oluşturulmuş yedek yok.</div>
          <div v-for="b in backups" :key="b.filename" class="flex items-center justify-between py-2.5">
            <span class="font-mono font-medium">{{ b.filename }}</span>
            <span class="text-slate-500">{{ Math.round(b.size_bytes / 1024) }} KB · {{ b.created_at.slice(0, 16) }}</span>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
