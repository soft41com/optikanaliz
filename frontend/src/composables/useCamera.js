import { onBeforeUnmount, ref } from 'vue'

/**
 * Live rear-camera capture composable for PWA mobile optical form scanning.
 */
export function useCamera() {
  const active = ref(false)
  const error = ref('')
  const stream = ref(null)

  async function start(videoEl) {
    error.value = ''
    if (!navigator.mediaDevices?.getUserMedia) {
      error.value = 'Bu tarayıcıda kamera erişimi desteklenmiyor veya HTTPS gerekiyor.'
      return false
    }
    try {
      const media = await navigator.mediaDevices.getUserMedia({
        video: {
          facingMode: { ideal: 'environment' },
          width: { ideal: 1920 },
          height: { ideal: 1080 },
        },
        audio: false,
      })
      stream.value = media
      if (videoEl) {
        videoEl.srcObject = media
        await videoEl.play()
      }
      active.value = true
      return true
    } catch (err) {
      error.value = 'Kamera başlatılamadı: ' + (err?.message || 'İzin verilmedi.')
      return false
    }
  }

  function stop() {
    if (stream.value) {
      stream.value.getTracks().forEach((t) => t.stop())
      stream.value = null
    }
    active.value = false
  }

  async function captureFrame(videoEl) {
    if (!videoEl || !videoEl.videoWidth) return null
    const canvas = document.createElement('canvas')
    canvas.width = videoEl.videoWidth
    canvas.height = videoEl.videoHeight
    const ctx = canvas.getContext('2d', { willReadFrequently: true })
    ctx.drawImage(videoEl, 0, 0)
    const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height)
    const previewUrl = canvas.toDataURL('image/jpeg', 0.85)
    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.88))
    canvas.width = 0
    canvas.height = 0
    return { imageData, previewUrl, blob }
  }

  onBeforeUnmount(stop)

  return { active, error, start, stop, captureFrame }
}
