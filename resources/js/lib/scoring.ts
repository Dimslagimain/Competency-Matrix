/**
 * ScoringService - TypeScript port of PHP ScoringService
 * Matches PRD §8 rules exactly:
 * - CountCapable: count non-exempt with cur >= 3
 * - RequiredCapable: count non-exempt with tar >= 3
 * - CapabilityGap: max(0, RequiredCapable - CountCapable)
 * - CurrentScore%: sum(cur) / (MAX_LEVEL * count_non_exempt_cur) * 100
 * - TargetScore%: sum(tar) / (MAX_LEVEL * count_non_exempt_tar) * 100
 * MAX_LEVEL = 4
 */

export type Cell = {
  current_level: number | null
  target_level: number | null
  is_exempt: boolean
}

export const MAX_LEVEL = 4
export const CAPABLE_THRESHOLD = 3

export function countCapable(cells: Cell[]): number {
  return cells.filter(
    (c) => !c.is_exempt && c.current_level !== null && c.current_level >= CAPABLE_THRESHOLD
  ).length
}

export function requiredCapable(cells: Cell[]): number {
  return cells.filter(
    (c) => !c.is_exempt && c.target_level !== null && c.target_level >= CAPABLE_THRESHOLD
  ).length
}

export function capabilityGap(cells: Cell[]): number {
  return Math.max(0, requiredCapable(cells) - countCapable(cells))
}

export function currentScorePercent(cells: Cell[]): number {
  let sum = 0
  let count = 0
  for (const c of cells) {
    if (c.is_exempt || c.current_level === null) continue
    sum += c.current_level
    count++
  }
  if (count === 0) return 0
  return (sum / (MAX_LEVEL * count)) * 100
}

export function targetScorePercent(cells: Cell[]): number {
  let sum = 0
  let count = 0
  for (const c of cells) {
    if (c.is_exempt || c.target_level === null) continue
    sum += c.target_level
    count++
  }
  if (count === 0) return 0
  return (sum / (MAX_LEVEL * count)) * 100
}

export function teamScore(allCells: Cell[]): {
  current: number
  target: number
  donut_gap1: number
  donut_gap2: number
} {
  let curSum = 0
  let tarSum = 0
  let curCount = 0
  let tarCount = 0

  for (const c of allCells) {
    if (c.is_exempt) continue
    if (c.current_level !== null) {
      curSum += c.current_level
      curCount++
    }
    if (c.target_level !== null) {
      tarSum += c.target_level
      tarCount++
    }
  }

  const curPct = curCount > 0 ? (curSum / (MAX_LEVEL * curCount)) * 100 : 0
  const tarPct = tarCount > 0 ? (tarSum / (MAX_LEVEL * tarCount)) * 100 : 0

  return {
    current: Math.round(curPct * 100) / 100,
    target: Math.round(tarPct * 100) / 100,
    donut_gap1: Math.round(Math.max(0, tarPct - curPct) * 100) / 100,
    donut_gap2: Math.round(Math.max(0, 100 - tarPct) * 100) / 100,
  }
}

export function formatPercent(value: number): string {
  return (
    new Intl.NumberFormat('id-ID', {
      minimumFractionDigits: 1,
      maximumFractionDigits: 1,
    }).format(value) + '%'
  )
}
