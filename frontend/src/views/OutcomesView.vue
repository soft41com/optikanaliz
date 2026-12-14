<script setup>
import { computed, onMounted, ref } from 'vue'
import { managementApi } from '@/api/management'
import { useUiStore } from '@/stores/ui'
import { Search, Lock, BookOpen, GraduationCap, Layers, X } from 'lucide-vue-next'

const ui = useUiStore()
const loading = ref(true)
const allOutcomes = ref([])
const examTypes = ref([])
const activeExamType = ref('LGS')
const activeSubject = ref('')
const search = ref('')

const activeExamMeta = computed(
  () => examTypes.value.find((e) => e.code === activeExamType.value) || null
)

const subjectsForActiveExam = computed(() => activeExamMeta.value?.subjects || [])

const totalAllOutcomes = computed(() => allOutcomes.value.length)

const normalizedQuery = computed(() => search.value.trim().toLocaleLowerCase('tr-TR'))

const filteredOutcomes = computed(() => {
  const q = normalizedQuery.value
  return allOutcomes.value.filter((item) => {
    if (item.exam_type !== activeExamType.value) return false
    if (activeSubject.value && item.subject_name !== activeSubject.value) return false
    if (!q) return true
    const hay = `${item.code} ${item.subject_name} ${item.unit_name || ''} ${item.title}`.toLocaleLowerCase('tr-TR')
    return hay.includes(q)
  })
})

const groupedBySubject = computed(() => {
  const map = new Map()
  for (const item of filteredOutcomes.value) {
    if (!map.has(item.subject_name)) {
      map.set(item.subject_name, {
        subject_name: item.subject_name,
        units: new Map(),
        count: 0,
      })
    }
    const subGroup = map.get(item.subject_name)
    subGroup.count++
    const unitKey = item.unit_name || 'Genel'
    if (!subGroup.units.has(unitKey)) {
      subGroup.units.set(unitKey, [])
    }
    subGroup.units.get(unitKey).push(item)
  }

  return Array.from(map.values()).map((sub) => ({
    subject_name: sub.subject_name,
    count: sub.count,
    units: Array.from(sub.units.entries()).map(([unit_name, items]) => ({
      unit_name,
      items,
    })),
  }))
})

function selectExamType(code) {
  activeExamType.value = code
  activeSubject.value = ''
}

async function loadCatalog() {
  loading.value = true
  try {
    const res = await managementApi.getOutcomesCatalog()
    allOutcomes.value = res.data || []
    examTypes.value = res.meta?.exam_types || []
    if (examTypes.value.length && !examTypes.value.some((e) => e.code === activeExamType.value)) {
      activeExamType.value = examTypes.value[0].code
    }
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Kazanım kataloğu yüklenemedi.', 'error')
  } finally {
    loading.value = false
  }
}

onMounted(loadCatalog)
</script>

