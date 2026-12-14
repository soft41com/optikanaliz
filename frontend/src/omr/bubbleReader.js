import { parseTemplate } from './templateParser'
import { assessImageQuality, buildIntegralImage, gaussianBlur3x3, localMean, toGrayscale } from './quality'
import { applyHomography, computeHomography, detectCornerAnchors, fallbackLinearHomography, rotateGray } from './geometry'

const RING_DIRS = Array.from({ length: 8 }, (_, k) => {
  const angle = (k * Math.PI) / 4
  return [Math.cos(angle), Math.sin(angle)]
})

function sampleGrayClamped(gray, width, height, x, y) {
  const ix = Math.round(x)
  const iy = Math.round(y)
  if (ix < 0 || ix >= width || iy < 0 || iy >= height) return 255
  return gray[iy * width + ix]
}

/**
 * Projects a list of millimeter bubble centers into pixel coordinates along with local pixel radii and half-gaps.
 */
function projectGridPoints(H, mmPoints, mmR, mmGx, mmGy) {
  return mmPoints.map(([mx, my]) => {
    const c = applyHomography(H, mx, my)
    const ex = applyHomography(H, mx + mmR, my)
    const ey = applyHomography(H, mx, my + mmR)
    const gxPt = applyHomography(H, mx + mmGx * 0.5, my)
    const gyPt = applyHomography(H, mx, my + mmGy * 0.5)
    return {
      cx: c.x,
      cy: c.y,
      rx: Math.hypot(ex.x - c.x, ex.y - c.y),
      ry: Math.hypot(ey.x - c.x, ey.y - c.y),
      hGx: gxPt.x - c.x,
      hGy: gyPt.y - c.y,
    }
  })
}

/**
 * Measures ring-vs-gap contrast for a group of projected bubbles at pixel shift (dx, dy).
 * Both empty and filled bubbles have dark circular outlines at radius r surrounded by bright paper gaps,
 * allowing sub-pixel local alignment even on curved/photographed pages.
 */
function scoreBubblePoints(gray, width, height, pts, dx, dy) {
  if (!pts.length) return 0
  let ringSum = 0
  let gapSum = 0
  for (let i = 0; i < pts.length; i++) {
    const p = pts[i]
    const cx = p.cx + dx
    const cy = p.cy + dy
    for (let k = 0; k < 8; k++) {
      ringSum += sampleGrayClamped(gray, width, height, cx + RING_DIRS[k][0] * p.rx, cy + RING_DIRS[k][1] * p.ry)
    }
    gapSum += sampleGrayClamped(gray, width, height, cx + p.hGx, cy)
    gapSum += sampleGrayClamped(gray, width, height, cx - p.hGx, cy)
    gapSum += sampleGrayClamped(gray, width, height, cx, cy + p.hGy)
    gapSum += sampleGrayClamped(gray, width, height, cx, cy - p.hGy)
  }
  return gapSum / (pts.length * 4) - ringSum / (pts.length * 8)
}

/**
 * Estimates local pixels-per-millimeter around a template point.
 */
function estimatePxPerMm(H, mx, my) {
  const c = applyHomography(H, mx, my)
  const dx = applyHomography(H, mx + 10, my)
  const dy = applyHomography(H, mx, my + 10)
  return (Math.hypot(dx.x - c.x, dx.y - c.y) + Math.hypot(dy.x - c.x, dy.y - c.y)) / 20
}

/**
 * Finds the optimal local pixel offset (dx, dy) for a rectangular bubble block.
 * Includes above/below boundary guards so periodic row grids never jump by +/- 1 row.
 */
