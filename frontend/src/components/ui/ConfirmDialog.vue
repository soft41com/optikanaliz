<script setup>
import { onMounted, onUnmounted } from 'vue'
import { useUiStore } from '@/stores/ui'
import { Trash2, AlertTriangle, HelpCircle, X } from 'lucide-vue-next'

const ui = useUiStore()

function handleKeydown(e) {
  if (!ui.confirmDialog.open) return
  if (e.key === 'Escape') {
    e.preventDefault()
    ui.resolveConfirm(false)
  }
}

onMounted(() => {
  window.addEventListener('keydown', handleKeydown)
})

onUnmounted(() => {
  window.removeEventListener('keydown', handleKeydown)
})
</script>

<template>
  <Transition name="fade-backdrop">
    <div
      v-if="ui.confirmDialog.open"
      class="fixed inset-0 z-[70] flex items-center justify-center bg-black/45 p-4 backdrop-blur-[2px]"
      role="alertdialog"
      aria-modal="true"
      :aria-labelledby="'win-confirm-title'"
      @click.self="ui.resolveConfirm(false)"
    >
      <div class="win-dialog w-full max-w-md overflow-hidden">
        <!-- Windows Dialog Title Bar -->
        <div class="flex h-10 select-none items-center justify-between border-b border-black/[0.08] bg-[#f3f3f3] pl-4 pr-0 dark:border-white/[0.08] dark:bg-[#202020]">
          <div class="flex items-center gap-2 text-[13px] font-semibold text-[#1a1a1a] dark:text-[#f3f3f3]">
            <Trash2
              v-if="ui.confirmDialog.variant === 'danger'"
              class="h-4 w-4 text-[#c42b1c] dark:text-[#ff99a4]"
            />
            <AlertTriangle
              v-else-if="ui.confirmDialog.variant === 'warning'"
              class="h-4 w-4 text-[#9d5d00] dark:text-[#fce100]"
            />
            <HelpCircle
              v-else
              class="h-4 w-4 text-[#0067c0] dark:text-[#60cdff]"
            />
            <span id="win-confirm-title">{{ ui.confirmDialog.title }}</span>
          </div>
          <button
            type="button"
            class="win-caption-close h-10"
            aria-label="Kapat"
            @click="ui.resolveConfirm(false)"
          >
            <X class="h-4 w-4" />
          </button>
        </div>

        <!-- Dialog Body -->
        <div class="flex items-start gap-3.5 bg-white p-5 dark:bg-[#2b2b2b]">
          <div
            :class="[
              'flex h-10 w-10 shrink-0 items-center justify-center rounded-[6px]',
              ui.confirmDialog.variant === 'danger'
                ? 'bg-[#fde7e9] text-[#c42b1c] dark:bg-[#442726] dark:text-[#ff99a4]'
                : ui.confirmDialog.variant === 'warning'
                  ? 'bg-[#fff4ce] text-[#9d5d00] dark:bg-[#433519] dark:text-[#fce100]'
                  : 'bg-[#eff6fc] text-[#0067c0] dark:bg-[#0067c0]/20 dark:text-[#60cdff]',
            ]"
          >
            <Trash2 v-if="ui.confirmDialog.variant === 'danger'" class="h-5 w-5" />
            <AlertTriangle v-else-if="ui.confirmDialog.variant === 'warning'" class="h-5 w-5" />
            <HelpCircle v-else class="h-5 w-5" />
          </div>
          <div class="min-w-0 flex-1 space-y-1.5">
            <p class="text-[13.5px] font-semibold leading-snug text-[#1a1a1a] dark:text-[#f3f3f3]">
              {{ ui.confirmDialog.message }}
            </p>
            <p v-if="ui.confirmDialog.detail" class="text-[12px] leading-relaxed text-[#5c5c5c] dark:text-[#b0b0b0]">
              {{ ui.confirmDialog.detail }}
            </p>
          </div>
        </div>

        <!-- Windows Dialog Action Footer -->
        <div class="flex items-center justify-end gap-2 border-t border-black/[0.08] bg-[#f3f3f3] px-5 py-3 dark:border-white/[0.08] dark:bg-[#202020]">
          <button
            type="button"
            class="btn-secondary min-w-[88px] py-1.5 text-[12.5px]"
            @click="ui.resolveConfirm(false)"
          >
            {{ ui.confirmDialog.cancelText }}
          </button>
          <button
            type="button"
            :class="[
              'min-w-[96px] py-1.5 text-[12.5px]',
              ui.confirmDialog.variant === 'danger'
                ? 'inline-flex items-center justify-center gap-1.5 rounded-[4px] border border-[#a4262c] border-b-[#75181c] bg-[#c42b1c] px-4 font-semibold text-white shadow-sm transition hover:bg-[#d13425] active:scale-[0.99] focus:outline-none focus:ring-2 focus:ring-[#c42b1c]/40'
                : 'btn-primary',
            ]"
            @click="ui.resolveConfirm(true)"
          >
            {{ ui.confirmDialog.confirmText }}
          </button>
        </div>
      </div>
    </div>
  </Transition>
</template>
