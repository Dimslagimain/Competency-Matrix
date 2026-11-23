/**
 * Color utilities for Competency Matrix
 * Competency level colors per GMF corporate standard
 * Includes Level 0 (No Competency per Cabin Production matrix)
 */

export interface LevelColor {
  bg: string
  text: string
  tailwind?: string
}

export const LEVEL_COLORS: Record<number | 'X', LevelColor> = {
  X: { bg: '#9CA3AF', text: '#FFFFFF', tailwind: 'bg-gray-400 text-white' },
  0: { bg: '#64748B', text: '#FFFFFF', tailwind: 'bg-slate-500 text-white' },
  1: { bg: '#C00000', text: '#FFFFFF', tailwind: 'bg-[#C00000] text-white' },
  2: { bg: '#F5A623', text: '#FFFFFF', tailwind: 'bg-[#F5A623] text-white' },
  3: { bg: '#5CB85C', text: '#FFFFFF', tailwind: 'bg-[#5CB85C] text-white' },
  4: { bg: '#7030A0', text: '#FFFFFF', tailwind: 'bg-[#7030A0] text-white' },
}

export const NULL_COLOR: LevelColor = {
  bg: '#FFFFFF',
  text: '#6B7280',
  tailwind: 'bg-white text-gray-500 border border-gray-200',
}

/**
 * Returns the color definition for a given level and exempt status.
 */
export function getLevelColor(
  level: number | null,
  isExempt: boolean
): LevelColor {
  if (isExempt) return LEVEL_COLORS['X']
  if (level === null) return NULL_COLOR
  if (level in LEVEL_COLORS) return LEVEL_COLORS[level as keyof typeof LEVEL_COLORS]
  return NULL_COLOR
}

/**
 * Format cell display text:
 * - "X" for exempt
 * - "current>target" if both present (e.g., "3>4")
 * - "-" if no data
 */
export function formatCell(
  current: number | null,
  target: number | null,
  isExempt: boolean
): string {
  if (isExempt) return 'X'
  if (current !== null && target !== null) return `${current}>${target}`
  if (current !== null) return `${current}`
  if (target !== null) return `?>${target}`
  return '-'
}

/**
 * Returns inline style object for a cell
 */
export function cellStyle(
  level: number | null,
  isExempt: boolean
): { backgroundColor: string; color: string } {
  const color = getLevelColor(level, isExempt)
  return {
    backgroundColor: color.bg,
    color: color.text,
  }
}

/**
 * Level labels (Indonesian & Cabin Production Standard)
 */
export const LEVEL_LABELS: Record<number | 'X', string> = {
  X: 'Exempt (Dikecualikan)',
  0: 'Level 0 – No Competency / Never Performed',
  1: 'Level 1 – Basic (Need Supervision)',
  2: 'Level 2 – Independent (Intermediate)',
  3: 'Level 3 – Advanced (Capable / Can Guide Others)',
  4: 'Level 4 – Expert (Trainer / Troubleshooter)',
}

/**
 * Short level labels
 */
export const LEVEL_SHORT_LABELS: Record<number | 'X', string> = {
  X: 'Exempt',
  0: 'L0',
  1: 'L1',
  2: 'L2',
  3: 'L3',
  4: 'L4',
}
