<script setup>
import { computed, onMounted, ref } from 'vue'
import { managementApi } from '@/api/management'
import { useUiStore } from '@/stores/ui'
import ExcelImportModal from '@/components/forms/ExcelImportModal.vue'
import {
  Plus,
  Trash2,
  Upload,
  UserCheck,
  UserX,
  Users,
  Layers,
  Check,
  X,
  Search,
} from 'lucide-vue-next'

const ui = useUiStore()
const activeTab = ref('classes') // classes | subjects | teachers

const classes = ref([])
const subjects = ref([])
const teachers = ref([])
const assignments = ref([])

const classForm = ref({ grade: 12, section: 'C' })
const subjectForm = ref({ name: '', code: '' })
const teacherForm = ref({ name: '', surname: '', email: '', phone: '', password: '' })

const importModal = ref({ open: false, type: 'classes', title: '' })

// Multi-select modal: Assign multiple teachers to a class
const classTeacherModal = ref({
  open: false,
  cls: null,
  selectedTeacherIds: [],
  subjectId: '',
  search: '',
  saving: false,
})

// Multi-select modal: Assign multiple classes to a teacher
const teacherClassModal = ref({
  open: false,
  teacher: null,
  selectedClassIds: [],
  subjectId: '',
  search: '',
  saving: false,
})

// Derived map: classId -> [{ teacher_id, name, subjects: [] }]
const teachersByClassId = computed(() => {
  const map = new Map()
  for (const a of assignments.value) {
    const cid = Number(a.class_id)
    const tid = Number(a.teacher_id)
    if (!map.has(cid)) map.set(cid, new Map())
    const inner = map.get(cid)
    if (!inner.has(tid)) {
      inner.set(tid, {
        teacher_id: tid,
        name: `${a.teacher_name} ${a.teacher_surname}`.trim(),
        subjects: [],
      })
    }
    if (a.subject_name) {
      const entry = inner.get(tid)
      if (!entry.subjects.includes(a.subject_name)) {
        entry.subjects.push(a.subject_name)
      }
    }
  }
  const out = {}
  for (const [cid, inner] of map.entries()) {
    out[cid] = Array.from(inner.values())
  }
  return out
})

// Derived map: teacherId -> [{ class_id, label, subjects: [] }]
const classesByTeacherId = computed(() => {
  const map = new Map()
  for (const a of assignments.value) {
    const tid = Number(a.teacher_id)
    const cid = Number(a.class_id)
    if (!map.has(tid)) map.set(tid, new Map())
    const inner = map.get(tid)
    if (!inner.has(cid)) {
      inner.set(cid, {
        class_id: cid,
        label: `${a.grade}-${a.section}`,
        subjects: [],
      })
    }
    if (a.subject_name) {
      const entry = inner.get(cid)
      if (!entry.subjects.includes(a.subject_name)) {
        entry.subjects.push(a.subject_name)
      }
    }
  }
  const out = {}
  for (const [tid, inner] of map.entries()) {
    out[tid] = Array.from(inner.values())
  }
  return out
})

const filteredModalTeachers = computed(() => {
  const q = classTeacherModal.value.search.trim().toLowerCase()
  if (!q) return teachers.value
  return teachers.value.filter(
    (t) =>
      `${t.name} ${t.surname}`.toLowerCase().includes(q) ||
      String(t.email || '').toLowerCase().includes(q)
  )
})

const filteredModalClasses = computed(() => {
  const q = teacherClassModal.value.search.trim().toLowerCase()
  if (!q) return classes.value
  return classes.value.filter((c) => `${c.grade}-${c.section}`.toLowerCase().includes(q))
})

async function loadAll() {
  try {
    const [c, s, t] = await Promise.all([
      managementApi.listClasses(),
      managementApi.listSubjects(),
      managementApi.listTeachers(),
    ])
    classes.value = c
    subjects.value = s
    teachers.value = t.teachers
    assignments.value = t.assignments
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Veriler yüklenemedi.', 'error')
  }
}

