import * as pdfjsLib from 'pdfjs-dist'
import pdfWorkerUrl from 'pdfjs-dist/build/pdf.worker.min.mjs?url'

pdfjsLib.GlobalWorkerOptions.workerSrc = pdfWorkerUrl

/**
 * Loads an image File/Blob into ImageData + preview data URL at controlled max resolution.
 */
async function decodeImageSource(file) {
  if (typeof createImageBitmap === 'function') {
    try {
      const bitmap = await createImageBitmap(file)
      return {
        source: bitmap,
        width: bitmap.width,
        height: bitmap.height,
        cleanup: () => bitmap.close(),
      }
    } catch {
      // Fall back to HTMLImageElement for edge-case JPEGs or browsers where createImageBitmap rejects
    }
  }

  const objectUrl = URL.createObjectURL(file)
  try {
    const img = await new Promise((resolve, reject) => {
      const el = new Image()
      el.onload = () => resolve(el)
      el.onerror = () => reject(new Error('Görsel dosyası çözümlenemedi.'))
      el.src = objectUrl
    })
    return {
      source: img,
      width: img.naturalWidth || img.width,
      height: img.naturalHeight || img.height,
      cleanup: () => URL.revokeObjectURL(objectUrl),
    }
  } catch (err) {
    URL.revokeObjectURL(objectUrl)
    throw err
  }
}

export async function fileToImageData(file, maxWidth = 1400) {
  const decoded = await decodeImageSource(file)
  try {
    const scale = decoded.width > maxWidth ? maxWidth / decoded.width : 1
    const width = Math.max(1, Math.round(decoded.width * scale))
    const height = Math.max(1, Math.round(decoded.height * scale))

    const canvas = document.createElement('canvas')
    canvas.width = width
    canvas.height = height
    const ctx = canvas.getContext('2d', { willReadFrequently: true })
    ctx.fillStyle = '#ffffff'
    ctx.fillRect(0, 0, width, height)
    ctx.drawImage(decoded.source, 0, 0, width, height)

    const imageData = ctx.getImageData(0, 0, width, height)
    const previewUrl = canvas.toDataURL('image/jpeg', 0.78)
    canvas.width = 0
    canvas.height = 0
    return { imageData, previewUrl, width, height }
  } finally {
    decoded.cleanup()
  }
}

/**
 * Streams a multi-page PDF file one page at a time to prevent browser memory spikes on 500-page batches.
 */
export async function* rasterizePdfPages(file, scale = 1.75) {
  const arrayBuffer = await file.arrayBuffer()
  const pdf = await pdfjsLib.getDocument({ data: arrayBuffer }).promise
  const totalPages = pdf.numPages

  for (let pageNum = 1; pageNum <= totalPages; pageNum++) {
    const page = await pdf.getPage(pageNum)
    const viewport = page.getViewport({ scale })

    const canvas = document.createElement('canvas')
    canvas.width = Math.round(viewport.width)
    canvas.height = Math.round(viewport.height)
    const ctx = canvas.getContext('2d', { willReadFrequently: true })
    ctx.fillStyle = '#ffffff'
    ctx.fillRect(0, 0, canvas.width, canvas.height)

    await page.render({ canvasContext: ctx, viewport }).promise
    const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height)
    const previewUrl = canvas.toDataURL('image/jpeg', 0.75)
    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.82))

    // Free memory immediately after extracting page
    page.cleanup()
    canvas.width = 0
    canvas.height = 0

    yield {
      pageIndex: pageNum - 1,
      totalPages,
      imageData,
      previewUrl,
      blob,
    }
  }
}
