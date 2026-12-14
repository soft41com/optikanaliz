<script setup>
import { onMounted } from 'vue'
import { useUiStore } from '@/stores/ui'
import ToastContainer from '@/components/ui/ToastContainer.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'

const ui = useUiStore()

onMounted(() => {
  ui.initTheme()
})
</script>

<template>
  <ToastContainer />
  <ConfirmDialog />
  <RouterView />
</template>