async function addClass() {
  try {
    await managementApi.createClass({
      grade: Number(classForm.value.grade),
      section: classForm.value.section,
    })
    ui.notify('Sınıf eklendi.', 'success')
    classForm.value.section = ''
    await loadAll()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Sınıf eklenemedi.', 'error')
  }
}

async function removeClass(cls) {
  const ok = await ui.confirm({
    title: 'Sınıfı Sil',
    message: `${cls.grade}-${cls.section} sınıfını silmek istediğinize emin misiniz?`,
    detail: 'Bu sınıfa bağlı öğretmen atamaları kaldırılır; işlem geri alınamaz.',
    confirmText: 'Sınıfı Sil',
    variant: 'danger',
  })
  if (!ok) return
  try {
    await managementApi.deleteClass(cls.id)
    ui.notify('Sınıf silindi.', 'info')
    await loadAll()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Silinemedi.', 'error')
  }
}

function openClassTeacherModal(cls) {
  const existing = teachersByClassId.value[Number(cls.id)] || []
  classTeacherModal.value = {
    open: true,
    cls,
    selectedTeacherIds: existing.map((e) => Number(e.teacher_id)),
    subjectId: '',
    search: '',
    saving: false,
  }
}

function toggleTeacherInClassModal(teacherId) {
  const id = Number(teacherId)
  const list = classTeacherModal.value.selectedTeacherIds
  const idx = list.indexOf(id)
  if (idx >= 0) {
    list.splice(idx, 1)
  } else {
    list.push(id)
  }
}

function selectAllTeachersInModal() {
  classTeacherModal.value.selectedTeacherIds = filteredModalTeachers.value.map((t) => Number(t.id))
}

function clearAllTeachersInModal() {
  classTeacherModal.value.selectedTeacherIds = []
}

async function saveClassTeachers() {
  const cls = classTeacherModal.value.cls
  if (!cls) return
  classTeacherModal.value.saving = true
  try {
    const res = await managementApi.syncClassTeachers(cls.id, {
      teacher_ids: classTeacherModal.value.selectedTeacherIds,
      subject_id: classTeacherModal.value.subjectId ? Number(classTeacherModal.value.subjectId) : null,
    })
    assignments.value = res.assignments || assignments.value
    ui.notify(`${cls.grade}-${cls.section} sınıfının öğretmen atamaları güncellendi.`, 'success')
    classTeacherModal.value.open = false
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Öğretmen atamaları kaydedilemedi.', 'error')
  } finally {
    classTeacherModal.value.saving = false
  }
}

function openTeacherClassModal(teacher) {
  const existing = classesByTeacherId.value[Number(teacher.id)] || []
  teacherClassModal.value = {
    open: true,
    teacher,
    selectedClassIds: existing.map((e) => Number(e.class_id)),
    subjectId: '',
    search: '',
    saving: false,
  }
}

function toggleClassInTeacherModal(classId) {
  const id = Number(classId)
  const list = teacherClassModal.value.selectedClassIds
  const idx = list.indexOf(id)
  if (idx >= 0) {
    list.splice(idx, 1)
  } else {
    list.push(id)
  }
}

function selectAllClassesInModal() {
  teacherClassModal.value.selectedClassIds = filteredModalClasses.value.map((c) => Number(c.id))
}

function clearAllClassesInModal() {
  teacherClassModal.value.selectedClassIds = []
}

async function saveTeacherClasses() {
  const teacher = teacherClassModal.value.teacher
  if (!teacher) return
  teacherClassModal.value.saving = true
  try {
    const res = await managementApi.syncTeacherClasses(teacher.id, {
      class_ids: teacherClassModal.value.selectedClassIds,
      subject_id: teacherClassModal.value.subjectId ? Number(teacherClassModal.value.subjectId) : null,
    })
    assignments.value = res.assignments || assignments.value
    ui.notify(`${teacher.name} ${teacher.surname} için sınıf atamaları güncellendi.`, 'success')
    teacherClassModal.value.open = false
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Sınıf atamaları kaydedilemedi.', 'error')
  } finally {
    teacherClassModal.value.saving = false
  }
}

