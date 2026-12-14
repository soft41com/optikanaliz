<script setup>
import { useUiStore } from '@/stores/ui'
import { CheckCircle2, AlertTriangle, XCircle, Info, X } from 'lucide-vue-next'

const ui = useUiStore()

const accentBars = {
  success: 'border-l-[#107c10] dark:border-l-[#6ccb5f]',
  warning: 'border-l-[#9d5d00] dark:border-l-[#fce100]',
  error: 'border-l-[#c42b1c] dark:border-l-[#ff99a4]',
  info: 'border-l-[#0067c0] dark:border-l-[#60cdff]',
}

const iconColors = {
  success: 'text-[#107c10] dark:text-[#6ccb5f]',
  warning: 'text-[#9d5d00] dark:text-[#fce100]',
  error: 'text-[#c42b1c] dark:text-[#ff99a4]',
  info: 'text-[#0067c0] dark:text-[#60cdff]',
}

const icons = {
  success: CheckCircle2,
  warning: AlertTriangle,
  error: XCircle,
  info: Info,
}
</script>

<template>
  <!-- Windows 11 Action Center Toast Notifications (Bottom-Right) -->
  <div
    aria-live="polite"
    aria-atomic="true"
    class="pointer-events-none fixed bottom-16 right-4 z-50 flex w-[calc(100%-2rem)] max-w-sm flex-col gap-2 sm:w-full lg:bottom-10"
  >
    <TransitionGroup name="toast-slide">
      <div
        v-for="toast in ui.toasts"
        :key="toast.id"
        :class="[
          'pointer-events-auto flex items-start gap-3 rounded-[6px] border border-black/[0.12] border-l-[4px] bg-white/95 p-3 text-[#1a1a1a] shadow-win-flyout backdrop-blur-xl dark:border-white/[0.12] dark:bg-[#2c2c2c]/95 dark:text-[#f3f3f3]',
          accentBars[toast.type] || accentBars.info,
        ]"
        role="status"
      >
        <component
          :is="icons[toast.type] || icons.info"
          :class="['mt-0.5 h-4 w-4 shrink-0', iconColors[toast.type] || iconColors.info]"
        />
        <div class="min-w-0 flex-1">
          <div class="text-[11px] font-semibold text-[#5c5c5c] dark:text-[#a8a8a8]">OptikAnaliz Bildirimi</div>
          <p class="mt-0.5 text-[12.5px] font-medium leading-snug">{{ toast.message }}</p>
        </div>
        <button
          type="button"
          class="rounded-[4px] p-1 text-[#666] transition hover:bg-black/[0.06] hover:text-[#1a1a1a] dark:text-[#aaa] dark:hover:bg-white/[0.08] dark:hover:text-white"
          aria-label="Kapat"
          @click="ui.dismissToast(toast.id)"
        >
          <X class="h-3.5 w-3.5" />
        </button>
      </div>
    </TransitionGroup>
  </div>
</template>

<style scoped>
.toast-slide-enter-active,
.toast-slide-leave-active {
  transition: all 0.22s cubic-bezier(0.1, 0.9, 0.2, 1);
}
.toast-slide-enter-from {
  opacity: 0;
  transform: translateX(28px);
}
.toast-slide-leave-to {
  opacity: 0;
  transform: translateX(28px);
}
</style>
