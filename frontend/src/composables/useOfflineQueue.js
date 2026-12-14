import { onBeforeUnmount, onMounted, ref } from 'vue'
import offlineDb from '@/db/offlineDb'
import { omrApi } from '@/api/omr'

/**
 * Composable managing offline-first OMR scan queue persisted in IndexedDB (Dexie.js).
 * Automatically detects network reconnection and syncs queued scans to the PHP API.
 */
export function useOfflineQueue(examId = null) {
  const isOnline = ref(typeof navigator !== 'undefined' ? navigator.onLine : true)
  const pendingCount = ref(0)
  const syncing = ref(false)

  async function refreshCount() {
    try {
      if (examId !== null) {
        pendingCount.value = await offlineDb.omrQueue
          .where({ examId: Number(examId), status: 'pending' })
          .count()
      } else {
        pendingCount.value = await offlineDb.omrQueue.where('status').equals('pending').count()
      }
    } catch {
      pendingCount.value = 0
    }
  }

  async function enqueueScan({ examId: eid, fileName, blob, previewUrl, result }) {
    const plainResult = result ? JSON.parse(JSON.stringify(result)) : null
    const id = await offlineDb.omrQueue.add({
      examId: Number(eid),
      fileName: String(fileName || ''),
      blob,
      previewUrl: String(previewUrl || ''),
      result: plainResult,
      status: 'pending',
      error: null,
      createdAt: Date.now(),
    })
    await refreshCount()
    return id
  }

  async function listQueuedForExam(eid) {
    return offlineDb.omrQueue
      .where('examId')
      .equals(Number(eid))
      .and((item) => item.status !== 'synced')
      .toArray()
  }

  async function removeQueued(id) {
    await offlineDb.omrQueue.delete(id)
    await refreshCount()
  }

  async function syncExam(eid) {
    if (!isOnline.value || syncing.value) {
      return { synced: 0, failed: 0 }
    }
    const items = await listQueuedForExam(eid)
    if (!items.length) return { synced: 0, failed: 0 }

    syncing.value = true
    let synced = 0
    let failed = 0

    try {
      const bulkPayload = []
      const syncedIds = []

      for (const item of items) {
        try {
          await offlineDb.omrQueue.update(item.id, { status: 'syncing' })
          const fileToSend =
            item.blob instanceof File
              ? item.blob
              : new File([item.blob], item.fileName.replace(/[^a-zA-Z0-9._-]/g, '_') + '.jpg', {
                  type: 'image/jpeg',
                })
          const uploaded = await omrApi.uploadFile(eid, fileToSend, 1)
          bulkPayload.push({
            ...item.result,
            upload_id: uploaded.id,
          })
          syncedIds.push(item.id)
        } catch (err) {
          failed++
          await offlineDb.omrQueue.update(item.id, {
            status: 'pending',
            error: err?.message || 'Yükleme hatası',
          })
        }
      }

      if (bulkPayload.length > 0) {
        await omrApi.bulkSaveResults(eid, bulkPayload)
        for (const sid of syncedIds) {
          await offlineDb.omrQueue.delete(sid)
          synced++
        }
      }
    } finally {
      syncing.value = false
      await refreshCount()
    }

    return { synced, failed }
  }

  function handleOnline() {
    isOnline.value = true
    if (examId !== null) {
      syncExam(examId)
    }
  }

  function handleOffline() {
    isOnline.value = false
  }

  onMounted(() => {
    window.addEventListener('online', handleOnline)
    window.addEventListener('offline', handleOffline)
    refreshCount()
  })

  onBeforeUnmount(() => {
    window.removeEventListener('online', handleOnline)
    window.removeEventListener('offline', handleOffline)
  })

  return {
    isOnline,
    pendingCount,
    syncing,
    enqueueScan,
    listQueuedForExam,
    removeQueued,
    syncExam,
    refreshCount,
  }
}
