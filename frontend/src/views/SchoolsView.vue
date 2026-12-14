<script setup>
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { managementApi } from '@/api/management'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'
import {
  Building2,
  Plus,
  Calendar,
  LogIn,
  ShieldCheck,
  AlertTriangle,
  Clock,
  UserPlus,
  Edit3,
  X,
  CheckCircle2,
  Users,
  FileSpreadsheet,
} from 'lucide-vue-next'

const router = useRouter()
const auth = useAuthStore()
const ui = useUiStore()

const schools = ref([])
const loading = ref(true)
const saving = ref(false)
const impersonatingId = ref(null)

const todayIso = new Date().toISOString().slice(0, 10)
const nextYearIso = new Date(Date.now() + 365 * 86400000).toISOString().slice(0, 10)

const createForm = ref({
  name: '',
  city: '',
  license_plan: 'standard',
  license_starts_at: todayIso,
  license_expires_at: nextYearIso,
  primaryColor: '#2563eb',
  principal_name: '',
  principal_surname: '',
  principal_phone: '',
  principal_email: '',
  principal_password: '',
})

const editModal = ref({
  open: false,
  id: null,
  name: '',
  city: '',
  license_plan: 'standard',
  license_starts_at: '',
  license_expires_at: '',
  is_active: true,
})

const principalModal = ref({
  open: false,
  schoolId: null,
  schoolName: '',
  name: '',
  surname: '',
  email: '',
  password: '',
  phone: '',
})

function licenseBadge(s) {
  switch (s.license_status) {
    case 'active':
      return {
        label: s.license_days_left !== null ? `Aktif · ${s.license_days_left} gün` : 'Aktif',
        cls: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300',
        icon: ShieldCheck,
      }
    case 'expiring_soon':
      return {
        label: `Yakında Doluyor · ${s.license_days_left} gün`,
        cls: 'bg-amber-100 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300',
        icon: Clock,
      }
    case 'expired':
      return {
        label: 'Lisans Süresi Doldu',
        cls: 'bg-rose-100 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300',
        icon: AlertTriangle,
      }
    case 'not_started':
      return {
        label: 'Başlangıç Bekliyor',
        cls: 'bg-sky-100 text-sky-700 dark:bg-sky-950/60 dark:text-sky-300',
        icon: Calendar,
      }
    default:
      return {
        label: 'Pasif',
        cls: 'bg-slate-200 text-slate-600 dark:bg-slate-800 dark:text-slate-400',
        icon: AlertTriangle,
      }
  }
}

async function loadSchools() {
  loading.value = true
  try {
    schools.value = await managementApi.listSchools()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Okullar yüklenemedi.', 'error')
  } finally {
    loading.value = false
  }
}

async function createSchool() {
  saving.value = true
  try {
    const payload = {
      name: createForm.value.name,
      city: createForm.value.city,
      license_plan: createForm.value.license_plan,
      license_starts_at: createForm.value.license_starts_at,
      license_expires_at: createForm.value.license_expires_at,
      settings: { primaryColor: createForm.value.primaryColor },
    }
    if (createForm.value.principal_phone.trim() || createForm.value.principal_email.trim()) {
      payload.principal_name = createForm.value.principal_name
      payload.principal_surname = createForm.value.principal_surname
      payload.principal_phone = createForm.value.principal_phone || undefined
      payload.principal_email = createForm.value.principal_email || undefined
      payload.principal_password = createForm.value.principal_password
    }
    await managementApi.createSchool(payload)
    ui.notify('Okul ve lisans tanımı oluşturuldu.', 'success')
    createForm.value = {
      name: '',
      city: '',
      license_plan: 'standard',
      license_starts_at: todayIso,
      license_expires_at: nextYearIso,
      primaryColor: '#2563eb',
      principal_name: '',
      principal_surname: '',
      principal_phone: '',
      principal_email: '',
      principal_password: '',
    }
    await loadSchools()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Okul oluşturulamadı.', 'error')
  } finally {
    saving.value = false
  }
}

function openEditModal(s) {
  editModal.value = {
    open: true,
    id: s.id,
    name: s.name,
    city: s.city || '',
    license_plan: s.license_plan || 'standard',
    license_starts_at: s.license_starts_at || todayIso,
    license_expires_at: s.license_expires_at || nextYearIso,
    is_active: Boolean(Number(s.is_active)),
  }
}

