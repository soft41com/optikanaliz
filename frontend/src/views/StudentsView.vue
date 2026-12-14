<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { managementApi } from '@/api/management'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'
import ExcelImportModal from '@/components/forms/ExcelImportModal.vue'
import { Plus, Search, Upload, Pencil, Trash2, ChevronLeft, ChevronRight, X, KeyRound, UserCheck, UserX, UserPlus, CheckCircle2 } from 'lucide-vue-next'

const auth = useAuthStore()
const ui = useUiStore()

const isSchoolAdmin = computed(() => auth.hasRole(['super_admin', 'school_admin']))
const isTeacher = computed(() => auth.role === 'teacher')

const activeTab = ref('students') // students | parents
const parents = ref([])
const allStudentsForLink = ref([])
const parentForm = ref({ name: '', surname: '', email: '', phone: '', password: '', relation: 'Veli' })
const parentLinkForm = ref({ parent_user_id: '', student_id: '', relation: 'Veli' })

const students = ref([])
const classes = ref([])
const meta = ref({ total: 0, page: 1, per_page: 20, total_pages: 1, assigned_classes: null })
const loading = ref(true)

const accountModal = ref({ open: false, student: null, phone: '', email: '', password: '' })
const parentAttachModal = ref({
  open: false,
  student: null,
  phone: '',
  name: '',
  surname: '',
  password: '',
  relation: 'Veli',
  existingParent: null,
  lookingUp: false,
  saving: false,
})
let parentLookupTimer = null

const visibleClassOptions = computed(() => {
  if (isTeacher.value && Array.isArray(meta.value.assigned_classes)) {
    const allowedIds = new Set(meta.value.assigned_classes.map((c) => Number(c.id)))
    return classes.value.filter((c) => allowedIds.has(Number(c.id)))
  }
  return classes.value
})

const search = ref('')
const selectedClassId = ref('')
const page = ref(1)

const importOpen = ref(false)
const modalOpen = ref(false)
const editingId = ref(null)
const saving = ref(false)
const form = ref({
  student_no: '',
  name: '',
  surname: '',
  class_id: '',
  birth_year: '',
  phone_student: '',
  phone_parent1: '',
  phone_parent2: '',
  kvkk_consent: true,
})

let debounceTimer = null

async function loadClasses() {
  try {
    classes.value = await managementApi.listClasses()
  } catch {
    classes.value = []
  }
}

async function loadStudents() {
  loading.value = true
  try {
    const res = await managementApi.listStudents({
      page: page.value,
      per_page: 20,
      q: search.value || undefined,
      class_id: selectedClassId.value || undefined,
    })
    students.value = res.data
    meta.value = res.meta
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Öğrenciler yüklenemedi.', 'error')
  } finally {
    loading.value = false
  }
}

watch(search, () => {
  clearTimeout(debounceTimer)
  debounceTimer = setTimeout(() => {
    page.value = 1
    loadStudents()
  }, 300)
})

watch(selectedClassId, () => {
  page.value = 1
  loadStudents()
})

function openCreate() {
  editingId.value = null
  form.value = {
    student_no: '',
    name: '',
    surname: '',
    class_id: classes.value[0]?.id || '',
    birth_year: '',
    phone_student: '',
    phone_parent1: '',
    phone_parent2: '',
    kvkk_consent: true,
  }
  modalOpen.value = true
}

function openEdit(st) {
  editingId.value = st.id
  form.value = {
    student_no: st.student_no,
    name: st.name,
    surname: st.surname,
    class_id: st.class_id || '',
    birth_year: st.birth_year || '',
    phone_student: st.phone_student || '',
    phone_parent1: st.phone_parent1 || '',
    phone_parent2: st.phone_parent2 || '',
    kvkk_consent: Boolean(st.kvkk_consent_at),
  }
  modalOpen.value = true
}

