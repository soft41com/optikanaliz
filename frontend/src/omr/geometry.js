/**
 * Fiducial corner anchor detection, 3x3 perspective homography solver, and orientation utilities.
 */

/**
 * Rotates a grayscale buffer by 0, 90, 180, or 270 degrees clockwise.
 */
export function rotateGray(gray, width, height, degrees) {
  if (degrees === 0) return { gray, width, height }
  if (degrees === 180) {
    const out = new Uint8Array(gray.length)
    for (let y = 0; y < height; y++) {
      for (let x = 0; x < width; x++) {
        out[(height - 1 - y) * width + (width - 1 - x)] = gray[y * width + x]
      }
    }
    return { gray: out, width, height }
  }
  if (degrees === 90) {
    const newW = height
    const newH = width
    const out = new Uint8Array(gray.length)
    for (let y = 0; y < height; y++) {
      for (let x = 0; x < width; x++) {
        out[x * newW + (newW - 1 - y)] = gray[y * width + x]
      }
    }
    return { gray: out, width: newW, height: newH }
  }
  if (degrees === 270) {
    const newW = height
    const newH = width
    const out = new Uint8Array(gray.length)
    for (let y = 0; y < height; y++) {
      for (let x = 0; x < width; x++) {
        out[(newH - 1 - x) * newW + y] = gray[y * width + x]
      }
    }
    return { gray: out, width: newW, height: newH }
  }
  return { gray, width, height }
}

/**
 * Finds the 4 black corner fiducial squares using connected-component analysis in each corner quadrant.
 */
export function detectCornerAnchors(gray, width, height) {
  const searchW = Math.floor(width * 0.24)
  const searchH = Math.floor(height * 0.18)

  const regions = {
    TL: { x0: 0, y0: 0, x1: searchW, y1: searchH },
    TR: { x0: width - searchW, y0: 0, x1: width, y1: searchH },
    BL: { x0: 0, y0: height - searchH, x1: searchW, y1: height },
    BR: { x0: width - searchW, y0: height - searchH, x1: width, y1: height },
  }

  const minArea = Math.max(25, Math.floor((width * height) * 0.00018))
  const maxArea = Math.floor((width * height) * 0.015)

  const found = {}
  let allFound = true

  for (const [id, reg] of Object.entries(regions)) {
    const candidate = findDarkSquareInRegion(gray, width, reg, minArea, maxArea)
    if (!candidate) {
      allFound = false
    } else {
      found[id] = candidate
    }
  }

  return { found, allFound }
}