async function addSubject() {
  try {
    await managementApi.createSubject(subjectForm.value)
    ui.notify('Ders eklendi.', 'success')
    subjectForm.value = { name: '', code: '' }
    await loadAll()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Ders eklenemedi.', 'error')
  }
}

async function removeSubject(sub) {
  const ok = await ui.confirm({
    title: 'Dersi Sil',
    message: `"${sub.name}" (${sub.code}) dersini silmek istediğinize emin misiniz?`,
    detail: 'Bu ders sistemden kalıcı olarak kaldırılacaktır.',
    confirmText: 'Dersi Sil',
    variant: 'danger',
  })
  if (!ok) return
  try {
    await managementApi.deleteSubject(sub.id)
    ui.notify('Ders silindi.', 'info')
    await loadAll()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Silinemedi.', 'error')
  }
}

async function addTeacher() {
  try {
    await managementApi.createTeacher(teacherForm.value)
    ui.notify('Öğretmen eklendi.', 'success')
    teacherForm.value = { name: '', surname: '', email: '', phone: '', password: '' }
    await loadAll()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Öğretmen eklenemedi.', 'error')
  }
}

async function toggleTeacher(t) {
  try {
    await managementApi.toggleTeacher(t.id)
    ui.notify('Öğretmen durumu güncellendi.', 'info')
    await loadAll()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'İşlem başarısız.', 'error')
  }
}

function openImport(type, title) {
  importModal.value = { open: true, type, title }
}

onMounted(loadAll)
</script>

