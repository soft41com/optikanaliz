<script setup>
import { useRoute } from 'vue-router'
import { Layers } from 'lucide-vue-next'

const route = useRoute()
</script>

<template>
  <div class="card mx-auto max-w-2xl p-8 text-center">
    <div class="mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-950/60 dark:text-brand-400">
      <Layers class="h-6 w-6" />
    </div>
    <span class="inline-block rounded-full bg-brand-100 px-3 py-1 text-xs font-semibold text-brand-700 dark:bg-brand-950 dark:text-brand-300">
      {{ route.meta.phase || 'Planlandı' }}
    </span>
    <h2 class="mt-3 text-xl font-bold text-slate-900 dark:text-white">
      {{ route.meta.title }}
    </h2>
    <p class="mt-2 text-sm text-slate-600 dark:text-slate-400">
      {{ route.meta.description }}
    </p>
  </div>
</template>
