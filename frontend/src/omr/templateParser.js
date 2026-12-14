/**
 * Parses and normalizes JSON optical form template definitions into coordinate specs.
 */
export function parseTemplate(rawTemplate) {
  const def = rawTemplate?.definition || rawTemplate || {}
  const page = {
    width: Number(def.page?.width ?? 210),
    height: Number(def.page?.height ?? 297),
    unit: def.page?.unit || 'mm',
  }

  const anchors = (def.anchors || [
    { id: 'TL', x: 10, y: 10, size: 8 },
    { id: 'TR', x: 200, y: 10, size: 8 },
    { id: 'BL', x: 10, y: 287, size: 8 },
    { id: 'BR', x: 200, y: 287, size: 8 },
  ]).reduce((acc, a) => {
    acc[a.id] = { x: Number(a.x), y: Number(a.y), size: Number(a.size ?? 8) }
    return acc
  }, {})

  const thresholds = {
    marked: Number(def.thresholds?.marked ?? 0.42),
    blank: Number(def.thresholds?.blank ?? 0.18),
    doubleDiff: Number(def.thresholds?.doubleDiff ?? 0.12),
  }

  const fields = def.fields || []
  const studentNoField = fields.find((f) => f.type === 'student_no') || null
  const bookletField = fields.find((f) => f.type === 'booklet') || null
  const answersField = fields.find((f) => f.type === 'answers') || null

  const questionSpecs = []
  if (answersField) {
    const options = answersField.options || ['A', 'B', 'C', 'D', 'E']
    const radius = Number(answersField.bubbleRadius ?? 2.0)
    const gx = Number(answersField.bubbleGap?.x ?? 5.8)
    const gy = Number(answersField.bubbleGap?.y ?? 6.8)

    for (const block of answersField.blocks || []) {
      const from = Number(block.from ?? 1)
      const to = Number(block.to ?? 25)
      const ox = Number(block.origin?.x ?? 22)
      const oy = Number(block.origin?.y ?? 105)
      const bRadius = Number(block.radius ?? radius)
      const bGx = Number(block.gapX ?? gx)
      const bGy = Number(block.gapY ?? gy)
      for (let q = from; q <= to; q++) {
        const row = q - from
        const cy = oy + row * bGy
        questionSpecs.push({
          q,
          bubbles: options.map((opt, oi) => ({
            option: opt,
            x: ox + oi * bGx,
            y: cy,
            r: bRadius,
          })),
        })
      }
    }
  }

  return {
    id: def.id || rawTemplate?.code || 'custom',
    name: def.name || rawTemplate?.name || 'Optik Form',
    page,
    anchors,
    thresholds,
    studentNoField,
    bookletField,
    answersField,
    questionSpecs,
  }
}
