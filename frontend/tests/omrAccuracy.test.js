import { describe, expect, it } from 'vitest'
import { readOpticalForm } from '@/omr/bubbleReader'
import { applyHomography, computeHomography, rotateGray } from '@/omr/geometry'

const STD_TEMPLATE = {
  id: 'std-100q-v1',
  name: 'Standart 100 Soru Formu (A4)',
  page: { width: 210, height: 297, unit: 'mm' },
  anchors: [
    { id: 'TL', x: 10, y: 10, size: 8 },
    { id: 'TR', x: 200, y: 10, size: 8 },
    { id: 'BL', x: 10, y: 287, size: 8 },
    { id: 'BR', x: 200, y: 287, size: 8 },
  ],
  fields: [
    {
      type: 'student_no',
      digits: 8,
      origin: { x: 20, y: 36 },
      bubbleRadius: 2.1,
      bubbleGap: { x: 6.2, y: 5.6 },
    },
    {
      type: 'booklet',
      options: ['A', 'B', 'C', 'D'],
      origin: { x: 84, y: 42 },
      bubbleRadius: 2.3,
      bubbleGap: { x: 7.5, y: 6.0 },
    },
    {
      type: 'answers',
      from: 1,
      to: 100,
      options: ['A', 'B', 'C', 'D', 'E'],
      bubbleRadius: 2.0,
      bubbleGap: { x: 5.8, y: 6.8 },
      blocks: [
        { from: 1, to: 25, origin: { x: 22, y: 105 } },
        { from: 26, to: 50, origin: { x: 68, y: 105 } },
        { from: 51, to: 75, origin: { x: 114, y: 105 } },
        { from: 76, to: 100, origin: { x: 160, y: 105 } },
      ],
    },
  ],
  thresholds: { marked: 0.42, blank: 0.18, doubleDiff: 0.12 },
}

/**
 * Renders a realistic synthetic A4 optical form ImageData (4 px/mm = 840x1188)
 * with fiducial squares, timing marks, printed circle outlines, filled pencil marks, optional noise & perspective shift.
 */