async function handleSave() {
  saving.value = true
  try {
    const payload = {
      ...form.value,
      class_id: form.value.class_id ? Number(form.value.class_id) : null,
      birth_year: form.value.birth_year ? Number(form.value.birth_year) : null,
    }
    if (editingId.value) {
      await managementApi.updateStudent(editingId.value, payload)
      ui.notify('Öğrenci güncellendi.', 'success')
    } else {
      await managementApi.createStudent(payload)
      ui.notify('Öğrenci eklendi.', 'success')
    }
    modalOpen.value = false
    await loadStudents()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Kayıt başarısız.', 'error')
  } finally {
    saving.value = false
  }
}

function openAccountModal(st) {
  accountModal.value = {
    open: true,
    student: st,
    phone: st.user_phone || st.phone_student || '',
    email: st.user_email || '',
    password: '',
  }
}

async function saveStudentAccount() {
  if (!accountModal.value.student) return
  saving.value = true
  try {
    await managementApi.createStudentAccount(accountModal.value.student.id, {
      phone: accountModal.value.phone,
      email: accountModal.value.email || undefined,
      password: accountModal.value.password,
    })
    ui.notify('Öğrenci giriş hesabı telefon numarası ile kaydedildi.', 'success')
    accountModal.value.open = false
    await loadStudents()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Giriş hesabı kaydedilemedi.', 'error')
  } finally {
    saving.value = false
  }
}

function openAttachParentModal(st) {
  parentAttachModal.value = {
    open: true,
    student: st,
    phone: st.phone_parent1 || '',
    name: '',
    surname: '',
    password: '',
    relation: 'Veli',
    existingParent: null,
    lookingUp: false,
    saving: false,
  }
  if (st.phone_parent1) {
    triggerParentPhoneLookup(st.phone_parent1)
  }
}

function triggerParentPhoneLookup(rawPhone) {
  clearTimeout(parentLookupTimer)
  const digits = String(rawPhone || '').replace(/\D+/g, '')
  if (digits.length < 10) {
    parentAttachModal.value.existingParent = null
    return
  }
  parentLookupTimer = setTimeout(async () => {
    parentAttachModal.value.lookingUp = true
    try {
      const res = await managementApi.lookupParentByPhone(rawPhone)
      parentAttachModal.value.existingParent = res.found ? res.parent : null
    } catch {
      parentAttachModal.value.existingParent = null
    } finally {
      parentAttachModal.value.lookingUp = false
    }
  }, 250)
}

async function saveAttachParent() {
  const m = parentAttachModal.value
  if (!m.student) return
  m.saving = true
  try {
    const payload = {
      phone: m.phone,
      relation: m.relation || 'Veli',
    }
    if (!m.existingParent) {
      payload.name = m.name
      payload.surname = m.surname
      payload.password = m.password
    }
    const res = await managementApi.attachStudentParent(m.student.id, payload)
    ui.notify(
      res.reused_existing_parent
        ? `Kayıtlı veli (${res.parent?.name} ${res.parent?.surname}) öğrenciye bağlandı.`
        : 'Yeni veli hesabı oluşturuldu ve öğrenciye bağlandı.',
      'success'
    )
    m.open = false
    await Promise.all([loadStudents(), loadParents()])
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Veli tanımlanamadı.', 'error')
  } finally {
    m.saving = false
  }
}

async function handleDelete(st) {
  const ok = await ui.confirm({
    title: 'Öğrenciyi Sil',
    message: `${st.name} ${st.surname} (${st.student_no}) öğrencisini silmek istediğinize emin misiniz?`,
    detail: 'Öğrenci kaydı ve ilişkili bağlantılar kalıcı olarak silinecektir.',
    confirmText: 'Öğrenciyi Sil',
    variant: 'danger',
  })
  if (!ok) return
  try {
    await managementApi.deleteStudent(st.id)
    ui.notify('Öğrenci silindi.', 'info')
    await loadStudents()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Silme işlemi başarısız.', 'error')
  }
}

function goPage(next) {
  if (next < 1 || next > meta.value.total_pages) return
  page.value = next
  loadStudents()
}

