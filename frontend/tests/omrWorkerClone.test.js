import { afterEach, describe, expect, it } from 'vitest'
import { reactive, ref } from 'vue'
import { readOpticalForm } from '@/omr/bubbleReader'
import { WorkerOmrEngine } from '@/omr/engine'

const originalWorker = globalThis.Worker

class StructuredCloneMockWorker {
  constructor() {
    this.onmessage = null
    this.onerror = null
    this.terminated = false
  }

  postMessage(message, transfer = []) {
    // Browser Worker.postMessage applies the Structured Clone Algorithm,
    // which throws DataCloneError on Vue 3 reactive Proxy objects.
    const cloned = structuredClone(message, { transfer })

    queueMicrotask(() => {
      if (this.terminated || typeof this.onmessage !== 'function') return
      const { id, type, payload } = cloned
      if (type === 'INIT') {
        this.onmessage({ data: { id, ok: true, data: { engine: 'native-homography-js' } } })
        return
      }
      if (type === 'READ') {
        try {
          const imageData = {
            data: new Uint8ClampedArray(payload.buffer),
            width: payload.width,
            height: payload.height,
          }
          const result = readOpticalForm(imageData, payload.template, payload.options)
          this.onmessage({ data: { id, ok: true, data: result } })
        } catch (err) {
          this.onmessage({ data: { id, ok: false, error: err?.message || 'Worker error' } })
        }
      }
    })
  }

  terminate() {
    this.terminated = true
  }
}

afterEach(() => {
  if (originalWorker === undefined) {
    delete globalThis.Worker
  } else {
    globalThis.Worker = originalWorker
  }
})

describe('WorkerOmrEngine postMessage Structured Clone safety', () => {
  it('strips Vue 3 reactive Proxy wrappers from template and options before Worker.postMessage', async () => {
    globalThis.Worker = StructuredCloneMockWorker

    // Real Vue 3 reactive Proxy objects (identical to UploadWizardView.vue ref/reactive state)
    const reactiveTemplate = ref({
      id: 1,
      code: 'std-100q-v1',
      name: 'Standart 100 Soru Formu (A4)',
      definition: {
        id: 'std-100q-v1',
        page: { width: 210, height: 297, unit: 'mm' },
        anchors: [
          { id: 'TL', x: 10, y: 10, size: 8 },
          { id: 'TR', x: 200, y: 10, size: 8 },
          { id: 'BL', x: 10, y: 287, size: 8 },
          { id: 'BR', x: 200, y: 287, size: 8 },
        ],
        fields: [
          {
            type: 'answers',
            from: 1,
            to: 5,
            options: ['A', 'B', 'C', 'D', 'E'],
            bubbleRadius: 2.0,
            bubbleGap: { x: 5.8, y: 6.8 },
            blocks: [{ from: 1, to: 5, origin: { x: 22, y: 105 } }],
          },
        ],
        thresholds: { marked: 0.42, blank: 0.18, doubleDiff: 0.12 },
      },
    })
    const reactiveOptions = reactive({ pageIndex: 0, questionCount: 5 })

    // Confirm raw Vue Proxy would indeed fail structuredClone without sanitization
    expect(() => structuredClone(reactiveTemplate.value)).toThrow()

    const width = 210
    const height = 297
    const rgba = new Uint8ClampedArray(width * height * 4).fill(245)
    const imageData = { data: rgba, width, height }

    const engine = new WorkerOmrEngine()
    const result = await engine.read(imageData, reactiveTemplate.value, reactiveOptions)

    expect(engine.backendMode).toBe('native-homography-js')
    expect(result).toBeTruthy()
    expect(Array.isArray(result.answers)).toBe(true)
    expect(result.answers.length).toBe(5)
    expect(engine.pending.size).toBe(0)

    engine.dispose()
  })
})