function addMonthsToDate(baseDateStr, months) {
  const base = baseDateStr && baseDateStr >= todayIso ? new Date(baseDateStr) : new Date()
  base.setMonth(base.getMonth() + months)
  return base.toISOString().slice(0, 10)
}

async function quickExtend(school, months) {
  const nextExpiry = addMonthsToDate(school.license_expires_at, months)
  try {
    await managementApi.updateSchool(school.id, {
      license_expires_at: nextExpiry,
      is_active: true,
    })
    ui.notify(`${school.name} lisansı ${nextExpiry} tarihine uzatıldı.`, 'success')
    await loadSchools()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Lisans uzatılamadı.', 'error')
  }
}

async function saveSchoolEdit() {
  saving.value = true
  try {
    await managementApi.updateSchool(editModal.value.id, {
      name: editModal.value.name,
      city: editModal.value.city,
      license_plan: editModal.value.license_plan,
      license_starts_at: editModal.value.license_starts_at,
      license_expires_at: editModal.value.license_expires_at,
      is_active: editModal.value.is_active,
    })
    ui.notify('Okul ve lisans ayarları güncellendi.', 'success')
    editModal.value.open = false
    await loadSchools()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Güncelleme başarısız.', 'error')
  } finally {
    saving.value = false
  }
}

function openPrincipalModal(s) {
  principalModal.value = {
    open: true,
    schoolId: s.id,
    schoolName: s.name,
    name: '',
    surname: '',
    email: '',
    password: '',
    phone: '',
  }
}

async function savePrincipal() {
  saving.value = true
  try {
    await managementApi.addSchoolPrincipal(principalModal.value.schoolId, {
      name: principalModal.value.name,
      surname: principalModal.value.surname,
      email: principalModal.value.email,
      password: principalModal.value.password,
      phone: principalModal.value.phone || undefined,
    })
    ui.notify('Okul müdürü eklendi.', 'success')
    principalModal.value.open = false
    await loadSchools()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Müdür eklenemedi.', 'error')
  } finally {
    saving.value = false
  }
}

async function loginAsPrincipal(school, principal = null) {
  impersonatingId.value = school.id
  try {
    const user = await auth.impersonatePrincipal(school.id, principal?.id || null)
    ui.notify(`${school.name} müdürü (${user.full_name}) olarak giriş yapıldı.`, 'success')
    router.push('/')
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Müdür olarak giriş yapılamadı.', 'error')
  } finally {
    impersonatingId.value = null
  }
}

onMounted(loadSchools)
</script>