export function refineBlockOffset(gray, width, height, H, { ox, oy, cols, rows, r, gx, gy, centerDx = 0, centerDy = 0 }) {
  const pxPerMm = Math.max(1.5, estimatePxPerMm(H, ox, oy))
  const maxDx = Math.max(6, Math.min(28, Math.round(3.5 * pxPerMm)))
  const maxDy = Math.max(8, Math.min(36, Math.round(5.0 * pxPerMm)))
  const coarseStep = Math.max(2, Math.round(0.55 * pxPerMm))

  // Sample evenly across the block (cap at ~120 bubbles for speed on 40-row blocks)
  const rowStep = rows > 24 ? 2 : 1
  const mmPts = []
  for (let row = 0; row < rows; row += rowStep) {
    for (let col = 0; col < cols; col++) {
      mmPts.push([ox + col * gx, oy + row * gy])
    }
  }
  // Always include first and last row for strong edge locking
  if (rowStep > 1 && (rows - 1) % rowStep !== 0) {
    for (let col = 0; col < cols; col++) {
      mmPts.push([ox + col * gx, oy + (rows - 1) * gy])
    }
  }
  const pts = projectGridPoints(H, mmPts, r, gx, gy)

  // Ghost boundary rows above row 0 and below last row must NOT look like bubble rows
  const aboveMm = []
  const belowMm = []
  for (let col = 0; col < cols; col++) {
    aboveMm.push([ox + col * gx, oy - gy])
    belowMm.push([ox + col * gx, oy + rows * gy])
  }
  const abovePts = projectGridPoints(H, aboveMm, r, gx, gy)
  const belowPts = projectGridPoints(H, belowMm, r, gx, gy)

  const evalAt = (dx, dy) => {
    const inScore = scoreBubblePoints(gray, width, height, pts, dx, dy)
    const aboveScore = rows > 1 ? Math.max(0, scoreBubblePoints(gray, width, height, abovePts, dx, dy)) : 0
    const belowScore = rows > 1 ? Math.max(0, scoreBubblePoints(gray, width, height, belowPts, dx, dy)) : 0
    const distPen = Math.hypot(dx - centerDx, dy - centerDy) * (0.7 / pxPerMm)
    return inScore - 0.35 * (aboveScore + belowScore) - distPen
  }

  const baseScore = evalAt(centerDx, centerDy)
  let best = { dx: centerDx, dy: centerDy, score: baseScore }

  for (let dy = centerDy - maxDy; dy <= centerDy + maxDy; dy += coarseStep) {
    for (let dx = centerDx - maxDx; dx <= centerDx + maxDx; dx += coarseStep) {
      const s = evalAt(dx, dy)
      if (s > best.score) best = { dx, dy, score: s }
    }
  }

  // Fine 1-pixel refinement around coarse optimum
  const cBest = { ...best }
  const fineRad = coarseStep
  for (let dy = cBest.dy - fineRad; dy <= cBest.dy + fineRad; dy += 1) {
    for (let dx = cBest.dx - fineRad; dx <= cBest.dx + fineRad; dx += 1) {
      const s = evalAt(dx, dy)
      if (s > best.score) best = { dx, dy, score: s }
    }
  }

  // Only adopt shift if it produces a meaningful positive ring contrast
  if (best.score < 8) {
    return { dx: centerDx, dy: centerDy, score: baseScore }
  }
  return best
}

/**
 * Refines top and bottom ends of a tall block strictly within +-0.35 row pitch of the whole-block offset
 * to track gentle paper curvature without risking periodic row jumps.
 */
function refineBlockEndpoints(gray, width, height, H, { ox, oy, cols, rows, r, gx, gy }, wholeShift) {
  if (rows < 8) {
    return { top: wholeShift, bottom: wholeShift }
  }
  const pxPerMm = Math.max(1.5, estimatePxPerMm(H, ox, oy))
  const rowPitchPx = gy * pxPerMm
  const maxLocalY = Math.max(2, Math.min(Math.round(1.6 * pxPerMm), Math.floor(rowPitchPx * 0.35)))
  const maxLocalX = Math.max(2, Math.min(Math.round(1.6 * pxPerMm), Math.floor(gx * pxPerMm * 0.35)))

  const chunk = Math.min(10, Math.floor(rows / 2))
  const topMm = []
  const botMm = []
  for (let i = 0; i < chunk; i++) {
    for (let col = 0; col < cols; col++) {
      topMm.push([ox + col * gx, oy + i * gy])
      botMm.push([ox + col * gx, oy + (rows - chunk + i) * gy])
    }
  }
  const topPts = projectGridPoints(H, topMm, r, gx, gy)
  const botPts = projectGridPoints(H, botMm, r, gx, gy)

  const refineLocal = (pts) => {
    let best = { dx: wholeShift.dx, dy: wholeShift.dy, score: -1e9 }
    for (let dy = wholeShift.dy - maxLocalY; dy <= wholeShift.dy + maxLocalY; dy += 1) {
      for (let dx = wholeShift.dx - maxLocalX; dx <= wholeShift.dx + maxLocalX; dx += 1) {
        const s =
          scoreBubblePoints(gray, width, height, pts, dx, dy) -
          Math.hypot(dx - wholeShift.dx, dy - wholeShift.dy) * (1.0 / pxPerMm)
        if (s > best.score) best = { dx, dy, score: s }
      }
    }
    return best
  }

  return {
    top: refineLocal(topPts),
    bottom: refineLocal(botPts),
  }
}

