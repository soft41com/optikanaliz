/**
 * Grayscale conversion and image quality metrics (Laplacian variance blur & lighting check).
 */
export function toGrayscale(rgba, width, height) {
  const gray = new Uint8Array(width * height)
  for (let i = 0, j = 0; i < gray.length; i++, j += 4) {
    // Rec. 601 luminance
    gray[i] = (rgba[j] * 77 + rgba[j + 1] * 150 + rgba[j + 2] * 29) >> 8
  }
  return gray
}

/**
 * Computes Laplacian variance (focus/sharpness) and average brightness.
 */
export function assessImageQuality(gray, width, height) {
  let sumBright = 0
  let sumLap = 0
  let sumLapSq = 0
  let count = 0

  // Sample every 2nd pixel for speed on high-res pages
  const step = width > 1200 ? 2 : 1
  for (let y = 1; y < height - 1; y += step) {
    const row = y * width
    for (let x = 1; x < width - 1; x += step) {
      const idx = row + x
      const c = gray[idx]
      sumBright += c
      const lap = -4 * c + gray[idx - 1] + gray[idx + 1] + gray[idx - width] + gray[idx + width]
      sumLap += lap
      sumLapSq += lap * lap
      count++
    }
  }

  const meanBright = count > 0 ? sumBright / count : 0
  const meanLap = count > 0 ? sumLap / count : 0
  const variance = count > 0 ? sumLapSq / count - meanLap * meanLap : 0

  // Normalize blur score into 0..1 (higher = sharper; >= 0.45 is crisp)
  const blurScore = Math.max(0, Math.min(1, variance / 450))
  const brightness = Math.round((meanBright / 255) * 100) / 100

  const warnings = []
  if (blurScore < 0.25) {
    warnings.push('Görüntü bulanık görünüyor; lütfen yeniden çekin veya tarayın.')
  }
  if (brightness < 0.35) {
    warnings.push('Düşük ışık tespit edildi; daha aydınlık ortamda çekim yapın.')
  } else if (brightness > 0.98) {
    warnings.push('Görüntü aşırı parlak veya boş görünüyor.')
  }

  return {
    blur: Math.round(blurScore * 100) / 100,
    laplacianVariance: Math.round(variance * 10) / 10,
    brightness,
    warnings,
  }
}

/**
 * Lightweight 3x3 Gaussian blur (1-2-1 kernel) to suppress scanner/camera noise.
 */
export function gaussianBlur3x3(gray, width, height) {
  const out = new Uint8Array(gray.length)
  for (let y = 1; y < height - 1; y++) {
    const r0 = (y - 1) * width
    const r1 = y * width
    const r2 = (y + 1) * width
    for (let x = 1; x < width - 1; x++) {
      const sum =
        gray[r0 + x - 1] + 2 * gray[r0 + x] + gray[r0 + x + 1] +
        2 * gray[r1 + x - 1] + 4 * gray[r1 + x] + 2 * gray[r1 + x + 1] +
        gray[r2 + x - 1] + 2 * gray[r2 + x] + gray[r2 + x + 1]
      out[r1 + x] = sum >> 4
    }
  }
  return out
}

/**
 * Computes an integral image for O(1) local mean adaptive thresholding.
 */
export function buildIntegralImage(gray, width, height) {
  const integral = new Uint32Array((width + 1) * (height + 1))
  const stride = width + 1
  for (let y = 1; y <= height; y++) {
    let rowSum = 0
    const gRow = (y - 1) * width
    const iRow = y * stride
    const iPrev = (y - 1) * stride
    for (let x = 1; x <= width; x++) {
      rowSum += gray[gRow + x - 1]
      integral[iRow + x] = integral[iPrev + x] + rowSum
    }
  }
  return integral
}

export function localMean(integral, width, height, cx, cy, halfWin) {
  const x0 = Math.max(0, Math.floor(cx - halfWin))
  const y0 = Math.max(0, Math.floor(cy - halfWin))
  const x1 = Math.min(width - 1, Math.floor(cx + halfWin))
  const y1 = Math.min(height - 1, Math.floor(cy + halfWin))
  const area = (x1 - x0 + 1) * (y1 - y0 + 1)
  if (area <= 0) return 255
  const stride = width + 1
  const sum =
    integral[(y1 + 1) * stride + (x1 + 1)] -
    integral[y0 * stride + (x1 + 1)] -
    integral[(y1 + 1) * stride + x0] +
    integral[y0 * stride + x0]
  return sum / area
}