function renderSyntheticSheet({
  studentNo,
  booklet,
  answers,
  noise = 0,
  perspectiveShiftPx = 0,
  paperTone = 248,
  template = STD_TEMPLATE,
  printedGlyphInk = false,
}) {
  const pxPerMm = 4
  const width = 210 * pxPerMm
  const height = 297 * pxPerMm
  const gray = new Uint8Array(width * height)
  gray.fill(paperTone)

  const setPx = (x, y, val) => {
    const ix = Math.round(x)
    const iy = Math.round(y)
    if (ix >= 0 && ix < width && iy >= 0 && iy < height) {
      gray[iy * width + ix] = Math.max(0, Math.min(255, val))
    }
  }

  const fillRectMm = (mx, my, mw, mh, val) => {
    const x0 = Math.floor(mx * pxPerMm)
    const y0 = Math.floor(my * pxPerMm)
    const x1 = Math.ceil((mx + mw) * pxPerMm)
    const y1 = Math.ceil((my + mh) * pxPerMm)
    for (let y = y0; y <= y1; y++) {
      for (let x = x0; x <= x1; x++) setPx(x, y, val)
    }
  }

  const drawBubbleMm = (mx, my, mr, filled, glyphWeight = 0) => {
    const cx = mx * pxPerMm
    const cy = my * pxPerMm
    const r = mr * pxPerMm
    const glyphR = printedGlyphInk ? r * (0.34 + glyphWeight * 0.06) : 0
    for (let y = Math.floor(cy - r - 1); y <= Math.ceil(cy + r + 1); y++) {
      for (let x = Math.floor(cx - r - 1); x <= Math.ceil(cx + r + 1); x++) {
        const d = Math.hypot(x - cx, y - cy)
        if (filled && d <= r * 0.88) {
          setPx(x, y, 38) // pencil dark mark
        } else if (Math.abs(d - r) <= 0.85) {
          setPx(x, y, 80) // printed circle ring
        } else if (glyphR > 0 && d <= glyphR) {
          setPx(x, y, 115) // printed gray digit/letter label inside empty bubble
        }
      }
    }
  }

  // 1. Anchors
  for (const a of template.anchors) {
    fillRectMm(a.x - a.size / 2, a.y - a.size / 2, a.size, a.size, 10)
  }

  // 2. Left timing marks
  for (let ty = 26; ty <= 275; ty += 6.8) {
    fillRectMm(6, ty, 3.5, 1.6, 15)
  }

  // 3. Student No
  const stField = template.fields[0]
  for (let c = 0; c < 8; c++) {
    const digit = studentNo[c]
    for (let d = 0; d <= 9; d++) {
      drawBubbleMm(
        stField.origin.x + c * stField.bubbleGap.x,
        stField.origin.y + d * stField.bubbleGap.y,
        stField.bubbleRadius,
        String(d) === digit,
        d === 8 || d === 0 ? 1 : 0.4
      )
    }
  }

  // 4. Booklet
  const bkField = template.fields[1]
  bkField.options.forEach((opt, idx) => {
    drawBubbleMm(bkField.origin.x + idx * bkField.bubbleGap.x, bkField.origin.y, bkField.bubbleRadius, opt === booklet)
  })

  // 5. Answers
  const ansField = template.fields[2]
  for (const block of ansField.blocks) {
    const gx = block.gapX ?? ansField.bubbleGap.x
    const gy = block.gapY ?? ansField.bubbleGap.y
    const r = block.radius ?? ansField.bubbleRadius
    for (let q = block.from; q <= block.to; q++) {
      const marked = answers[q]
      const row = q - block.from
      ansField.options.forEach((opt, oi) => {
        const isMarked = Array.isArray(marked) ? marked.includes(opt) : marked === opt
        drawBubbleMm(block.origin.x + oi * gx, block.origin.y + row * gy, r, isMarked)
      })
    }
  }

  // Optional true projective camera perspective distortion (inverse homography sampling)
  let finalGray = gray
  if (perspectiveShiftPx !== 0) {
    const warped = new Uint8Array(width * height)
    warped.fill(paperTone)
    const srcCorners = [
      [0, 0],
      [width - 1, 0],
      [0, height - 1],
      [width - 1, height - 1],
    ]
    const dstCorners = [
      [perspectiveShiftPx, perspectiveShiftPx * 0.4],
      [width - 1 - perspectiveShiftPx * 0.8, perspectiveShiftPx * 0.6],
      [perspectiveShiftPx * 0.2, height - 1 - perspectiveShiftPx * 0.3],
      [width - 1 - perspectiveShiftPx * 0.3, height - 1],
    ]
    // Inverse homography: maps destination warped pixel -> source flat sheet pixel
    const Hinv = computeHomography(dstCorners, srcCorners)
    for (let y = 0; y < height; y++) {
      for (let x = 0; x < width; x++) {
        const sp = applyHomography(Hinv, x, y)
        const sx = Math.round(sp.x)
        const sy = Math.round(sp.y)
        if (sx >= 0 && sx < width && sy >= 0 && sy < height) {
          warped[y * width + x] = gray[sy * width + sx]
        }
      }
    }
    finalGray = warped
  }

  // Optional deterministic pseudo-random sensor noise
  if (noise > 0) {
    let seed = 1337
    for (let i = 0; i < finalGray.length; i++) {
      seed = (seed * 1664525 + 1013904223) >>> 0
      const delta = (((seed >>> 16) % 256) / 255 - 0.5) * 2 * noise
      finalGray[i] = Math.max(0, Math.min(255, Math.round(finalGray[i] + delta)))
    }
  }

  return grayToRgbaImageData(finalGray, width, height)
}

