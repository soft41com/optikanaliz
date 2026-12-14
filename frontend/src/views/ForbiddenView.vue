<script setup>
import { useI18n } from 'vue-i18n'
import { ShieldAlert } from 'lucide-vue-next'

const { t } = useI18n()
</script>

<template>
  <div class="flex min-h-screen items-center justify-center p-4">
    <div class="card max-w-md p-8 text-center">
      <div class="mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-full bg-rose-100 text-rose-600 dark:bg-rose-950 dark:text-rose-400">
        <ShieldAlert class="h-6 w-6" />
      </div>
      <h1 class="text-xl font-bold text-slate-900 dark:text-white">{{ t('common.forbiddenTitle') }}</h1>
      <p class="mt-2 text-sm text-slate-600 dark:text-slate-400">{{ t('common.forbiddenMessage') }}</p>
      <RouterLink to="/" class="btn-primary mt-6">
        {{ t('common.backToDashboard') }}
      </RouterLink>
    </div>
  </div>
</template>