/**
 * Normalizes a row/column of raw bubble fill ratios against the unmarked bubble baseline
 * so printed gray letters/digits inside empty bubbles do not trigger false detections.
 */
function normalizeAgainstBaseline(rawRatios, baselineIndex, maxBaseline = 0.38) {
  if (!rawRatios.length) return []
  const sorted = [...rawRatios].sort((a, b) => a - b)
  const idx = Math.max(0, Math.min(sorted.length - 1, baselineIndex))
  const baseline = Math.min(maxBaseline, sorted[idx])
  const denom = Math.max(0.25, 1 - baseline)
  return rawRatios.map((v) => Math.max(0, (v - baseline) / denom))
}

/**
 * Measures the dark-pixel fill ratio inside a circular bubble mapped via homography H (+ optional local shift).
 */
export function measureBubbleFill(gray, integral, width, height, H, mmX, mmY, mmR, dx = 0, dy = 0) {
  const center = applyHomography(H, mmX, mmY)
  const edgeX = applyHomography(H, mmX + mmR, mmY)
  const edgeY = applyHomography(H, mmX, mmY + mmR)

  const rx = Math.hypot(edgeX.x - center.x, edgeX.y - center.y)
  const ry = Math.hypot(edgeY.x - center.x, edgeY.y - center.y)
  // Shrink to 0.72 of nominal radius to avoid counting printed outline rings
  const innerRx = Math.max(2, rx * 0.72)
  const innerRy = Math.max(2, ry * 0.72)

  const cx = center.x + dx
  const cy = center.y + dy
  const minX = Math.max(0, Math.floor(cx - innerRx))
  const maxX = Math.min(width - 1, Math.ceil(cx + innerRx))
  const minY = Math.max(0, Math.floor(cy - innerRy))
  const maxY = Math.min(height - 1, Math.ceil(cy + innerRy))

  if (minX >= maxX || minY >= maxY) return 0

  // Local background luminance around bubble (window ~ 3.5x radius)
  const bgWindow = Math.max(10, Math.round(Math.max(rx, ry) * 3.5))
  const bgMean = localMean(integral, width, height, cx, cy, bgWindow)
  // Adaptive dark pixel threshold relative to local paper brightness
  const darkThresh = Math.min(185, Math.max(60, bgMean - 32))

  let dark = 0
  let total = 0
  const invRx2 = 1 / (innerRx * innerRx)
  const invRy2 = 1 / (innerRy * innerRy)

  for (let y = minY; y <= maxY; y++) {
    const dyPx = y - cy
    const dy2 = dyPx * dyPx * invRy2
    const row = y * width
    for (let x = minX; x <= maxX; x++) {
      const dxPx = x - cx
      if (dxPx * dxPx * invRx2 + dy2 <= 1.0) {
        total++
        if (gray[row + x] < darkThresh) {
          dark++
        }
      }
    }
  }

  return total > 0 ? dark / total : 0
}

/**
 * Classifies a row of bubble fill ratios into MARKED, BLANK, MULTI, or UNCERTAIN.
 */
export function classifyOptionRow(ratios, options, thresholds) {
  const { marked: tMarked, blank: tBlank, doubleDiff } = thresholds
  const scored = ratios.map((ratio, i) => ({ option: options[i], ratio })).sort((a, b) => b.ratio - a.ratio)

  const top = scored[0] || { option: null, ratio: 0 }
  const second = scored[1] || { option: null, ratio: 0 }

  if (top.ratio < tBlank) {
    const conf = Math.max(0.5, Math.min(0.99, 1 - top.ratio / Math.max(0.01, tMarked)))
    return { marked: null, state: 'BLANK', confidence: round2(conf), fill: round2(top.ratio) }
  }

  const markedList = scored.filter((s) => s.ratio >= tMarked)
  if (markedList.length >= 2 && top.ratio - second.ratio <= doubleDiff + 0.18) {
    return {
      marked: markedList.map((m) => m.option),
      state: 'MULTI',
      confidence: round2(Math.max(0.35, 0.7 - (top.ratio - second.ratio))),
      fill: round2(top.ratio),
    }
  }

  if (top.ratio >= tMarked) {
    if (second.ratio >= tBlank && top.ratio - second.ratio < doubleDiff) {
      return {
        marked: [top.option, second.option],
        state: 'MULTI',
        confidence: 0.55,
        fill: round2(top.ratio),
      }
    }
    const margin = Math.min(1, (top.ratio - second.ratio) / Math.max(0.15, tMarked))
    const conf = Math.max(0.7, Math.min(0.99, 0.72 + margin * 0.27))
    return {
      marked: top.option,
      state: 'MARKED',
      confidence: round2(conf),
      fill: round2(top.ratio),
    }
  }

  // Between blank and marked threshold -> UNCERTAIN
  return {
    marked: top.option,
    state: 'UNCERTAIN',
    confidence: round2(0.45 + (top.ratio / Math.max(0.01, tMarked)) * 0.25),
    fill: round2(top.ratio),
  }
}