function grayToRgbaImageData(gray, width, height) {
  const rgba = new Uint8ClampedArray(width * height * 4)
  for (let i = 0, j = 0; i < gray.length; i++, j += 4) {
    rgba[j] = gray[i]
    rgba[j + 1] = gray[i]
    rgba[j + 2] = gray[i]
    rgba[j + 3] = 255
  }
  return { data: rgba, width, height }
}

function buildGroundTruth() {
  const opts = ['A', 'B', 'C', 'D', 'E']
  const answers = {}
  for (let q = 1; q <= 100; q++) {
    if (q % 15 === 0) answers[q] = null // BLANK
    else if (q === 33 || q === 77) answers[q] = ['A', 'C'] // MULTI
    else answers[q] = opts[(q * 3) % 5] // MARKED
  }
  return { studentNo: '20260001', booklet: 'B', answers }
}

function evaluateResult(res, truth) {
  let correct = 0
  for (const a of res.answers) {
    const expected = truth.answers[a.q]
    if (expected === null && a.state === 'BLANK') correct++
    else if (Array.isArray(expected) && a.state === 'MULTI') correct++
    else if (typeof expected === 'string' && a.state === 'MARKED' && a.marked === expected) correct++
  }
  return correct / res.answers.length
}

describe('OMR Engine Synthetic Accuracy Benchmark (Target >= 99%)', () => {
  const truth = buildGroundTruth()

  it('achieves >= 99% accuracy on clean 100-question A4 scan', () => {
    const img = renderSyntheticSheet(truth)
    const res = readOpticalForm(img, STD_TEMPLATE)
    const acc = evaluateResult(res, truth)

    expect(res.quality.alignment).toBe('ok')
    expect(res.studentNo.value).toBe(truth.studentNo)
    expect(res.booklet.value).toBe(truth.booklet)
    expect(acc).toBeGreaterThanOrEqual(0.99)
  })

  it('auto-rotates and achieves >= 99% accuracy on 180-degree upside-down scan', () => {
    const img = renderSyntheticSheet(truth)
    const g = new Uint8Array(img.width * img.height)
    for (let i = 0; i < g.length; i++) g[i] = img.data[i * 4]
    const rot = rotateGray(g, img.width, img.height, 180)
    const rotatedImg = grayToRgbaImageData(rot.gray, rot.width, rot.height)

    const res = readOpticalForm(rotatedImg, STD_TEMPLATE)
    const acc = evaluateResult(res, truth)

    expect(res.quality.alignment).toBe('ok')
    expect(res.quality.rotation).toBe(180)
    expect(res.studentNo.value).toBe(truth.studentNo)
    expect(res.booklet.value).toBe(truth.booklet)
    expect(acc).toBeGreaterThanOrEqual(0.99)
  })

  it('auto-rotates and achieves >= 99% accuracy on 90-degree sideways scan', () => {
    const img = renderSyntheticSheet(truth)
    const g = new Uint8Array(img.width * img.height)
    for (let i = 0; i < g.length; i++) g[i] = img.data[i * 4]
    const rot = rotateGray(g, img.width, img.height, 90)
    const rotatedImg = grayToRgbaImageData(rot.gray, rot.width, rot.height)

    const res = readOpticalForm(rotatedImg, STD_TEMPLATE)
    const acc = evaluateResult(res, truth)

    expect(res.quality.alignment).toBe('ok')
    expect(res.studentNo.value).toBe(truth.studentNo)
    expect(res.booklet.value).toBe(truth.booklet)
    expect(acc).toBeGreaterThanOrEqual(0.99)
  })

  it('corrects perspective skew via 3x3 homography with >= 99% accuracy', () => {
    const img = renderSyntheticSheet({ ...truth, perspectiveShiftPx: 32 })
    const res = readOpticalForm(img, STD_TEMPLATE)
    const acc = evaluateResult(res, truth)

    expect(res.quality.alignment).toBe('ok')
    expect(res.studentNo.value).toBe(truth.studentNo)
    expect(res.booklet.value).toBe(truth.booklet)
    expect(acc).toBeGreaterThanOrEqual(0.99)
  })

  it('handles sensor noise and lower lighting with >= 99% accuracy', () => {
    const img = renderSyntheticSheet({ ...truth, noise: 22, paperTone: 215 })
    const res = readOpticalForm(img, STD_TEMPLATE)
    const acc = evaluateResult(res, truth)

    expect(res.quality.alignment).toBe('ok')
    expect(res.studentNo.value).toBe(truth.studentNo)
    expect(res.booklet.value).toBe(truth.booklet)
    expect(acc).toBeGreaterThanOrEqual(0.99)
  })

  it('achieves >= 99% accuracy on official LGS (90Q 4-option), TYT (120Q), and AYT (160Q) templates', () => {
    const examTemplates = [
      {
        ...STD_TEMPLATE,
        id: 'lgs-90q-v1',
        fields: [
          { ...STD_TEMPLATE.fields[0], bubbleRadius: 2.0, bubbleGap: { x: 6.2, y: 5.4 } },
          { ...STD_TEMPLATE.fields[1], bubbleRadius: 2.2 },
          {
            type: 'answers',
            from: 1,
            to: 90,
            options: ['A', 'B', 'C', 'D'],
            bubbleRadius: 1.85,
            bubbleGap: { x: 6.2, y: 5.3 },
            blocks: [
              { from: 1, to: 20, origin: { x: 24, y: 106 } },
              { from: 21, to: 30, origin: { x: 24, y: 225 } },
              { from: 31, to: 40, origin: { x: 70, y: 106 } },
              { from: 41, to: 50, origin: { x: 70, y: 176 } },
              { from: 51, to: 70, origin: { x: 116, y: 106 } },
              { from: 71, to: 90, origin: { x: 162, y: 106 } },
            ],
          },
        ],
      },
      {
        ...STD_TEMPLATE,
        id: 'tyt-120q-v1',
        fields: [
          { ...STD_TEMPLATE.fields[0], bubbleRadius: 2.0, bubbleGap: { x: 6.2, y: 5.4 } },
          { ...STD_TEMPLATE.fields[1], bubbleRadius: 2.2 },
          {
            type: 'answers',
            from: 1,
            to: 120,
            options: ['A', 'B', 'C', 'D', 'E'],
            bubbleRadius: 1.65,
            bubbleGap: { x: 5.4, y: 4.35 },
            blocks: [
              { from: 1, to: 40, origin: { x: 23, y: 105 } },
              { from: 41, to: 60, origin: { x: 69, y: 105 } },
              { from: 61, to: 100, origin: { x: 115, y: 105 } },
              { from: 101, to: 120, origin: { x: 161, y: 105 } },
            ],
          },
        ],
      },
      {
        ...STD_TEMPLATE,
        id: 'ayt-160q-v1',
        fields: [
          { ...STD_TEMPLATE.fields[0], bubbleRadius: 2.0, bubbleGap: { x: 6.2, y: 5.4 } },
          { ...STD_TEMPLATE.fields[1], bubbleRadius: 2.2 },
          {
            type: 'answers',
            from: 1,
            to: 160,
            options: ['A', 'B', 'C', 'D', 'E'],
            bubbleRadius: 1.65,
            bubbleGap: { x: 5.4, y: 4.35 },
            blocks: [
              { from: 1, to: 40, origin: { x: 23, y: 105 } },
              { from: 41, to: 80, origin: { x: 69, y: 105 } },
              { from: 81, to: 120, origin: { x: 115, y: 105 } },
              { from: 121, to: 160, origin: { x: 161, y: 105 } },
            ],
          },
        ],
      },
    ]

    for (const tpl of examTemplates) {
      const opts = tpl.fields[2].options
      const totalQ = tpl.fields[2].to
      const answers = {}
      for (let q = 1; q <= totalQ; q++) {
        answers[q] = q % 19 === 0 ? null : opts[q % opts.length]
      }
      const exTruth = { studentNo: '20260004', booklet: 'C', answers }
      const img = renderSyntheticSheet({ ...exTruth, template: tpl })
      const res = readOpticalForm(img, tpl, { questionCount: totalQ })
      const acc = evaluateResult(res, exTruth)

      expect(res.quality.alignment).toBe('ok')
      expect(res.studentNo.value).toBe('20260004')
      expect(res.booklet.value).toBe('C')
      expect(res.answers.length).toBe(totalQ)
      expect(acc).toBeGreaterThanOrEqual(0.99)
    }
  })

  it('ignores blank columns in 8-digit student_no regardless of alignment (right, left, centered, spaced) even with printed digit labels', () => {
    const cases = [
      { label: 'right-aligned', grid: '    1250', expected: '1250' },
      { label: 'left-aligned', grid: '1250    ', expected: '1250' },
      { label: 'centered', grid: '  1250  ', expected: '1250' },
      { label: 'spaced', grid: ' 1 25 0 ', expected: '1250' },
    ]

    for (const c of cases) {
      const img = renderSyntheticSheet({
        ...truth,
        studentNo: c.grid,
        printedGlyphInk: true,
      })
      const res = readOpticalForm(img, STD_TEMPLATE)
      expect(res.quality.alignment).toBe('ok')
      expect(res.studentNo.value, `${c.label} (${c.grid})`).toBe(c.expected)
      expect(res.studentNo.confidence, `${c.label} confidence`).toBeGreaterThanOrEqual(0.85)
    }

    // All 8 columns blank -> empty string, 0 confidence
    const blankImg = renderSyntheticSheet({
      ...truth,
      studentNo: '        ',
      printedGlyphInk: true,
    })
    const blankRes = readOpticalForm(blankImg, STD_TEMPLATE)
    expect(blankRes.studentNo.value).toBe('')
    expect(blankRes.studentNo.confidence).toBe(0)
  })

  it('tracks mid-page paper curvature (2.5mm local bow relative to corner anchors) with >= 99% accuracy', () => {
    const img = renderSyntheticSheet({
      ...truth,
      studentNo: '    1232',
      printedGlyphInk: true,
    })
    // Apply smooth non-linear paper bow in the interior while keeping the 4 corners fixed
    const { width, height, data } = img
    const bowed = new Uint8ClampedArray(data.length)
    bowed.fill(255)
    for (let y = 0; y < height; y++) {
      const ny = y / (height - 1)
      const bowY = Math.sin(Math.PI * ny) * 10 // up to +10px (2.5mm) vertical bow in middle
      for (let x = 0; x < width; x++) {
        const nx = x / (width - 1)
        const bowX = Math.sin(Math.PI * nx) * Math.sin(Math.PI * ny) * 4
        const sx = Math.round(x - bowX)
        const sy = Math.round(y - bowY)
        const dstIdx = (y * width + x) * 4
        if (sx >= 0 && sx < width && sy >= 0 && sy < height) {
          const srcIdx = (sy * width + sx) * 4
          bowed[dstIdx] = data[srcIdx]
          bowed[dstIdx + 1] = data[srcIdx + 1]
          bowed[dstIdx + 2] = data[srcIdx + 2]
          bowed[dstIdx + 3] = 255
        } else {
          bowed[dstIdx] = 248
          bowed[dstIdx + 1] = 248
          bowed[dstIdx + 2] = 248
          bowed[dstIdx + 3] = 255
        }
      }
    }

    const res = readOpticalForm({ data: bowed, width, height }, STD_TEMPLATE)
    const acc = evaluateResult(res, truth)
    expect(res.quality.alignment).toBe('ok')
    expect(res.studentNo.value).toBe('1232')
    expect(res.booklet.value).toBe(truth.booklet)
    expect(acc).toBeGreaterThanOrEqual(0.99)
  })
})