<template>
  <div class="space-y-4">
    <!-- Header -->
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <div class="flex flex-wrap items-center gap-2">
          <h2 class="text-lg font-bold text-slate-900 dark:text-white">Kazanımlar</h2>
          <span
            class="inline-flex items-center gap-1 rounded-[4px] border border-[#0067c0]/25 bg-[#eff6fc] px-2 py-0.5 text-[11px] font-semibold text-[#0067c0] dark:border-[#60cdff]/25 dark:bg-[#0067c0]/15 dark:text-[#60cdff]"
          >
            <Lock class="h-3 w-3" /> Sabit Müfredat Verisi
          </span>
        </div>
        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
          Güncel MEB ve ÖSYM öğretim programlarına göre hazırlanmış LGS, TYT, AYT ve KPSS kazanım kataloğu ({{ totalAllOutcomes }} kazanım).
        </p>
      </div>
    </div>

    <!-- Main Exam Type Heading Cards: LGS / TYT / AYT / KPSS -->
    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
      <button
        v-for="et in examTypes"
        :key="et.code"
        type="button"
        :class="[
          'card group relative flex flex-col items-start gap-1.5 p-4 text-left transition',
          activeExamType === et.code
            ? 'border-[#0067c0] bg-[#eff6fc]/75 ring-1 ring-[#0067c0]/30 dark:border-[#60cdff] dark:bg-[#0067c0]/15 dark:ring-[#60cdff]/30'
            : 'hover:border-slate-300 hover:bg-slate-50/70 dark:hover:border-slate-700 dark:hover:bg-slate-800/40',
        ]"
        @click="selectExamType(et.code)"
      >
        <div class="flex w-full items-center justify-between gap-2">
          <span class="inline-flex items-center gap-1.5 text-base font-bold text-slate-900 dark:text-white">
            <GraduationCap
              :class="[
                'h-4 w-4',
                activeExamType === et.code ? 'text-[#0067c0] dark:text-[#60cdff]' : 'text-slate-400',
              ]"
            />
            {{ et.label }}
          </span>
          <span
            :class="[
              'rounded-[4px] px-2 py-0.5 text-[11px] font-semibold',
              activeExamType === et.code
                ? 'bg-[#0067c0] text-white dark:bg-[#60cdff] dark:text-[#111]'
                : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300',
            ]"
          >
            {{ et.outcome_count }} kazanım
          </span>
        </div>
        <div class="text-xs font-medium text-slate-700 dark:text-slate-200">
          {{ et.full_name }}
        </div>
        <div class="text-[11px] text-slate-500 dark:text-slate-400">
          {{ et.subject_count }} ders başlığı
        </div>
      </button>
    </div>

    <!-- Search & Active Exam Context Bar -->
    <div class="card flex flex-wrap items-center justify-between gap-3 p-3.5">
      <div class="relative min-w-[240px] flex-1">
        <Search class="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-slate-400" />
        <input
          v-model="search"
          type="text"
          :placeholder="`${activeExamType} içinde ders, ünite, kod veya kazanım ara...`"
          class="input-field pl-9 pr-8"
        />
        <button
          v-if="search"
          type="button"
          class="absolute right-2.5 top-2.5 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200"
          title="Aramayı temizle"
          @click="search = ''"
        >
          <X class="h-4 w-4" />
        </button>
      </div>
      <div class="flex items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
        <Layers class="h-3.5 w-3.5 text-[#0067c0] dark:text-[#60cdff]" />
        <span>
          <strong>{{ activeExamType }}</strong>
          <template v-if="activeSubject"> · {{ activeSubject }}</template>
          ({{ filteredOutcomes.length }} kazanım gösteriliyor)
        </span>
      </div>
    </div>

    <!-- Loading state -->
    <div v-if="loading" class="card p-10 text-center text-sm text-slate-400">
      Sabit kazanım kataloğu yükleniyor...
    </div>

    <!-- Two-Column Subject List + Grouped Outcomes List -->
    <div v-else class="grid gap-4 lg:grid-cols-12">
      <!-- Left: Subjects under Active Exam Type -->
      <aside class="lg:col-span-3">
        <div class="card overflow-hidden">
          <div class="border-b border-slate-100 bg-slate-50/80 px-3.5 py-2.5 dark:border-slate-800 dark:bg-slate-900/60">
            <div class="flex items-center gap-1.5 text-xs font-bold text-slate-700 dark:text-slate-200">
              <BookOpen class="h-3.5 w-3.5 text-[#0067c0] dark:text-[#60cdff]" />
              <span>{{ activeExamType }} Dersleri</span>
            </div>
          </div>
          <nav class="divide-y divide-slate-100 dark:divide-slate-800">
            <button
              type="button"
              :class="[
                'flex w-full items-center justify-between gap-2 px-3.5 py-2.5 text-left text-xs font-semibold transition',
                activeSubject === ''
                  ? 'bg-[#eff6fc] text-[#0067c0] dark:bg-[#0067c0]/20 dark:text-[#60cdff]'
                  : 'text-slate-700 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800/50',
              ]"
              @click="activeSubject = ''"
            >
              <span>Tüm {{ activeExamType }} Dersleri</span>
              <span class="rounded bg-black/[0.06] px-1.5 py-0.5 text-[10px] font-bold dark:bg-white/[0.08]">
                {{ activeExamMeta?.outcome_count ?? 0 }}
              </span>
            </button>
            <button
              v-for="sub in subjectsForActiveExam"
              :key="sub.name"
              type="button"
              :class="[
                'flex w-full items-center justify-between gap-2 px-3.5 py-2.5 text-left text-xs font-medium transition',
                activeSubject === sub.name
                  ? 'bg-[#eff6fc] font-semibold text-[#0067c0] dark:bg-[#0067c0]/20 dark:text-[#60cdff]'
                  : 'text-slate-700 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800/50',
              ]"
              @click="activeSubject = sub.name"
            >
              <span class="leading-snug">{{ sub.name }}</span>
              <span class="shrink-0 rounded bg-black/[0.06] px-1.5 py-0.5 text-[10px] font-bold dark:bg-white/[0.08]">
                {{ sub.outcome_count }}
              </span>
            </button>
          </nav>
        </div>
      </aside>

      <!-- Right: Outcomes grouped by Subject -> Unit -->
      <section class="space-y-4 lg:col-span-9">
        <div v-if="groupedBySubject.length === 0" class="card p-10 text-center text-sm text-slate-500">
          Arama kriterine uygun kazanım bulunamadı.
        </div>

        <div
          v-for="subGroup in groupedBySubject"
          :key="subGroup.subject_name"
          class="card overflow-hidden"
        >
          <!-- Subject Header -->
          <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 bg-slate-50/90 px-4 py-3 dark:border-slate-800 dark:bg-slate-900/70">
            <div class="flex items-center gap-2">
              <span class="rounded-[4px] bg-[#0067c0] px-2 py-0.5 text-[10px] font-bold text-white dark:bg-[#60cdff] dark:text-[#111]">
                {{ activeExamType }}
              </span>
              <h3 class="text-sm font-bold text-slate-900 dark:text-white">{{ subGroup.subject_name }}</h3>
            </div>
            <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">
              {{ subGroup.count }} kazanım
            </span>
          </div>

          <!-- Units & Outcomes -->
          <div class="divide-y divide-slate-100 dark:divide-slate-800">
            <div v-for="unit in subGroup.units" :key="unit.unit_name" class="p-4">
              <div class="mb-2.5 flex items-center gap-2">
                <span class="h-1.5 w-1.5 rounded-full bg-[#0067c0] dark:bg-[#60cdff]" />
                <h4 class="text-xs font-bold uppercase tracking-wide text-slate-600 dark:text-slate-300">
                  {{ unit.unit_name }}
                </h4>
              </div>
              <ul class="space-y-2">
                <li
                  v-for="item in unit.items"
                  :key="item.id"
                  class="flex flex-wrap items-start gap-2.5 rounded-[5px] border border-slate-100 bg-white/70 px-3 py-2 text-xs dark:border-slate-800 dark:bg-slate-900/40"
                >
                  <span class="shrink-0 rounded-[4px] bg-[#eff6fc] px-2 py-0.5 font-mono text-[11px] font-bold text-[#0067c0] dark:bg-[#0067c0]/20 dark:text-[#60cdff]">
                    {{ item.code }}
                  </span>
                  <span
                    v-if="Number(item.grade) > 0"
                    class="shrink-0 rounded-[4px] bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300"
                  >
                    {{ item.grade }}. Sınıf
                  </span>
                  <p class="min-w-[200px] flex-1 leading-relaxed text-slate-800 dark:text-slate-200">
                    {{ item.title }}
                  </p>
                </li>
              </ul>
            </div>
          </div>
        </div>
      </section>
    </div>
  </div>
</template>