async function loadParents() {
  if (!isSchoolAdmin.value) return
  try {
    const [p, st] = await Promise.all([
      managementApi.listParents(),
      managementApi.listStudents({ page: 1, per_page: 200 }),
    ])
    parents.value = p
    allStudentsForLink.value = st.data || []
  } catch {
    parents.value = []
  }
}

async function addParent() {
  try {
    await managementApi.createParent(parentForm.value)
    ui.notify('Veli hesabı oluşturuldu.', 'success')
    parentForm.value = { name: '', surname: '', email: '', phone: '', password: '', relation: 'Veli' }
    await loadParents()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Veli oluşturulamadı.', 'error')
  }
}

async function toggleParent(p) {
  try {
    await managementApi.toggleParent(p.id)
    ui.notify('Veli durumu güncellendi.', 'info')
    await loadParents()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'İşlem başarısız.', 'error')
  }
}

async function linkParent() {
  try {
    await managementApi.linkParentStudent({
      parent_user_id: Number(parentLinkForm.value.parent_user_id),
      student_id: Number(parentLinkForm.value.student_id),
      relation: parentLinkForm.value.relation || 'Veli',
    })
    ui.notify('Öğrenci veliye bağlandı.', 'success')
    parentLinkForm.value.student_id = ''
    await loadParents()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Bağlantı eklenemedi.', 'error')
  }
}

async function unlinkParent(linkId) {
  try {
    await managementApi.unlinkParentStudent(linkId)
    ui.notify('Veli-öğrenci bağlantısı kaldırıldı.', 'info')
    await Promise.all([loadStudents(), loadParents()])
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Bağlantı kaldırılamadı.', 'error')
  }
}

onMounted(async () => {
  await Promise.all([loadClasses(), loadStudents(), loadParents()])
})
</script>

