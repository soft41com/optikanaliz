<script setup>
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import {
  CheckCircle2,
  KeyRound,
  Upload,
  ClipboardCheck,
  BarChart3,
  Share2,
  ListChecks,
} from 'lucide-vue-next'

const props = defineProps({
  examId: {
    type: [Number, String],
    required: true,
  },
})

const route = useRoute()

const currentStep = computed(() => {
  const name = String(route.name || '')
  if (name === 'exam-info') return 1
  if (name === 'exam-detail') return 2
  if (name === 'exam-upload') return 3
  if (name === 'exam-review') return 4
  if (name === 'exam-analysis-classes' || name === 'exam-analysis-questions' || name === 'exam-analysis-student') {
    return 5
  }
  if (name === 'exam-share') return 6
  return 2
})

const isAnalysisRoute = computed(() => currentStep.value === 5)

const steps = computed(() => [
  {
    num: 1,
    label: '1. Sınav Bilgisi',
    to: `/exams/${props.examId}/info`,
    icon: CheckCircle2,
    completed: currentStep.value > 1,
    active: currentStep.value === 1,
  },
  {
    num: 2,
    label: '2. Cevap Anahtarı',
    to: `/exams/${props.examId}`,
    icon: KeyRound,
    active: currentStep.value === 2,
  },
  {
    num: 3,
    label: '3. Form Yükle',
    to: `/exams/${props.examId}/upload`,
    icon: Upload,
    active: currentStep.value === 3,
  },
  {
    num: 4,
    label: '4. Doğrula',
    to: `/exams/${props.examId}/review`,
    icon: ClipboardCheck,
    active: currentStep.value === 4,
  },
  {
    num: 5,
    label: '5. Analiz',
    to: `/exams/${props.examId}/analysis/classes`,
    icon: BarChart3,
    active: currentStep.value === 5,
  },
  {
    num: 6,
    label: '6. Paylaş',
    to: `/exams/${props.examId}/share`,
    icon: Share2,
    active: currentStep.value === 6,
  },
])
</script>

<template>
  <!-- Windows CommandBar / Ribbon Strip -->
  <nav
    aria-label="Sınav İşlem Adımları"
    class="no-print sticky top-0 z-10 border-b border-black/[0.08] bg-[#f3f3f3]/95 px-3 py-2 backdrop-blur-xl dark:border-white/[0.08] dark:bg-[#232323]/95 lg:px-6"
  >
    <div class="grid grid-cols-3 gap-1 sm:grid-cols-6">
      <RouterLink
        v-for="step in steps"
        :key="step.num"
        :to="step.to"
        :class="[
          'relative flex items-center justify-center gap-1.5 rounded-[4px] border px-2 py-1.5 text-center text-[12px] font-medium transition-colors duration-100',
          step.active
            ? 'border-[#0067c0]/40 bg-white font-semibold text-[#0067c0] shadow-sm dark:border-[#60cdff]/40 dark:bg-[#2f2f2f] dark:text-[#60cdff]'
            : step.completed
              ? 'border-transparent bg-emerald-50/80 text-emerald-800 hover:border-emerald-300/60 hover:bg-emerald-50 dark:bg-emerald-950/40 dark:text-emerald-300 dark:hover:bg-emerald-950/70'
              : 'border-transparent bg-transparent text-[#333] hover:border-black/[0.08] hover:bg-white/80 dark:text-[#d6d6d6] dark:hover:border-white/[0.08] dark:hover:bg-white/[0.05]',
        ]"
      >
        <span
          v-if="step.active"
          class="absolute inset-x-2 bottom-0 h-[2.5px] rounded-t-full bg-[#0067c0] dark:bg-[#60cdff]"
        />
        <component :is="step.icon" class="hidden h-3.5 w-3.5 shrink-0 md:inline-block" />
        <span class="truncate">{{ step.label }}</span>
      </RouterLink>
    </div>

    <!-- Compact Sub-Pivot Bar when inside Step 5 (Analysis) -->
    <div
      v-if="isAnalysisRoute"
      class="mt-1.5 flex flex-wrap items-center justify-center gap-1.5 border-t border-black/[0.06] pt-1.5 dark:border-white/[0.06]"
    >
      <RouterLink
        :to="`/exams/${examId}/analysis/classes`"
        :class="[
          'inline-flex items-center gap-1.5 rounded-[4px] border px-3 py-1 text-[11.5px] font-semibold transition',
          route.name === 'exam-analysis-classes'
            ? 'border-[#0067c0] bg-[#0067c0] text-white dark:border-[#0078d4] dark:bg-[#0078d4]'
            : 'border-black/[0.08] bg-white text-[#333] hover:bg-[#f5f5f5] dark:border-white/[0.08] dark:bg-[#2d2d2d] dark:text-[#e0e0e0]',
        ]"
      >
        <BarChart3 class="h-3.5 w-3.5" /> Sınıf &amp; KR-20 Analizi
      </RouterLink>
      <RouterLink
        :to="`/exams/${examId}/analysis/questions`"
        :class="[
          'inline-flex items-center gap-1.5 rounded-[4px] border px-3 py-1 text-[11.5px] font-semibold transition',
          route.name === 'exam-analysis-questions'
            ? 'border-[#0067c0] bg-[#0067c0] text-white dark:border-[#0078d4] dark:bg-[#0078d4]'
            : 'border-black/[0.08] bg-white text-[#333] hover:bg-[#f5f5f5] dark:border-white/[0.08] dark:bg-[#2d2d2d] dark:text-[#e0e0e0]',
        ]"
      >
        <ListChecks class="h-3.5 w-3.5" /> Soru Bazlı Analiz
      </RouterLink>
    </div>
  </nav>
</template>