/**
 * Checks whether the left timing-mark column (x = 7.75mm) is darker than the right mirror (x = 202.25mm),
 * allowing reliable detection of upside-down (180°) or sideways (90°/270°) sheets.
 */
function scoreOrientation(gray, width, height, H, pageW, pageH) {
  let leftDark = 0
  let rightDark = 0
  let samples = 0
  for (let ty = 26; ty <= pageH - 22; ty += 1.5) {
    const lp = applyHomography(H, 7.75, ty)
    const rp = applyHomography(H, pageW - 7.75, ty)
    const lx = Math.round(lp.x)
    const ly = Math.round(lp.y)
    const rx = Math.round(rp.x)
    const ry = Math.round(rp.y)
    if (lx >= 0 && lx < width && ly >= 0 && ly < height) {
      leftDark += 255 - gray[ly * width + lx]
    }
    if (rx >= 0 && rx < width && ry >= 0 && ry < height) {
      rightDark += 255 - gray[ry * width + rx]
    }
    samples++
  }
  return samples > 0 ? (leftDark - rightDark) / samples : 0
}

/**
 * Reads the N-column (default 8-digit) student number grid with local sub-pixel alignment.
 * Blank/unmarked columns at the beginning, end, or anywhere in between are ignored
 * so right-aligned (____1250), left-aligned (1250____), or centered (__1250__)
 * codings all resolve cleanly to "1250" without penalizing confidence.
 */
export function readStudentNoField(gray, integral, width, height, H, studentNoField, thresholds, shiftOverride = null) {
  if (!studentNoField) {
    return { value: '', confidence: 0 }
  }

  const digitsCount = Number(studentNoField.digits ?? 8)
  const ox = Number(studentNoField.origin?.x ?? 20)
  const oy = Number(studentNoField.origin?.y ?? 36)
  const gx = Number(studentNoField.bubbleGap?.x ?? 6.2)
  const gy = Number(studentNoField.bubbleGap?.y ?? 5.6)
  const r = Number(studentNoField.bubbleRadius ?? 2.1)
  const digitLabels = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9']
  const studentThresholds = {
    ...thresholds,
    // Guard against minor scan noise in empty columns while keeping real marks sensitive
    blank: Math.max(thresholds.blank, 0.22),
  }

  const blockGeom = {
    ox,
    oy,
    cols: digitsCount,
    rows: 10,
    r,
    gx,
    gy,
  }
  const wholeShift = shiftOverride || refineBlockOffset(gray, width, height, H, blockGeom)
  const { top: topShift, bottom: botShift } = refineBlockEndpoints(gray, width, height, H, blockGeom, wholeShift)

  let value = ''
  let activeConfSum = 0
  let activeCount = 0

  for (let c = 0; c < digitsCount; c++) {
    const cx = ox + c * gx
    const rawRatios = []
    for (let d = 0; d <= 9; d++) {
      const t = d / 9
      const dx = topShift.dx + (botShift.dx - topShift.dx) * t
      const dy = topShift.dy + (botShift.dy - topShift.dy) * t
      rawRatios.push(measureBubbleFill(gray, integral, width, height, H, cx, oy + d * gy, r, dx, dy))
    }

    // Subtract column median baseline so printed gray digits (0..9) inside empty bubbles
    // never trigger false digits on unmarked columns.
    const sorted = [...rawRatios].sort((a, b) => a - b)
    const baseline = Math.min(0.45, (sorted[4] + sorted[5]) / 2)
    const denom = Math.max(0.25, 1 - baseline)
    const normalizedRatios = rawRatios.map((ratio) => Math.max(0, (ratio - baseline) / denom))

    const cls = classifyOptionRow(normalizedRatios, digitLabels, studentThresholds)
    if (cls.state === 'BLANK') {
      // Skip unmarked columns completely (leading, trailing, or middle)
      continue
    }

    if (cls.state === 'MARKED' && typeof cls.marked === 'string') {
      value += cls.marked
      activeConfSum += cls.confidence
      activeCount++
    } else if (cls.state === 'UNCERTAIN' && typeof cls.marked === 'string') {
      value += cls.marked
      activeConfSum += cls.confidence * 0.6
      activeCount++
    } else if (cls.state === 'MULTI') {
      value += '?'
      activeConfSum += 0.2
      activeCount++
    }
  }

  return {
    value,
    confidence: activeCount > 0 ? round2(activeConfSum / activeCount) : 0,
  }
}