<template>
  <div class="space-y-5">
    <!-- School Admin Tabs: Öğrenciler | Veliler (Windows Pivot Strip) -->
    <div v-if="isSchoolAdmin" class="flex flex-wrap gap-1 border-b border-black/[0.08] pb-0 dark:border-white/[0.08]">
      <button
        v-for="tab in [
          { id: 'students', label: 'Öğrenciler' },
          { id: 'parents', label: 'Veliler & Öğrenci Bağlantıları' },
        ]"
        :key="tab.id"
        type="button"
        :class="[
          'relative rounded-t-[4px] px-4 py-2 text-[13px] transition',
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

    <template v-if="activeTab === 'students'">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h2 class="text-lg font-bold text-slate-900 dark:text-white">
          {{ isTeacher ? 'Atandığım Sınıfların Öğrencileri' : 'Öğrenci Yönetimi' }}
        </h2>
        <div class="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
          <span>Toplam {{ meta.total }} öğrenci</span>
          <template v-if="isTeacher && Array.isArray(meta.assigned_classes)">
            <span>·</span>
            <span v-if="meta.assigned_classes.length === 0" class="font-semibold text-amber-600 dark:text-amber-400">
              Henüz sınıf atamanız yapılmamış
            </span>
            <span
              v-for="ac in meta.assigned_classes"
              :key="ac.id"
              class="rounded-full bg-brand-50 px-2 py-0.5 font-bold text-brand-700 dark:bg-brand-950/60 dark:text-brand-300"
            >
              {{ ac.label }}
            </span>
          </template>
        </div>
      </div>
      <div v-if="isSchoolAdmin" class="flex flex-wrap gap-2">
        <button
          type="button"
          class="btn-secondary"
          @click="importOpen = true"
        >
          <Upload class="h-4 w-4" />
          <span>Excel İçe Aktar</span>
        </button>
        <button type="button" class="btn-primary" @click="openCreate">
          <Plus class="h-4 w-4" />
          <span>Yeni Öğrenci</span>
        </button>
      </div>
    </div>

    <!-- Filters -->
    <div class="card flex flex-wrap items-center gap-3 p-4">
      <div class="relative min-w-[220px] flex-1">
        <Search class="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-slate-400" />
        <input
          v-model="search"
          type="text"
          placeholder="Öğrenci no, ad veya soyad ara..."
          class="input-field pl-9"
        />
      </div>
      <select v-model="selectedClassId" class="input-field w-auto min-w-[160px]">
        <option value="">{{ isTeacher ? 'Atandığım Tüm Sınıflar' : 'Tüm Sınıflar' }}</option>
        <option v-for="cls in visibleClassOptions" :key="cls.id" :value="cls.id">
          {{ cls.grade }}-{{ cls.section }} ({{ cls.student_count }})
        </option>
      </select>
    </div>

    <!-- Table -->
    <div class="card overflow-hidden">
      <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
          <thead class="bg-slate-50 text-xs uppercase text-slate-500 dark:bg-slate-800/70 dark:text-slate-400">
            <tr>
              <th class="px-4 py-3 font-semibold">Öğrenci No</th>
              <th class="px-4 py-3 font-semibold">Ad Soyad</th>
              <th class="px-4 py-3 font-semibold">Sınıf</th>
              <th class="px-4 py-3 font-semibold">Bağlı Veliler</th>
              <th class="px-4 py-3 font-semibold">Öğrenci Tel</th>
              <th class="px-4 py-3 text-right font-semibold">İşlemler</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <tr v-if="loading">
              <td colspan="6" class="px-4 py-8 text-center text-slate-400">Yükleniyor...</td>
            </tr>
            <tr v-else-if="students.length === 0">
              <td colspan="6" class="px-4 py-8 text-center text-slate-500">Kriterlere uygun öğrenci bulunamadı.</td>
            </tr>
            <tr v-for="st in students" :key="st.id" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
              <td class="px-4 py-3 font-mono font-semibold text-slate-900 dark:text-white">{{ st.student_no }}</td>
              <td class="px-4 py-3 font-medium text-slate-800 dark:text-slate-200">{{ st.name }} {{ st.surname }}</td>
              <td class="px-4 py-3">
                <span v-if="st.class_grade" class="rounded-[4px] bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand-700 dark:bg-brand-950/60 dark:text-brand-300">
                  {{ st.class_grade }}-{{ st.class_section }}
                </span>
                <span v-else class="text-xs text-slate-400">Sınıfsız</span>
              </td>
              <td class="px-4 py-3 text-xs">
                <div class="flex flex-wrap items-center gap-1">
                  <span
                    v-for="lp in st.linked_parents || []"
                    :key="lp.link_id"
                    class="inline-flex items-center gap-1 rounded-[4px] border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-200"
                  >
                    <span>{{ lp.full_name }}</span>
                    <span v-if="lp.phone" class="font-mono text-[10px] opacity-80">({{ lp.phone }})</span>
                    <button
                      v-if="isSchoolAdmin"
                      type="button"
                      class="ml-0.5 text-rose-500 hover:text-rose-700"
                      title="Veli Bağlantısını Kaldır"
                      @click="unlinkParent(lp.link_id)"
                    >
                      ×
                    </button>
                  </span>
                  <span v-if="!(st.linked_parents || []).length" class="text-slate-400">
                    {{ st.phone_parent1 || 'Veli yok' }}
                  </span>
                </div>
              </td>
              <td class="px-4 py-3 font-mono text-xs text-slate-600 dark:text-slate-400">{{ st.user_phone || st.phone_student || '—' }}</td>
              <td class="px-4 py-3 text-right">
                <div class="inline-flex items-center gap-1">
                  <button
                    v-if="isSchoolAdmin"
                    type="button"
                    class="inline-flex items-center gap-1 rounded-[4px] border border-black/[0.09] bg-[#f9f9f9] px-2 py-1 text-[11px] font-semibold text-[#0067c0] transition hover:border-[#0067c0]/60 hover:bg-[#eff6fc] dark:border-white/[0.1] dark:bg-[#252525] dark:text-[#60cdff]"
                    title="Bu öğrenciye veli tanımla veya kayıtlı veli bağla"
                    @click="openAttachParentModal(st)"
                  >
                    <UserPlus class="h-3.5 w-3.5" />
                    <span class="hidden sm:inline">Veli</span>
                  </button>
                  <button
                    v-if="isSchoolAdmin"
                    type="button"
                    class="rounded-[4px] p-1.5 text-slate-500 hover:bg-brand-50 hover:text-brand-600 dark:hover:bg-brand-950/40"
                    :title="st.user_phone ? `Giriş Telefonu: ${st.user_phone}` : 'Öğrenci Giriş Hesabı Oluştur'"
                    @click="openAccountModal(st)"
                  >
                    <KeyRound :class="['h-4 w-4', st.user_phone || st.user_email ? 'text-emerald-600' : '']" />
                  </button>
                  <button
                    v-if="isSchoolAdmin"
                    type="button"
                    class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-brand-600 dark:hover:bg-slate-800"
                    @click="openEdit(st)"
                  >
                    <Pencil class="h-4 w-4" />
                  </button>
                  <button
                    v-if="isSchoolAdmin"
                    type="button"
                    class="rounded-lg p-1.5 text-slate-500 hover:bg-rose-50 hover:text-rose-600 dark:hover:bg-rose-950/40"
                    @click="handleDelete(st)"
                  >
                    <Trash2 class="h-4 w-4" />
                  </button>
                  <span v-if="isTeacher" class="text-[11px] font-medium text-emerald-600 dark:text-emerald-400">
                    Yetkili Sınıf
                  </span>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Pagination -->
      <div class="flex items-center justify-between border-t border-slate-200 px-4 py-3 text-xs text-slate-500 dark:border-slate-800">
        <span>Sayfa {{ meta.page }} / {{ meta.total_pages }} ({{ meta.total }} kayıt)</span>
        <div class="flex items-center gap-1">
          <button type="button" class="btn-secondary px-2 py-1" :disabled="meta.page <= 1" @click="goPage(meta.page - 1)">
            <ChevronLeft class="h-4 w-4" />
          </button>
          <button type="button" class="btn-secondary px-2 py-1" :disabled="meta.page >= meta.total_pages" @click="goPage(meta.page + 1)">
            <ChevronRight class="h-4 w-4" />
          </button>
        </div>
      </div>
    </div>

    <!-- Create/Edit Modal -->
    <div v-if="modalOpen" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-sm">
      <div class="card w-full max-w-lg overflow-hidden">
        <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4 dark:border-slate-800">
          <h3 class="text-base font-semibold text-slate-900 dark:text-white">
            {{ editingId ? 'Öğrenciyi Düzenle' : 'Yeni Öğrenci Ekle' }}
          </h3>
          <button type="button" class="rounded p-1 text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" @click="modalOpen = false">
            <X class="h-5 w-5" />
          </button>
        </div>

        <form class="space-y-4 p-5" @submit.prevent="handleSave">
          <div class="grid gap-4 sm:grid-cols-2">
            <div>
              <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300">Öğrenci No *</label>
              <input v-model="form.student_no" required class="input-field" placeholder="20260101" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300">Sınıf</label>
              <select v-model="form.class_id" class="input-field">
                <option value="">Sınıfsız</option>
                <option v-for="cls in classes" :key="cls.id" :value="cls.id">{{ cls.grade }}-{{ cls.section }}</option>
              </select>
            </div>
            <div>
              <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300">Ad *</label>
              <input v-model="form.name" required class="input-field" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300">Soyad *</label>
              <input v-model="form.surname" required class="input-field" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300">Veli 1 Telefon</label>
              <input v-model="form.phone_parent1" class="input-field" placeholder="05XXXXXXXXX" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300">Öğrenci Telefon</label>
              <input v-model="form.phone_student" class="input-field" placeholder="05XXXXXXXXX" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300">Doğum Yılı</label>
              <input v-model="form.birth_year" type="number" min="1990" max="2025" class="input-field" placeholder="2009" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300">Veli 2 Telefon</label>
              <input v-model="form.phone_parent2" class="input-field" placeholder="05XXXXXXXXX" />
            </div>
          </div>

          <div class="flex justify-end gap-2 pt-2">
            <button type="button" class="btn-secondary" @click="modalOpen = false">Vazgeç</button>
            <button type="submit" class="btn-primary" :disabled="saving">{{ saving ? 'Kaydediliyor...' : 'Kaydet' }}</button>
          </div>
        </form>
      </div>
    </div>

    <!-- Student Login Account Modal (Phone-first Windows Dialog) -->
    <div v-if="accountModal.open" class="fixed inset-0 z-50 flex items-center justify-center bg-black/45 p-4 backdrop-blur-[2px]">
      <form class="win-dialog w-full max-w-md overflow-hidden" @submit.prevent="saveStudentAccount">
        <div class="flex h-10 items-center justify-between border-b border-black/[0.08] bg-[#f3f3f3] pl-4 pr-0 dark:border-white/[0.08] dark:bg-[#202020]">
          <h3 class="truncate text-[13px] font-semibold text-[#1a1a1a] dark:text-[#f3f3f3]">
            Öğrenci Giriş Hesabı — {{ accountModal.student?.name }} {{ accountModal.student?.surname }}
          </h3>
          <button type="button" class="win-caption-close h-10" @click="accountModal.open = false">
            <X class="h-4 w-4" />
          </button>
        </div>
        <div class="space-y-3 p-5">
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">Giriş Telefon Numarası *</label>
            <input v-model="accountModal.phone" type="tel" required class="input-field font-mono" placeholder="05XXXXXXXXX" />
            <p class="mt-1 text-[11px] text-slate-400">Bu telefon numarası kurum içinde benzersiz olmalıdır.</p>
          </div>
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">Parola (en az 6 karakter) *</label>
            <input v-model="accountModal.password" type="password" minlength="6" required class="input-field" placeholder="••••••••" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">E-posta (Opsiyonel)</label>
            <input v-model="accountModal.email" type="email" class="input-field" placeholder="ogrenci@okul.test" />
          </div>
        </div>
        <div class="flex justify-end gap-2 border-t border-black/[0.08] bg-[#f3f3f3] px-5 py-3 dark:border-white/[0.08] dark:bg-[#202020]">
          <button type="button" class="btn-secondary text-xs" @click="accountModal.open = false">Vazgeç</button>
          <button type="submit" class="btn-primary text-xs" :disabled="saving">{{ saving ? 'Kaydediliyor...' : 'Hesabı Kaydet' }}</button>
        </div>
      </form>
    </div>

    <!-- Inline Attach / Create Parent Modal directly from Students Row -->
    <div v-if="parentAttachModal.open" class="fixed inset-0 z-50 flex items-center justify-center bg-black/45 p-4 backdrop-blur-[2px]">
      <form class="win-dialog w-full max-w-md overflow-hidden" @submit.prevent="saveAttachParent">
        <div class="flex h-10 items-center justify-between border-b border-black/[0.08] bg-[#f3f3f3] pl-4 pr-0 dark:border-white/[0.08] dark:bg-[#202020]">
          <h3 class="truncate text-[13px] font-semibold text-[#1a1a1a] dark:text-[#f3f3f3]">
            Veli Tanımla — {{ parentAttachModal.student?.name }} {{ parentAttachModal.student?.surname }}
          </h3>
          <button type="button" class="win-caption-close h-10" @click="parentAttachModal.open = false">
            <X class="h-4 w-4" />
          </button>
        </div>

        <div class="space-y-3 p-5">
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">Veli Telefon Numarası *</label>
            <input
              v-model="parentAttachModal.phone"
              type="tel"
              required
              placeholder="05XXXXXXXXX"
              class="input-field font-mono"
              @input="triggerParentPhoneLookup(parentAttachModal.phone)"
            />
            <p class="mt-1 text-[11px] text-slate-500">
              Daha önce kayıtlı bir veli telefonu girerseniz mevcut veli hesabı bu öğrenciye otomatik bağlanır.
            </p>
          </div>

          <div
            v-if="parentAttachModal.existingParent"
            class="rounded-[4px] border border-emerald-300 bg-emerald-50 p-3 text-xs text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200"
          >
            <div class="flex items-center gap-1.5 font-semibold">
              <CheckCircle2 class="h-4 w-4 text-emerald-600" />
              <span>Kayıtlı Veli Bulundu: {{ parentAttachModal.existingParent.full_name }}</span>
            </div>
            <p class="mt-1 text-[11px] opacity-90">
              Yeni hesap açılmadan doğrudan <strong>{{ parentAttachModal.student?.name }} {{ parentAttachModal.student?.surname }}</strong> öğrencisine bağlanacaktır.
              <span v-if="parentAttachModal.existingParent.children?.length">
                (Mevcut bağlı öğrenciler: {{ parentAttachModal.existingParent.children.map((c) => c.full_name).join(', ') }})
              </span>
            </p>
          </div>

          <template v-else>
            <div class="grid gap-3 sm:grid-cols-2">
              <div>
                <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">Veli Adı *</label>
                <input v-model="parentAttachModal.name" required placeholder="Ad" class="input-field" />
              </div>
              <div>
                <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">Veli Soyadı *</label>
                <input v-model="parentAttachModal.surname" required placeholder="Soyad" class="input-field" />
              </div>
            </div>
            <div>
              <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">Veli Giriş Parolası (en az 6 karakter) *</label>
              <input v-model="parentAttachModal.password" type="password" minlength="6" required placeholder="••••••••" class="input-field" />
            </div>
          </template>

          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">Yakınlık</label>
            <select v-model="parentAttachModal.relation" class="input-field">
              <option value="Anne">Anne</option>
              <option value="Baba">Baba</option>
              <option value="Veli">Veli</option>
            </select>
          </div>
        </div>

        <div class="flex justify-end gap-2 border-t border-black/[0.08] bg-[#f3f3f3] px-5 py-3 dark:border-white/[0.08] dark:bg-[#202020]">
          <button type="button" class="btn-secondary text-xs" @click="parentAttachModal.open = false">Vazgeç</button>
          <button type="submit" class="btn-primary text-xs" :disabled="parentAttachModal.saving">
            {{
              parentAttachModal.saving
                ? 'Kaydediliyor...'
                : parentAttachModal.existingParent
                  ? 'Mevcut Veliyi Bağla'
                  : 'Veli Oluştur ve Bağla'
            }}
          </button>
        </div>
      </form>
    </div>

    <ExcelImportModal
      :open="importOpen"
      type="students"
      title="Excel ile Toplu Öğrenci İçe Aktar"
      @close="importOpen = false"
      @imported="loadStudents"
    />
    </template>

    <!-- PARENTS & MULTI-CHILD LINKS (School Admin) -->
    <div v-else-if="activeTab === 'parents' && isSchoolAdmin" class="grid gap-6 lg:grid-cols-2">
      <div class="card space-y-4 p-5">
        <div>
          <h3 class="text-base font-semibold text-slate-900 dark:text-white">Yeni Veli Hesabı Ekle</h3>
          <p class="text-xs text-slate-500">Bir veliye sağ taraftan birden fazla öğrenci bağlayabilirsiniz.</p>
        </div>
        <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="addParent">
          <input v-model="parentForm.name" required placeholder="Ad *" class="input-field" />
          <input v-model="parentForm.surname" required placeholder="Soyad *" class="input-field" />
          <input v-model="parentForm.phone" type="tel" required placeholder="Telefon (05XXXXXXXXX) *" class="input-field font-mono" />
          <input v-model="parentForm.password" type="password" minlength="6" required placeholder="Parola *" class="input-field" />
          <input v-model="parentForm.email" type="email" placeholder="E-posta (Opsiyonel)" class="input-field sm:col-span-2" />
          <button type="submit" class="btn-primary sm:col-span-2"><Plus class="h-4 w-4" /> Veli Hesabı Oluştur</button>
        </form>

        <div class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
          <div v-for="p in parents" :key="p.id" class="space-y-2 py-3">
            <div class="flex items-center justify-between gap-2">
              <div>
                <div class="font-semibold text-slate-900 dark:text-white">{{ p.name }} {{ p.surname }}</div>
                <div class="font-mono text-xs text-slate-500">{{ p.phone || 'Telefon yok' }} {{ p.email ? `· ${p.email}` : '' }}</div>
              </div>
              <button
                type="button"
                :class="[
                  'inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-semibold',
                  Number(p.is_active)
                    ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300'
                    : 'bg-slate-200 text-slate-600 dark:bg-slate-800 dark:text-slate-400',
                ]"
                @click="toggleParent(p)"
              >
                <UserCheck v-if="Number(p.is_active)" class="h-3.5 w-3.5" />
                <UserX v-else class="h-3.5 w-3.5" />
                {{ Number(p.is_active) ? 'Aktif' : 'Pasif' }}
              </button>
            </div>
            <div class="flex flex-wrap gap-1.5">
              <span
                v-for="ch in p.children || []"
                :key="ch.link_id"
                class="inline-flex items-center gap-1 rounded-full bg-brand-50 px-2.5 py-0.5 text-xs font-semibold text-brand-700 dark:bg-brand-950/60 dark:text-brand-300"
              >
                <span>{{ ch.full_name }} ({{ ch.class_label }}) · {{ ch.relation }}</span>
                <button type="button" class="ml-0.5 text-rose-500 hover:text-rose-700" title="Bağlantıyı Kaldır" @click="unlinkParent(ch.link_id)">×</button>
              </span>
              <span v-if="!(p.children || []).length" class="text-xs text-slate-400">Bağlı öğrenci yok</span>
            </div>
          </div>
        </div>
      </div>

      <div class="card space-y-4 p-5">
        <div>
          <h3 class="text-base font-semibold text-slate-900 dark:text-white">Veliye Öğrenci Bağla (Çoklu Öğrenci)</h3>
          <p class="text-xs text-slate-500">Aynı veli hesabına birden fazla kardeş/öğrenci ekleyebilirsiniz.</p>
        </div>
        <form class="space-y-3" @submit.prevent="linkParent">
          <div>
            <label class="mb-1 block text-xs font-medium">Veli</label>
            <select v-model="parentLinkForm.parent_user_id" required class="input-field">
              <option value="">Veli Seçin</option>
              <option v-for="p in parents" :key="p.id" :value="p.id">{{ p.name }} {{ p.surname }} ({{ p.phone || p.email }})</option>
            </select>
          </div>
          <div>
            <label class="mb-1 block text-xs font-medium">Öğrenci</label>
            <select v-model="parentLinkForm.student_id" required class="input-field">
              <option value="">Öğrenci Seçin</option>
              <option v-for="st in allStudentsForLink" :key="st.id" :value="st.id">
                {{ st.student_no }} – {{ st.name }} {{ st.surname }} ({{ st.class_grade ? `${st.class_grade}-${st.class_section}` : 'Sınıfsız' }})
              </option>
            </select>
          </div>
          <div>
            <label class="mb-1 block text-xs font-medium">Yakınlık</label>
            <select v-model="parentLinkForm.relation" class="input-field">
              <option value="Anne">Anne</option>
              <option value="Baba">Baba</option>
              <option value="Veli">Veli</option>
            </select>
          </div>
          <button type="submit" class="btn-primary w-full"><Plus class="h-4 w-4" /> Öğrenciyi Veliye Bağla</button>
        </form>
      </div>
    </div>
  </div>
</template>