<template>
  <div class="space-y-6">
    <!-- New School + License + Initial Principal Form -->
    <form class="card space-y-4 p-5" @submit.prevent="createSchool">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h2 class="text-base font-bold text-slate-900 dark:text-white">Yeni Okul &amp; Lisans Tanımla</h2>
          <p class="text-xs text-slate-500">Okulu, kullanım (lisans) tarihlerini ve ilk okul müdürünü tek adımda ekleyin.</p>
        </div>
        <button type="submit" class="btn-primary text-xs" :disabled="saving">
          <Plus class="h-4 w-4" /> {{ saving ? 'Kaydediliyor...' : 'Okul Oluştur' }}
        </button>
      </div>

      <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
        <input v-model="createForm.name" required placeholder="Okul Adı *" class="input-field lg:col-span-2" />
        <input v-model="createForm.city" placeholder="İl" class="input-field" />
        <select v-model="createForm.license_plan" class="input-field">
          <option value="standard">Standart Plan</option>
          <option value="pro">Pro Plan</option>
          <option value="enterprise">Kurumsal Plan</option>
        </select>
        <div>
          <label class="mb-0.5 block text-[10px] font-semibold uppercase text-slate-400">Lisans Başlangıç</label>
          <input v-model="createForm.license_starts_at" type="date" required class="input-field py-1.5 text-xs" />
        </div>
        <div>
          <label class="mb-0.5 block text-[10px] font-semibold uppercase text-slate-400">Lisans Bitiş</label>
          <input v-model="createForm.license_expires_at" type="date" required class="input-field py-1.5 text-xs" />
        </div>
      </div>

      <div class="grid gap-3 border-t border-slate-100 pt-3 dark:border-slate-800 sm:grid-cols-2 lg:grid-cols-4">
        <input v-model="createForm.principal_name" placeholder="Müdür Adı (opsiyonel)" class="input-field text-xs" />
        <input v-model="createForm.principal_surname" placeholder="Müdür Soyadı" class="input-field text-xs" />
        <input v-model="createForm.principal_phone" type="tel" placeholder="Müdür Tel (05XXXXXXXXX)" class="input-field font-mono text-xs" />
        <input v-model="createForm.principal_password" type="password" placeholder="Müdür Parola (en az 6)" class="input-field text-xs" />
      </div>
    </form>

    <!-- Schools Grid -->
    <div v-if="loading" class="grid gap-4 md:grid-cols-2">
      <div v-for="i in 2" :key="i" class="card h-56 animate-pulse p-5" />
    </div>

    <div v-else class="grid gap-4 lg:grid-cols-2">
      <div v-for="s in schools" :key="s.id" class="card flex flex-col justify-between gap-4 p-5">
        <div class="space-y-3">
          <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="flex items-center gap-3">
              <div
                class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl text-white shadow-sm"
                :style="{ backgroundColor: s.settings?.primaryColor || '#2563eb' }"
              >
                <Building2 class="h-5 w-5" />
              </div>
              <div>
                <h3 class="text-base font-bold text-slate-900 dark:text-white">{{ s.name }}</h3>
                <div class="text-xs text-slate-500">
                  {{ s.city || 'İl belirtilmedi' }}
                </div>
              </div>
            </div>

            <span :class="['inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-bold', licenseBadge(s).cls]">
              <component :is="licenseBadge(s).icon" class="h-3.5 w-3.5" />
              {{ licenseBadge(s).label }}
            </span>
          </div>

          <!-- License info strip -->
          <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-slate-50 px-3.5 py-2.5 text-xs dark:bg-slate-800/60">
            <div class="flex items-center gap-2 text-slate-600 dark:text-slate-300">
              <Calendar class="h-4 w-4 text-brand-500" />
              <span>
                Lisans: <strong>{{ s.license_starts_at || '—' }}</strong> → <strong>{{ s.license_expires_at || 'Süresiz' }}</strong>
              </span>
            </div>
            <div class="flex items-center gap-1.5">
              <button type="button" class="rounded-lg bg-white px-2 py-1 text-[11px] font-bold text-brand-600 shadow-sm hover:bg-brand-50 dark:bg-slate-900 dark:text-brand-400" @click="quickExtend(s, 3)">+3 Ay</button>
              <button type="button" class="rounded-lg bg-white px-2 py-1 text-[11px] font-bold text-brand-600 shadow-sm hover:bg-brand-50 dark:bg-slate-900 dark:text-brand-400" @click="quickExtend(s, 12)">+1 Yıl</button>
              <button type="button" class="rounded-lg bg-white p-1 text-slate-500 shadow-sm hover:text-brand-600 dark:bg-slate-900" title="Lisans ve Okul Düzenle" @click="openEditModal(s)">
                <Edit3 class="h-3.5 w-3.5" />
              </button>
            </div>
          </div>

          <!-- Metrics & Principals -->
          <div class="flex flex-wrap items-center gap-3 text-xs text-slate-500">
            <span class="inline-flex items-center gap-1"><Users class="h-3.5 w-3.5" /> {{ s.students_count || 0 }} öğrenci</span>
            <span class="inline-flex items-center gap-1"><FileSpreadsheet class="h-3.5 w-3.5" /> {{ s.exams_count || 0 }} sınav</span>
          </div>

          <div class="space-y-1.5">
            <div class="flex items-center justify-between text-[11px] font-bold uppercase tracking-wider text-slate-400">
              <span>Okul Müdürleri ({{ (s.principals || []).length }})</span>
              <button type="button" class="inline-flex items-center gap-1 text-brand-600 hover:underline dark:text-brand-400" @click="openPrincipalModal(s)">
                <UserPlus class="h-3.5 w-3.5" /> Müdür Ekle
              </button>
            </div>
            <div v-if="(s.principals || []).length === 0" class="rounded-lg border border-dashed border-slate-200 p-2.5 text-xs text-slate-400 dark:border-slate-700">
              Henüz müdür tanımlanmamış. Müdür girişi için önce bir müdür ekleyin.
            </div>
            <div v-else class="space-y-1.5">
              <div
                v-for="p in s.principals"
                :key="p.id"
                class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200/80 px-3 py-2 text-xs dark:border-slate-700/80"
              >
                <div class="min-w-0">
                  <div class="font-bold text-slate-800 dark:text-slate-100">{{ p.full_name }}</div>
                  <div class="truncate font-mono text-[11px] text-slate-500">
                    {{ p.phone || p.email || '—' }}
                    <span v-if="p.phone && p.email" class="font-sans"> · {{ p.email }}</span>
                  </div>
                </div>
                <button
                  type="button"
                  class="btn-primary px-3 py-1.5 text-xs"
                  :disabled="impersonatingId === s.id || !p.is_active"
                  @click="loginAsPrincipal(s, p)"
                >
                  <LogIn class="h-3.5 w-3.5" />
                  <span>{{ impersonatingId === s.id ? 'Geçiliyor...' : 'Müdür Olarak Giriş Yap' }}</span>
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Edit School & License Modal -->
    <div v-if="editModal.open" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-sm">
      <form class="card w-full max-w-lg space-y-4 p-6" @submit.prevent="saveSchoolEdit">
        <div class="flex items-center justify-between">
          <h3 class="text-base font-bold text-slate-900 dark:text-white">Okul &amp; Lisans Düzenle</h3>
          <button type="button" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" @click="editModal.open = false">
            <X class="h-4 w-4" />
          </button>
        </div>

        <div class="grid gap-3 sm:grid-cols-2">
          <div class="sm:col-span-2">
            <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">Okul Adı</label>
            <input v-model="editModal.name" required class="input-field" />
          </div>
          <div class="sm:col-span-2">
            <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">İl</label>
            <input v-model="editModal.city" class="input-field" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">Lisans Başlangıç</label>
            <input v-model="editModal.license_starts_at" type="date" class="input-field" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">Lisans Bitiş</label>
            <input v-model="editModal.license_expires_at" type="date" class="input-field" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">Plan</label>
            <select v-model="editModal.license_plan" class="input-field">
              <option value="standard">Standart</option>
              <option value="pro">Pro</option>
              <option value="enterprise">Kurumsal</option>
            </select>
          </div>
          <div class="flex items-end pb-2">
            <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-700 dark:text-slate-200">
              <input v-model="editModal.is_active" type="checkbox" class="rounded text-brand-600" />
              Okul Aktif
            </label>
          </div>
        </div>

        <div class="flex justify-end gap-2 border-t border-slate-100 pt-3 dark:border-slate-800">
          <button type="button" class="btn-secondary text-xs" @click="editModal.open = false">İptal</button>
          <button type="submit" class="btn-primary text-xs" :disabled="saving">
            <CheckCircle2 class="h-4 w-4" /> Kaydet
          </button>
        </div>
      </form>
    </div>

    <!-- Add Principal Modal -->
    <div v-if="principalModal.open" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-sm">
      <form class="card w-full max-w-md space-y-4 p-6" @submit.prevent="savePrincipal">
        <div class="flex items-center justify-between">
          <div>
            <h3 class="text-base font-bold text-slate-900 dark:text-white">Okul Müdürü Ekle</h3>
            <p class="text-xs text-slate-500">{{ principalModal.schoolName }}</p>
          </div>
          <button type="button" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" @click="principalModal.open = false">
            <X class="h-4 w-4" />
          </button>
        </div>

        <div class="grid gap-3 sm:grid-cols-2">
          <input v-model="principalModal.name" required placeholder="Ad *" class="input-field" />
          <input v-model="principalModal.surname" required placeholder="Soyad *" class="input-field" />
          <input v-model="principalModal.phone" required type="tel" placeholder="Telefon (05XXXXXXXXX) *" class="input-field font-mono sm:col-span-2" />
          <input v-model="principalModal.password" required type="password" minlength="6" placeholder="Parola (en az 6 karakter) *" class="input-field sm:col-span-2" />
          <input v-model="principalModal.email" type="email" placeholder="E-posta (Opsiyonel)" class="input-field sm:col-span-2" />
        </div>

        <div class="flex justify-end gap-2 border-t border-slate-100 pt-3 dark:border-slate-800">
          <button type="button" class="btn-secondary text-xs" @click="principalModal.open = false">İptal</button>
          <button type="submit" class="btn-primary text-xs" :disabled="saving">
            <UserPlus class="h-4 w-4" /> Müdür Ekle
          </button>
        </div>
      </form>
    </div>
  </div>
</template>