<template>
  <div class="space-y-5">
    <!-- Tabs: Sınıflar | Dersler | Öğretmenler (Windows Pivot Strip) -->
    <div class="flex flex-wrap gap-1 border-b border-black/[0.08] pb-0 dark:border-white/[0.08]">
      <button
        v-for="tab in [
          { id: 'classes', label: 'Sınıflar', count: classes.length },
          { id: 'subjects', label: 'Dersler', count: subjects.length },
          { id: 'teachers', label: 'Öğretmenler', count: teachers.length },
        ]"
        :key="tab.id"
        type="button"
        :class="[
          'relative inline-flex items-center gap-2 rounded-t-[4px] px-4 py-2 text-[13px] transition',
          activeTab === tab.id
            ? 'bg-white font-semibold text-[#0067c0] dark:bg-[#2b2b2b] dark:text-[#60cdff]'
            : 'text-[#5c5c5c] hover:bg-black/[0.03] hover:text-[#1a1a1a] dark:text-[#b0b0b0] dark:hover:bg-white/[0.04] dark:hover:text-white',
        ]"
        @click="activeTab = tab.id"
      >
        <span>{{ tab.label }}</span>
        <span
          :class="[
            'rounded-[3px] px-1.5 py-0.5 text-[11px] font-semibold',
            activeTab === tab.id
              ? 'bg-[#eff6fc] text-[#0067c0] dark:bg-[#0067c0]/25 dark:text-[#60cdff]'
              : 'bg-black/[0.05] text-[#5c5c5c] dark:bg-white/[0.08] dark:text-[#b0b0b0]',
          ]"
        >
          {{ tab.count }}
        </span>
        <span
          v-if="activeTab === tab.id"
          class="absolute inset-x-1 bottom-0 h-[2.5px] rounded-t-full bg-[#0067c0] dark:bg-[#60cdff]"
        />
      </button>
    </div>

    <!-- CLASSES -->
    <div v-if="activeTab === 'classes'" class="space-y-4">
      <div class="card flex flex-wrap items-end justify-between gap-3 p-4">
        <form class="flex flex-wrap items-end gap-3" @submit.prevent="addClass">
          <div>
            <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300">Sınıf Düzeyi</label>
            <input v-model="classForm.grade" type="number" min="1" max="13" required class="input-field w-28" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300">Şube</label>
            <input v-model="classForm.section" required maxlength="20" placeholder="A, B, FEN..." class="input-field w-32" />
          </div>
          <button type="submit" class="btn-primary">
            <Plus class="h-4 w-4" /> Sınıf Ekle
          </button>
        </form>
        <button type="button" class="btn-secondary" @click="openImport('classes', 'Excel ile Toplu Sınıf İçe Aktar')">
          <Upload class="h-4 w-4" /> Excel İçe Aktar
        </button>
      </div>

      <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        <div
          v-for="cls in classes"
          :key="cls.id"
          class="card flex flex-col justify-between gap-3 p-4 transition hover:border-brand-300 dark:hover:border-brand-700"
        >
          <div class="flex items-start justify-between gap-2">
            <div>
              <div class="text-lg font-bold text-slate-900 dark:text-white">{{ cls.grade }}-{{ cls.section }}</div>
              <div class="text-xs text-slate-500">{{ cls.academic_year_name }} · {{ cls.student_count }} öğrenci</div>
            </div>
            <button
              type="button"
              class="rounded-lg p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600 dark:hover:bg-rose-950/40"
              title="Sınıfı Sil"
              @click="removeClass(cls)"
            >
              <Trash2 class="h-4 w-4" />
            </button>
          </div>

          <!-- Assigned Teachers on this Class -->
          <div class="space-y-2 border-t border-slate-100 pt-2.5 dark:border-slate-800">
            <div class="flex items-center justify-between gap-2">
              <span class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">
                Atanan Öğretmenler ({{ (teachersByClassId[cls.id] || []).length }})
              </span>
              <button
                type="button"
                class="inline-flex items-center gap-1 rounded-lg bg-brand-50 px-2.5 py-1 text-xs font-semibold text-brand-700 transition hover:bg-brand-100 dark:bg-brand-950/60 dark:text-brand-300 dark:hover:bg-brand-900/60"
                @click="openClassTeacherModal(cls)"
              >
                <Users class="h-3.5 w-3.5" /> Öğretmen Ata
              </button>
            </div>
            <div class="flex flex-wrap gap-1.5">
              <span
                v-for="t in teachersByClassId[cls.id] || []"
                :key="t.teacher_id"
                class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300"
              >
                <span>{{ t.name }}</span>
                <span v-if="t.subjects.length" class="text-[10px] text-emerald-600/80 dark:text-emerald-400/80">
                  ({{ t.subjects.join(', ') }})
                </span>
              </span>
              <span v-if="!(teachersByClassId[cls.id] || []).length" class="text-xs text-slate-400">
                Henüz öğretmen atanmamış
              </span>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- SUBJECTS -->
    <div v-if="activeTab === 'subjects'" class="space-y-4">
      <div class="card flex flex-wrap items-end justify-between gap-3 p-4">
        <form class="flex flex-1 flex-wrap items-end gap-3" @submit.prevent="addSubject">
          <div class="min-w-[200px] flex-1">
            <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300">Ders Adı</label>
            <input v-model="subjectForm.name" required placeholder="Fizik, Kimya..." class="input-field" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300">Ders Kodu</label>
            <input v-model="subjectForm.code" required placeholder="FIZ" class="input-field w-32 uppercase" />
          </div>
          <button type="submit" class="btn-primary">
            <Plus class="h-4 w-4" /> Ders Ekle
          </button>
        </form>
        <button type="button" class="btn-secondary" @click="openImport('subjects', 'Excel ile Toplu Ders İçe Aktar')">
          <Upload class="h-4 w-4" /> Excel İçe Aktar
        </button>
      </div>

      <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div v-for="sub in subjects" :key="sub.id" class="card flex items-center justify-between p-4">
          <div>
            <div class="font-semibold text-slate-900 dark:text-white">{{ sub.name }}</div>
            <div class="font-mono text-xs text-brand-600 dark:text-brand-400">{{ sub.code }}</div>
          </div>
          <button
            type="button"
            class="rounded-lg p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600 dark:hover:bg-rose-950/40"
            @click="removeSubject(sub)"
          >
            <Trash2 class="h-4 w-4" />
          </button>
        </div>
      </div>
    </div>

    <!-- TEACHERS -->
    <div v-if="activeTab === 'teachers'" class="space-y-6">
      <div class="card space-y-4 p-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h3 class="text-base font-semibold text-slate-900 dark:text-white">Öğretmenler & Çoklu Sınıf Atama</h3>
            <p class="text-xs text-slate-500">Her öğretmene "Sınıf Ata" butonundan birden fazla sınıf seçerek atama yapabilirsiniz.</p>
          </div>
          <button type="button" class="btn-secondary" @click="openImport('teachers', 'Excel ile Toplu Öğretmen İçe Aktar')">
            <Upload class="h-4 w-4" /> Excel İçe Aktar
          </button>
        </div>

        <form class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5" @submit.prevent="addTeacher">
          <input v-model="teacherForm.name" required placeholder="Ad *" class="input-field" />
          <input v-model="teacherForm.surname" required placeholder="Soyad *" class="input-field" />
          <input v-model="teacherForm.phone" type="tel" required placeholder="Telefon (05XXXXXXXXX) *" class="input-field font-mono" />
          <input v-model="teacherForm.password" type="password" required minlength="6" placeholder="Geçici Parola *" class="input-field" />
          <button type="submit" class="btn-primary"><Plus class="h-4 w-4" /> Ekle</button>
        </form>

        <div class="divide-y divide-slate-100 dark:divide-slate-800">
          <div v-if="teachers.length === 0" class="py-8 text-center text-sm text-slate-400">
            Henüz öğretmen eklenmemiş.
          </div>
          <div
            v-for="t in teachers"
            :key="t.id"
            class="flex flex-col gap-3 py-3.5 sm:flex-row sm:items-center sm:justify-between"
          >
            <div class="space-y-1.5">
              <div class="flex flex-wrap items-center gap-2">
                <span class="font-semibold text-slate-900 dark:text-white">{{ t.name }} {{ t.surname }}</span>
                <span v-if="t.phone" class="font-mono text-xs text-slate-500">{{ t.phone }}</span>
                <span v-if="t.email" class="text-xs text-slate-400">· {{ t.email }}</span>
              </div>
              <div class="flex flex-wrap items-center gap-1.5">
                <span
                  v-for="c in classesByTeacherId[t.id] || []"
                  :key="c.class_id"
                  class="inline-flex items-center gap-1 rounded-full bg-brand-50 px-2.5 py-0.5 text-xs font-semibold text-brand-700 dark:bg-brand-950/60 dark:text-brand-300"
                >
                  <span>{{ c.label }}</span>
                  <span v-if="c.subjects.length" class="text-[10px] font-normal text-brand-600/80 dark:text-brand-400/80">
                    · {{ c.subjects.join(', ') }}
                  </span>
                </span>
                <span v-if="!(classesByTeacherId[t.id] || []).length" class="text-xs text-slate-400">
                  Henüz sınıf atanmamış
                </span>
              </div>
            </div>

            <div class="flex shrink-0 items-center gap-2">
              <button
                type="button"
                class="inline-flex items-center gap-1.5 rounded-lg bg-brand-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-brand-700"
                @click="openTeacherClassModal(t)"
              >
                <Layers class="h-3.5 w-3.5" />
                <span>Sınıf Ata ({{ (classesByTeacherId[t.id] || []).length }})</span>
              </button>
              <button type="button" class="btn-secondary px-2.5 py-1.5 text-xs" @click="toggleTeacher(t)">
                <UserCheck v-if="Number(t.is_active)" class="h-3.5 w-3.5 text-emerald-600" />
                <UserX v-else class="h-3.5 w-3.5 text-rose-500" />
                <span>{{ Number(t.is_active) ? 'Aktif' : 'Pasif' }}</span>
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- MULTI-SELECT MODAL: Assign Multiple Teachers to a Class (Windows Dialog) -->
    <div
      v-if="classTeacherModal.open"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/45 p-4 backdrop-blur-[2px]"
    >
      <div class="win-dialog flex max-h-[88vh] w-full max-w-lg flex-col overflow-hidden">
        <div class="flex h-10 items-center justify-between border-b border-black/[0.08] bg-[#f3f3f3] pl-4 pr-0 dark:border-white/[0.08] dark:bg-[#202020]">
          <h3 class="truncate text-[13px] font-semibold text-[#1a1a1a] dark:text-[#f3f3f3]">
            {{ classTeacherModal.cls?.grade }}-{{ classTeacherModal.cls?.section }} — Öğretmen Ata
          </h3>
          <button type="button" class="win-caption-close h-10" @click="classTeacherModal.open = false">
            <X class="h-4 w-4" />
          </button>
        </div>

        <div class="flex-1 space-y-3 overflow-y-auto p-5">
          <div class="grid gap-2.5 sm:grid-cols-2">
            <div class="relative">
              <Search class="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-slate-400" />
              <input
                v-model="classTeacherModal.search"
                type="text"
                placeholder="Öğretmen ara..."
                class="input-field pl-9 text-xs"
              />
            </div>
            <select v-model="classTeacherModal.subjectId" class="input-field text-xs">
              <option value="">Ders: Genel Sınıf Yetkisi (Opsiyonel)</option>
              <option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.name }} ({{ s.code }})</option>
            </select>
          </div>

          <div class="flex items-center justify-between text-xs">
            <span class="font-semibold text-brand-600 dark:text-brand-400">
              {{ classTeacherModal.selectedTeacherIds.length }} öğretmen seçili
            </span>
            <div class="flex gap-2">
              <button type="button" class="text-brand-600 hover:underline dark:text-brand-400" @click="selectAllTeachersInModal">
                Tümünü Seç
              </button>
              <span class="text-slate-300">|</span>
              <button type="button" class="text-slate-500 hover:underline" @click="clearAllTeachersInModal">
                Temizle
              </button>
            </div>
          </div>

          <div v-if="filteredModalTeachers.length === 0" class="rounded-xl border border-dashed border-slate-200 p-6 text-center text-xs text-slate-400 dark:border-slate-700">
            Eşleşen öğretmen bulunamadı.
          </div>

          <div v-else class="space-y-1.5">
            <label
              v-for="t in filteredModalTeachers"
              :key="t.id"
              :class="[
                'flex cursor-pointer items-center justify-between rounded-xl border p-3 transition',
                classTeacherModal.selectedTeacherIds.includes(Number(t.id))
                  ? 'border-brand-500 bg-brand-50/70 dark:border-brand-500 dark:bg-brand-950/40'
                  : 'border-slate-200 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/50',
              ]"
            >
              <div class="flex items-center gap-3">
                <input
                  type="checkbox"
                  :checked="classTeacherModal.selectedTeacherIds.includes(Number(t.id))"
                  class="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500"
                  @change="toggleTeacherInClassModal(t.id)"
                />
                <div>
                  <div class="text-sm font-semibold text-slate-900 dark:text-white">{{ t.name }} {{ t.surname }}</div>
                  <div class="text-[11px] text-slate-500">{{ t.email }}</div>
                </div>
              </div>
              <Check
                v-if="classTeacherModal.selectedTeacherIds.includes(Number(t.id))"
                class="h-4 w-4 text-brand-600 dark:text-brand-400"
              />
            </label>
          </div>
        </div>

        <div class="flex items-center justify-end gap-2 border-t border-black/[0.08] bg-[#f3f3f3] px-5 py-3 dark:border-white/[0.08] dark:bg-[#202020]">
          <button type="button" class="btn-secondary" @click="classTeacherModal.open = false">Vazgeç</button>
          <button
            type="button"
            class="btn-primary"
            :disabled="classTeacherModal.saving"
            @click="saveClassTeachers"
          >
            {{ classTeacherModal.saving ? 'Kaydediliyor...' : 'Atamaları Kaydet' }}
          </button>
        </div>
      </div>
    </div>

    <!-- MULTI-SELECT MODAL: Assign Multiple Classes to a Teacher (Windows Dialog) -->
    <div
      v-if="teacherClassModal.open"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/45 p-4 backdrop-blur-[2px]"
    >
      <div class="win-dialog flex max-h-[88vh] w-full max-w-lg flex-col overflow-hidden">
        <div class="flex h-10 items-center justify-between border-b border-black/[0.08] bg-[#f3f3f3] pl-4 pr-0 dark:border-white/[0.08] dark:bg-[#202020]">
          <h3 class="truncate text-[13px] font-semibold text-[#1a1a1a] dark:text-[#f3f3f3]">
            {{ teacherClassModal.teacher?.name }} {{ teacherClassModal.teacher?.surname }} — Sınıf Ata
          </h3>
          <button type="button" class="win-caption-close h-10" @click="teacherClassModal.open = false">
            <X class="h-4 w-4" />
          </button>
        </div>

        <div class="flex-1 space-y-3 overflow-y-auto p-5">
          <div class="grid gap-2.5 sm:grid-cols-2">
            <div class="relative">
              <Search class="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-slate-400" />
              <input
                v-model="teacherClassModal.search"
                type="text"
                placeholder="Sınıf ara (ör. 12-A)..."
                class="input-field pl-9 text-xs"
              />
            </div>
            <select v-model="teacherClassModal.subjectId" class="input-field text-xs">
              <option value="">Ders: Genel Sınıf Yetkisi (Opsiyonel)</option>
              <option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.name }} ({{ s.code }})</option>
            </select>
          </div>

          <div class="flex items-center justify-between text-xs">
            <span class="font-semibold text-brand-600 dark:text-brand-400">
              {{ teacherClassModal.selectedClassIds.length }} sınıf seçili
            </span>
            <div class="flex gap-2">
              <button type="button" class="text-brand-600 hover:underline dark:text-brand-400" @click="selectAllClassesInModal">
                Tümünü Seç
              </button>
              <span class="text-slate-300">|</span>
              <button type="button" class="text-slate-500 hover:underline" @click="clearAllClassesInModal">
                Temizle
              </button>
            </div>
          </div>

          <div v-if="filteredModalClasses.length === 0" class="rounded-xl border border-dashed border-slate-200 p-6 text-center text-xs text-slate-400 dark:border-slate-700">
            Eşleşen sınıf bulunamadı.
          </div>

          <div v-else class="grid grid-cols-2 gap-2 sm:grid-cols-3">
            <label
              v-for="c in filteredModalClasses"
              :key="c.id"
              :class="[
                'flex cursor-pointer items-center justify-between rounded-xl border p-3 transition',
                teacherClassModal.selectedClassIds.includes(Number(c.id))
                  ? 'border-brand-500 bg-brand-50/70 dark:border-brand-500 dark:bg-brand-950/40'
                  : 'border-slate-200 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/50',
              ]"
            >
              <div class="flex items-center gap-2.5">
                <input
                  type="checkbox"
                  :checked="teacherClassModal.selectedClassIds.includes(Number(c.id))"
                  class="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500"
                  @change="toggleClassInTeacherModal(c.id)"
                />
                <div>
                  <div class="text-sm font-bold text-slate-900 dark:text-white">{{ c.grade }}-{{ c.section }}</div>
                  <div class="text-[11px] text-slate-500">{{ c.student_count }} öğr.</div>
                </div>
              </div>
            </label>
          </div>
        </div>

        <div class="flex items-center justify-end gap-2 border-t border-black/[0.08] bg-[#f3f3f3] px-5 py-3 dark:border-white/[0.08] dark:bg-[#202020]">
          <button type="button" class="btn-secondary" @click="teacherClassModal.open = false">Vazgeç</button>
          <button
            type="button"
            class="btn-primary"
            :disabled="teacherClassModal.saving"
            @click="saveTeacherClasses"
          >
            {{ teacherClassModal.saving ? 'Kaydediliyor...' : 'Atamaları Kaydet' }}
          </button>
        </div>
      </div>
    </div>

    <ExcelImportModal
      :open="importModal.open"
      :type="importModal.type"
      :title="importModal.title"
      @close="importModal.open = false"
      @imported="loadAll"
    />
  </div>
</template>