function findDarkSquareInRegion(gray, imgW, reg, minArea, maxArea) {
  const rw = reg.x1 - reg.x0
  const rh = reg.y1 - reg.y0
  if (rw <= 4 || rh <= 4) return null

  // Compute adaptive threshold inside quadrant (mean - 40, clamped)
  let sum = 0
  let count = 0
  for (let y = reg.y0; y < reg.y1; y += 2) {
    const row = y * imgW
    for (let x = reg.x0; x < reg.x1; x += 2) {
      sum += gray[row + x]
      count++
    }
  }
  const thresh = Math.max(50, Math.min(165, sum / Math.max(1, count) - 45))

  const visited = new Uint8Array(rw * rh)
  const queue = new Int32Array(rw * rh)
  let best = null

  for (let ly = 0; ly < rh; ly++) {
    for (let lx = 0; lx < rw; lx++) {
      const idx = ly * rw + lx
      if (visited[idx]) continue
      if (gray[(reg.y0 + ly) * imgW + (reg.x0 + lx)] >= thresh) continue

      // BFS flood fill for connected dark blob
      let head = 0
      let tail = 0
      queue[tail++] = idx
      visited[idx] = 1

      let area = 0
      let sumX = 0
      let sumY = 0
      let minX = lx
      let maxX = lx
      let minY = ly
      let maxY = ly

      while (head < tail) {
        const cur = queue[head++]
        const cy = Math.floor(cur / rw)
        const cx = cur - cy * rw
        area++
        sumX += cx
        sumY += cy
        if (cx < minX) minX = cx
        if (cx > maxX) maxX = cx
        if (cy < minY) minY = cy
        if (cy > maxY) maxY = cy

        // 4-neighbors
        if (cx > 0) {
          const n = cur - 1
          if (!visited[n] && gray[(reg.y0 + cy) * imgW + (reg.x0 + cx - 1)] < thresh) {
            visited[n] = 1
            queue[tail++] = n
          }
        }
        if (cx + 1 < rw) {
          const n = cur + 1
          if (!visited[n] && gray[(reg.y0 + cy) * imgW + (reg.x0 + cx + 1)] < thresh) {
            visited[n] = 1
            queue[tail++] = n
          }
        }
        if (cy > 0) {
          const n = cur - rw
          if (!visited[n] && gray[(reg.y0 + cy - 1) * imgW + (reg.x0 + cx)] < thresh) {
            visited[n] = 1
            queue[tail++] = n
          }
        }
        if (cy + 1 < rh) {
          const n = cur + rw
          if (!visited[n] && gray[(reg.y0 + cy + 1) * imgW + (reg.x0 + cx)] < thresh) {
            visited[n] = 1
            queue[tail++] = n
          }
        }
      }

      if (area < minArea || area > maxArea) continue
      const bw = maxX - minX + 1
      const bh = maxY - minY + 1
      const aspect = bw / Math.max(1, bh)
      const fillDensity = area / (bw * bh)

      // Fiducial marker must be roughly square and solid filled
      if (aspect < 0.65 || aspect > 1.55 || fillDensity < 0.6) continue

      const score = fillDensity * Math.min(aspect, 1 / aspect) * area
      if (!best || score > best.score) {
        best = {
          x: reg.x0 + sumX / area,
          y: reg.y0 + sumY / area,
          area,
          bw,
          bh,
          score,
        }
      }
    }
  }

  return best
}

/**
 * Solves exact 3x3 Homography matrix H mapping template mm points (x, y) -> image pixel points (u, v).
 */
export function computeHomography(srcPts, dstPts) {
  // Build 8x9 augmented matrix for DLT (h33 = 1)
  const A = []
  for (let i = 0; i < 4; i++) {
    const [x, y] = srcPts[i]
    const [u, v] = dstPts[i]
    A.push([x, y, 1, 0, 0, 0, -u * x, -u * y, u])
    A.push([0, 0, 0, x, y, 1, -v * x, -v * y, v])
  }

  // Gaussian elimination with partial pivoting
  const n = 8
  for (let col = 0; col < n; col++) {
    let pivotRow = col
    for (let r = col + 1; r < n; r++) {
      if (Math.abs(A[r][col]) > Math.abs(A[pivotRow][col])) pivotRow = r
    }
    if (Math.abs(A[pivotRow][col]) < 1e-10) return null
    ;[A[col], A[pivotRow]] = [A[pivotRow], A[col]]

    const pivot = A[col][col]
    for (let c = col; c <= n; c++) A[col][c] /= pivot

    for (let r = 0; r < n; r++) {
      if (r === col) continue
      const factor = A[r][col]
      for (let c = col; c <= n; c++) {
        A[r][c] -= factor * A[col][c]
      }
    }
  }

  return [
    A[0][n], A[1][n], A[2][n],
    A[3][n], A[4][n], A[5][n],
    A[6][n], A[7][n], 1,
  ]
}

export function applyHomography(H, x, y) {
  const denom = H[6] * x + H[7] * y + H[8]
  return {
    x: (H[0] * x + H[1] * y + H[2]) / denom,
    y: (H[3] * x + H[4] * y + H[5]) / denom,
  }
}

/**
 * Builds fallback affine mapping when anchors are absent (assumes full-page scan).
 */
export function fallbackLinearHomography(pageW, pageH, imgW, imgH) {
  return [
    imgW / pageW, 0, 0,
    0, imgH / pageH, 0,
    0, 0, 1,
  ]
}
