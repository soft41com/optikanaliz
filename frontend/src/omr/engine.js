import { readOpticalForm } from './bubbleReader'

/**
 * Strips Vue reactive Proxies and non-cloneable metadata before crossing Worker / structuredClone boundaries.
 */
function toPlainCloneable(value, fallback = {}) {
  if (value === null || value === undefined) return fallback
  try {
    return JSON.parse(JSON.stringify(value))
  } catch {
    return fallback
  }
}

/**
 * Abstract OmrEngine interface:
 *   OmrEngine.read(image, template, options) -> Promise<OmrResult>
 * Allows swapping browser WebWorker/OpenCV.js with a future server-side Python/OpenCV service transparently.
 */
export class WorkerOmrEngine {
  constructor() {
    this.worker = null
    this.pending = new Map()
    this.nextId = 1
    this.backendMode = 'uninitialized'
  }

  async init() {
    if (this.worker) return this.backendMode
    if (typeof Worker !== 'undefined') {
      this.worker = new Worker(new URL('../workers/omr.worker.js', import.meta.url), { type: 'module' })
      this.worker.onmessage = (e) => {
        const { id, ok, data, error } = e.data || {}
        const req = this.pending.get(id)
        if (!req) return
        this.pending.delete(id)
        if (ok) req.resolve(data)
        else req.reject(new Error(error || 'OMR Worker hatasi'))
      }
      this.worker.onerror = (err) => {
        for (const req of this.pending.values()) {
          req.reject(err)
        }
        this.pending.clear()
      }

      const info = await this._send('INIT', {})
      this.backendMode = info?.engine || 'native-homography-js'
    } else {
      this.backendMode = 'inline-js'
    }
    return this.backendMode
  }

  async read(imageData, template, options = {}) {
    await this.init()
    const plainTemplate = toPlainCloneable(template, {})
    const plainOptions = toPlainCloneable(options, {})

    if (!this.worker) {
      return readOpticalForm(imageData, plainTemplate, plainOptions)
    }

    // Clone buffer for safe transferable postMessage and strip reactive proxies from template/options
    const copy = new Uint8ClampedArray(imageData.data)
    return this._send(
      'READ',
      {
        buffer: copy.buffer,
        width: Number(imageData.width),
        height: Number(imageData.height),
        template: plainTemplate,
        options: plainOptions,
      },
      [copy.buffer]
    )
  }

  dispose() {
    if (this.worker) {
      this.worker.terminate()
      this.worker = null
    }
    this.pending.clear()
  }

  _send(type, payload, transfer = []) {
    return new Promise((resolve, reject) => {
      const id = this.nextId++
      this.pending.set(id, { resolve, reject })
      try {
        this.worker.postMessage({ id, type, payload }, transfer)
      } catch (err) {
        this.pending.delete(id)
        reject(err)
      }
    })
  }
}

export function createOmrEngine() {
  return new WorkerOmrEngine()
}
