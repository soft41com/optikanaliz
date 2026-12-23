import { readOpticalForm } from '../omr/bubbleReader'

/**
 * Web Worker for non-blocking OMR processing.
 * Lazy-loads OpenCV.js WASM if present at /opencv/opencv.js and executes OMR reading off the main thread.
 */
let cvReady = false
let cvInitAttempted = false

async function tryInitOpenCv() {
  if (cvInitAttempted) return cvReady
  cvInitAttempted = true
  try {
    const cvUrl = `${import.meta.env.BASE_URL}opencv/opencv.js`
    const res = await fetch(cvUrl, { method: 'HEAD' })
    if (res.ok) {
      // Lazy-load OpenCV.js WASM when hosted in public/opencv/
      self.importScripts(cvUrl)
      if (self.cv && self.cv.onRuntimeInitialized !== undefined) {
        await new Promise((resolve) => {
          self.cv.onRuntimeInitialized = () => resolve()
        })
      }
      cvReady = Boolean(self.cv && self.cv.Mat)
    }
  } catch {
    cvReady = false
  }
  return cvReady
}

self.onmessage = async (event) => {
  const { id, type, payload } = event.data || {}

  if (type === 'INIT') {
    const hasOpenCv = await tryInitOpenCv()
    self.postMessage({ id, ok: true, data: { engine: hasOpenCv ? 'opencv-wasm' : 'native-homography-js' } })
    return
  }

  if (type === 'READ') {
    try {
      const { buffer, width, height, template, options } = payload
      const imageData = {
        data: new Uint8ClampedArray(buffer),
        width,
        height,
      }
      const result = readOpticalForm(imageData, template, options)
      self.postMessage({ id, ok: true, data: result })
    } catch (err) {
      self.postMessage({ id, ok: false, error: err?.message || 'OMR okuma hatasi' })
    }
  }
}