/**
 * Core end-to-end OMR reader operating on RGBA ImageData.
 */
export function readOpticalForm(imageData, rawTemplate, options = {}) {
  const tpl = parseTemplate(rawTemplate)
  const pageIndex = options.pageIndex ?? 0
  const maxQuestions = options.questionCount || tpl.questionSpecs.length

  const rawGray = toGrayscale(imageData.data, imageData.width, imageData.height)
  const qualityBase = assessImageQuality(rawGray, imageData.width, imageData.height)
  const blurred = gaussianBlur3x3(rawGray, imageData.width, imageData.height)

  // Try portrait orientations first (0°, 180°), plus 90°/270° if aspect is landscape or anchors miss
  const isLandscape = imageData.width > imageData.height
  const candidateAngles = options.skipAutoRotate
    ? [0]
    : isLandscape
      ? [90, 270, 0, 180]
      : [0, 180, 90, 270]

  let chosen = null

  for (const deg of candidateAngles) {
    const rot = rotateGray(blurred, imageData.width, imageData.height, deg)
    const anchorRes = detectCornerAnchors(rot.gray, rot.width, rot.height)

    let H = null
    let alignment = 'fallback'
    if (anchorRes.allFound) {
      const srcPts = [
        [tpl.anchors.TL.x, tpl.anchors.TL.y],
        [tpl.anchors.TR.x, tpl.anchors.TR.y],
        [tpl.anchors.BL.x, tpl.anchors.BL.y],
        [tpl.anchors.BR.x, tpl.anchors.BR.y],
      ]
      const dstPts = [
        [anchorRes.found.TL.x, anchorRes.found.TL.y],
        [anchorRes.found.TR.x, anchorRes.found.TR.y],
        [anchorRes.found.BL.x, anchorRes.found.BL.y],
        [anchorRes.found.BR.x, anchorRes.found.BR.y],
      ]
      H = computeHomography(srcPts, dstPts)
      if (H) alignment = 'ok'
    }

    if (!H) {
      H = fallbackLinearHomography(tpl.page.width, tpl.page.height, rot.width, rot.height)
    }

    const orientScore = scoreOrientation(rot.gray, rot.width, rot.height, H, tpl.page.width, tpl.page.height)
    const totalScore = (alignment === 'ok' ? 1000 : 0) + orientScore + (rot.height >= rot.width ? 50 : 0)

    if (!chosen || totalScore > chosen.totalScore) {
      chosen = { deg, rot, H, alignment, totalScore }
    }
    // Fast-path exit when 0° has all 4 anchors AND positive timing-mark asymmetry
    if (deg === 0 && alignment === 'ok' && orientScore > 8) {
      break
    }
  }

  const { gray, width, height } = chosen.rot
  const H = chosen.H
  const integral = buildIntegralImage(gray, width, height)

  const quality = {
    ...qualityBase,
    alignment: chosen.alignment,
    rotation: chosen.deg,
  }
  if (chosen.alignment !== 'ok') {
    quality.warnings = [
      ...(quality.warnings || []),
      '4 köşe hizalama işareti tam tespit edilemedi; sonuçları kontrol edin.',
    ]
  }

  // 1. Read Student No with local block alignment (ignores unmarked columns anywhere in the 8-digit grid)
  let studentShift = { dx: 0, dy: 0 }
  if (tpl.studentNoField) {
    const sf = tpl.studentNoField
    studentShift = refineBlockOffset(gray, width, height, H, {
      ox: Number(sf.origin?.x ?? 20),
      oy: Number(sf.origin?.y ?? 36),
      cols: Number(sf.digits ?? 8),
      rows: 10,
      r: Number(sf.bubbleRadius ?? 2.1),
      gx: Number(sf.bubbleGap?.x ?? 6.2),
      gy: Number(sf.bubbleGap?.y ?? 5.6),
    })
  }
  const studentNo = readStudentNoField(gray, integral, width, height, H, tpl.studentNoField, tpl.thresholds, studentShift)

  // 2. Read Booklet with local alignment seeded from top-band studentNo shift
  let booklet = { value: null, confidence: 0 }
  if (tpl.bookletField) {
    const f = tpl.bookletField
    const opts = f.options || ['A', 'B', 'C', 'D']
    const ox = Number(f.origin?.x ?? 84)
    const oy = Number(f.origin?.y ?? 42)
    const gx = Number(f.bubbleGap?.x ?? 7.5)
    const gy = Number(f.bubbleGap?.y ?? 6.0)
    const r = Number(f.bubbleRadius ?? 2.3)

    const bShift = refineBlockOffset(gray, width, height, H, {
      ox,
      oy,
      cols: opts.length,
      rows: 1,
      r,
      gx,
      gy,
      centerDx: studentShift.dx,
      centerDy: studentShift.dy,
    })

    const rawRatios = opts.map((_, idx) =>
      measureBubbleFill(gray, integral, width, height, H, ox + idx * gx, oy, r, bShift.dx, bShift.dy)
    )
    const normRatios = normalizeAgainstBaseline(rawRatios, Math.min(1, opts.length - 1))
    const cls = classifyOptionRow(normRatios, opts, tpl.thresholds)
    booklet = {
      value: typeof cls.marked === 'string' ? cls.marked : null,
      confidence: cls.confidence,
    }
  }

  // 3. Read Answers block-by-block with piecewise top/bottom local alignment + unmarked baseline normalization
  const answers = []
  const af = tpl.answersField
  if (af && Array.isArray(af.blocks) && af.blocks.length > 0) {
    const opts = af.options || ['A', 'B', 'C', 'D', 'E']
    const defaultR = Number(af.bubbleRadius ?? 2.0)
    const defaultGx = Number(af.bubbleGap?.x ?? 5.8)
    const defaultGy = Number(af.bubbleGap?.y ?? 6.8)
    const baselineIdx = opts.length >= 4 ? 1 : 0

    for (const block of af.blocks) {
      const from = Number(block.from ?? 1)
      const to = Number(block.to ?? 25)
      const rows = Math.max(0, to - from + 1)
      if (rows === 0) continue

      const ox = Number(block.origin?.x ?? 22)
      const oy = Number(block.origin?.y ?? 105)
      const r = Number(block.radius ?? defaultR)
      const gx = Number(block.gapX ?? defaultGx)
      const gy = Number(block.gapY ?? defaultGy)

      const blockGeom = { ox, oy, cols: opts.length, rows, r, gx, gy }
      const wholeShift = refineBlockOffset(gray, width, height, H, blockGeom)
      const { top: topShift, bottom: botShift } = refineBlockEndpoints(gray, width, height, H, blockGeom, wholeShift)

      for (let q = from; q <= to; q++) {
        if (q > maxQuestions) continue
        const rowIdx = q - from
        const t = rows > 1 ? rowIdx / (rows - 1) : 0
        const dx = topShift.dx + (botShift.dx - topShift.dx) * t
        const dy = topShift.dy + (botShift.dy - topShift.dy) * t
        const cyMm = oy + rowIdx * gy

        const rawRatios = opts.map((_, oi) =>
          measureBubbleFill(gray, integral, width, height, H, ox + oi * gx, cyMm, r, dx, dy)
        )
        const normRatios = normalizeAgainstBaseline(rawRatios, baselineIdx)
        const cls = classifyOptionRow(normRatios, opts, tpl.thresholds)
        answers.push({
          q,
          marked: cls.marked,
          state: cls.state,
          confidence: cls.confidence,
        })
      }
    }
    answers.sort((a, b) => a.q - b.q)
  } else {
    for (const spec of tpl.questionSpecs) {
      if (spec.q > maxQuestions) continue
      const rawRatios = spec.bubbles.map((b) => measureBubbleFill(gray, integral, width, height, H, b.x, b.y, b.r))
      const optLabels = spec.bubbles.map((b) => b.option)
      const normRatios = normalizeAgainstBaseline(rawRatios, optLabels.length >= 4 ? 1 : 0)
      const cls = classifyOptionRow(normRatios, optLabels, tpl.thresholds)
      answers.push({
        q: spec.q,
        marked: cls.marked,
        state: cls.state,
        confidence: cls.confidence,
      })
    }
  }

  return {
    pageIndex,
    quality,
    studentNo,
    booklet,
    answers,
  }
}

function round2(n) {
  return Math.round(n * 100) / 100
}
