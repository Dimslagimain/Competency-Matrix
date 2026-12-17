<script setup lang="ts">
import { ref, computed, onMounted, nextTick, watch } from 'vue'
import { usePage } from '@inertiajs/vue3'
import AppLayout from '@/Components/AppLayout.vue'
import { LEVEL_COLORS, cellStyle, formatCell } from '@/lib/colors'
import axios from 'axios'
import * as echarts from 'echarts'

interface Props {
  employee_id: number
  auth_user: any
}

const props = defineProps<Props>()

const pageProps = usePage().props as any
const capableThreshold = computed(() => pageProps.appSettings?.capable_threshold ?? 3)

const initialLoading = ref(true)
const fleetLoading = ref(false)
const employee = ref<any>(null)
const managerName = ref('')
const assessmentDate = ref('')
const summary = ref<any>(null)
const gaps = ref<Array<any>>([])
const history = ref<Array<any>>([])
const competencies = ref<Array<any>>([])
const rawRadarData = ref<Array<any>>([])
const taskDimensions = ref<string[]>([])

// Fleet type filter for viewing assessments per fleet type
const selectedFleetType = ref<string>('')
const availableFleetTypes = ref<string[]>([])

// Manager Verification
const managerSummary = ref<{ strengths: string; development_areas: string; recommended_action: string } | null>(null)
const verifiedAt = ref<string | null>(null)
const verifiedByName = ref<string | null>(null)
const showVerifyForm = ref(false)
const verifyForm = ref({ strengths: '', development_areas: '', recommended_action: '' })
const verifySaving = ref(false)
const verifyError = ref('')

const isManagerOrAdmin = computed(() => {
  const role = props.auth_user?.role
  return role === 'manager' || role === 'admin'
})

const canClearHistory = computed(() => {
  const role = props.auth_user?.role
  return role === 'manager' || role === 'admin' || role === 'hc'
})

const clearingHistory = ref(false)

async function clearEmployeeHistory() {
  if (!confirm('Apakah Anda yakin ingin membersihkan riwayat perubahan kompetensi untuk pegawai ini?')) {
    return
  }
  clearingHistory.value = true
  try {
    await axios.delete('/api/audit-log', {
      params: { employee_id: props.employee_id },
    })
    history.value = []
  } catch (err) {
    console.error('Failed to clear employee history:', err)
    alert('Gagal membersihkan riwayat perubahan.')
  } finally {
    clearingHistory.value = false
  }
}

async function submitVerification() {
  verifyError.value = ''
  if (!verifyForm.value.strengths.trim() || !verifyForm.value.development_areas.trim() || !verifyForm.value.recommended_action.trim()) {
    verifyError.value = 'Semua kolom wajib diisi.'
    return
  }
  verifySaving.value = true
  try {
    const res = await axios.post(`/api/employees/${props.employee_id}/verify`, verifyForm.value)
    managerSummary.value = res.data.manager_summary
    verifiedAt.value = res.data.verified_at
    verifiedByName.value = res.data.verified_by_name
    showVerifyForm.value = false
  } catch (err: any) {
    verifyError.value = err?.response?.data?.message || 'Gagal menyimpan verifikasi.'
  } finally {
    verifySaving.value = false
  }
}

function formatWhatsAppUrl(raw: string): string {
  const digits = String(raw || '').replace(/[^0-9]/g, '')
  if (!digits) return '#'
  if (digits.startsWith('62')) return `https://wa.me/${digits}`
  if (digits.startsWith('0')) return `https://wa.me/62${digits.slice(1)}`
  return `https://wa.me/62${digits}`
}

function openVerifyForm() {
  verifyForm.value = {
    strengths: managerSummary.value?.strengths ?? '',
    development_areas: managerSummary.value?.development_areas ?? '',
    recommended_action: managerSummary.value?.recommended_action ?? '',
  }
  showVerifyForm.value = true
}

// Chart mode di kartu tengah-kiri: 'radar' atau 'bar'
const chartMode = ref<'radar' | 'bar'>('radar')
const radarChartRef = ref<HTMLDivElement | null>(null)
const barChartRef = ref<HTMLDivElement | null>(null)
let radarChart: echarts.ECharts | null = null
let barChart: echarts.ECharts | null = null

// Matriks Kompetensi yang Dinilai (Bagian Bawah-Kiri)
const selectedMatrixSection = ref('')
const matrixSearch = ref('')

async function fetchEmployee(isInitial = false) {
  if (isInitial) {
    initialLoading.value = true
  } else {
    fleetLoading.value = true
  }
  try {
    const res = await axios.get(`/api/employees/${props.employee_id}`, {
      params: {
        fleet_type: selectedFleetType.value || undefined,
      },
    })
    employee.value = res.data.employee
    managerName.value = res.data.manager_name || ''
    assessmentDate.value = res.data.assessment_date || ''
    summary.value = res.data.summary
    gaps.value = res.data.gaps
    history.value = res.data.history
    competencies.value = res.data.competencies || []
    rawRadarData.value = res.data.radar_data || []
    taskDimensions.value = res.data.task_dimensions || []
    availableFleetTypes.value = res.data.available_fleet_types || []
    if (!selectedFleetType.value && availableFleetTypes.value.length > 0) {
      selectedFleetType.value = availableFleetTypes.value[0]
    }
    // Manager verification state from API
    const emp = res.data.employee
    managerSummary.value = emp.manager_summary ?? null
    verifiedAt.value = emp.verified_at ?? null
    verifiedByName.value = emp.verified_by?.name ?? null
  } catch (err) {
    console.error('Failed to load employee:', err)
  } finally {
    if (isInitial) initialLoading.value = false
    fleetLoading.value = false
    await nextTick()
    setTimeout(() => {
      renderCurrentChart()
    }, 50)
  }
}

// Level distribution counts for this employee
const levelCounts = computed(() => {
  const counts = { 0: 0, 1: 0, 2: 0, 3: 0, 4: 0, X: 0 }
  competencies.value.forEach((c) => {
    if (c.is_exempt) {
      counts.X++
    } else if (c.current_level !== null && c.current_level !== undefined && c.current_level in counts) {
      counts[c.current_level as 0 | 1 | 2 | 3 | 4]++
    }
  })
  return counts
})

// Check if this employee belongs to Cabin unit (has task dimensions)
const isCabinUnit = computed(() => {
  return competencies.value.some((c) => Boolean(c.task_dimension))
})

// Distinct sections (excluding Knowledge for technical matrix)
const matrixSections = computed(() => {
  const set = new Set<string>()
  competencies.value.forEach((c) => {
    const sec = c.section || c.category || ''
    if (sec && sec !== 'Knowledge') {
      set.add(sec)
    }
  })
  return Array.from(set)
})

// Section breakdown list for distribution view & chart
const sectionSummaryList = computed(() => {
  const map = new Map<string, { name: string; total: number; capable: number; gap: number }>()
  competencies.value.forEach((c) => {
    const sec = c.section || c.category || 'General'
    if (!map.has(sec)) {
      map.set(sec, { name: sec, total: 0, capable: 0, gap: 0 })
    }
    const entry = map.get(sec)!
    if (!c.is_exempt) {
      // If a specific fleet is selected, only count assessed skills towards total
      if (selectedFleetType.value) {
        if (c.current_level !== null && c.current_level !== undefined) {
          entry.total++
          if (c.current_level >= capableThreshold.value) entry.capable++
          if (c.target_level !== null && c.current_level < c.target_level) entry.gap++
        }
      } else {
        entry.total++
        if (c.current_level !== null && c.current_level >= capableThreshold.value) entry.capable++
        if (c.target_level !== null && (c.current_level === null || c.current_level < c.target_level)) entry.gap++
      }
    }
  })
  return Array.from(map.values())
})

// Grouped rows for Cabin unit (Kompetensi yang dinilai)
const cabinMatrixRows = computed(() => {
  const map = new Map<string, { section: string; component: string; tasks: Record<string, any> }>()
  competencies.value.forEach((c) => {
    if (c.section === 'Knowledge' || c.category === 'Knowledge') return

    const compName = c.skill_name.replace(/\s*\([^)]*\)\s*$/i, '').trim()
    const sec = c.section || c.category || 'General'

    if (selectedMatrixSection.value && sec !== selectedMatrixSection.value) return
    if (matrixSearch.value) {
      const q = matrixSearch.value.toLowerCase()
      if (!compName.toLowerCase().includes(q) && !sec.toLowerCase().includes(q)) return
    }

    const key = `${sec}::${compName}`
    if (!map.has(key)) {
      map.set(key, {
        section: sec,
        component: compName,
        tasks: {},
      })
    }

    const dim = c.task_dimension || 'General'
    map.get(key)!.tasks[dim] = c
  })
  return Array.from(map.values())
})

const dimensionLabels: Record<string, string> = {
  Inspection: 'INSP',
  'Functional Test': 'FUNC',
  Adjustment: 'ADJ',
  Repair: 'REPR',
  'Removal & Installation': 'R&I',
  Replacement: 'REPL',
  Servicing: 'SERV',
  Troubleshooting: 'TRBL',
  'Inventory / Record Check': 'INV',
  'Software Reload': 'SW',
  'Quality / Operational Check': 'QUAL',
  Perform: 'PERF',
}

const activeTableDimensions = computed(() => {
  const fallbackOrder = [
    'Inspection',
    'Functional Test',
    'Adjustment',
    'Repair',
    'Removal & Installation',
    'Replacement',
    'Servicing',
    'Troubleshooting',
    'Inventory / Record Check',
    'Software Reload',
    'Quality / Operational Check',
    'Perform',
  ]
  const preferredOrder = taskDimensions.value.length > 0 ? taskDimensions.value : fallbackOrder
  const presentDims = new Set<string>()

  cabinMatrixRows.value.forEach((row) => {
    Object.keys(row.tasks).forEach((dim) => presentDims.add(dim))
  })

  if (presentDims.size === 0) {
    return preferredOrder
  }

  const ordered = preferredOrder.filter((d) => presentDims.has(d))
  presentDims.forEach((d) => {
    if (!ordered.includes(d)) {
      ordered.push(d)
    }
  })

  return ordered
})

// General rows for non-cabin unit
const generalMatrixRows = computed(() => {
  return competencies.value.filter((c) => {
    if (selectedMatrixSection.value && (c.section || c.category) !== selectedMatrixSection.value) return false
    if (matrixSearch.value) {
      const q = matrixSearch.value.toLowerCase()
      if (!c.skill_name?.toLowerCase().includes(q) && !c.skill_code?.toLowerCase().includes(q)) return false
    }
    return true
  })
})

// Knowledge competencies (AMM, CMM, IPC, etc.)
const knowledgeCompetencies = computed(() => {
  return competencies.value.filter((c) => c.section === 'Knowledge' || c.category === 'Knowledge')
})

// Radar chart indicators & data
const radarIndicators = computed(() => {
  if (isCabinUnit.value && sectionSummaryList.value.length > 0) {
    return sectionSummaryList.value.map((s) => ({
      name: s.name,
      max: 4,
    }))
  }
  return rawRadarData.value.slice(0, 15).map((d) => ({
    name: d.skill_name.length > 18 ? d.skill_name.substring(0, 16) + '..' : d.skill_name,
    max: 4,
  }))
})

const radarCurrents = computed(() => {
  if (isCabinUnit.value && sectionSummaryList.value.length > 0) {
    return sectionSummaryList.value.map((s) => {
      const skills = competencies.value.filter(
        (c) => (c.section || c.category || 'General') === s.name && !c.is_exempt
      )
      const assessed = skills.filter((c) => c.current_level !== null && c.current_level !== undefined)
      if (assessed.length === 0) return 0
      const sum = assessed.reduce((acc, c) => acc + (c.current_level ?? 0), 0)
      return Number((sum / assessed.length).toFixed(1))
    })
  }
  return rawRadarData.value.slice(0, 15).map((d) => d.current_level ?? 0)
})

const radarTargets = computed(() => {
  if (isCabinUnit.value && sectionSummaryList.value.length > 0) {
    return sectionSummaryList.value.map((s) => {
      const skills = competencies.value.filter(
        (c) => (c.section || c.category || 'General') === s.name && !c.is_exempt
      )
      if (skills.length === 0) return 3
      const sum = skills.reduce((acc, c) => acc + (c.target_level ?? 3), 0)
      return Number((sum / skills.length).toFixed(1))
    })
  }
  return rawRadarData.value.slice(0, 15).map((d) => d.target_level ?? 3)
})

function renderCurrentChart() {
  if (chartMode.value === 'radar') {
    renderRadar()
  } else {
    renderBar()
  }
}

function switchChartMode(mode: 'radar' | 'bar') {
  chartMode.value = mode
  nextTick(() => {
    setTimeout(() => {
      renderCurrentChart()
    }, 50)
  })
}

function renderRadar() {
  if (!radarChartRef.value) return

  if (radarChart) {
    radarChart.dispose()
    radarChart = null
  }

  radarChart = echarts.init(radarChartRef.value)

  radarChart.setOption({
    title: {
      text: selectedFleetType.value
        ? `Radar Kompetensi (${selectedFleetType.value}) - Current vs Target`
        : 'Radar Kompetensi Pegawai (Current vs Target Level)',
      left: 'center',
      textStyle: { fontSize: 12, color: '#1E3A5F', fontWeight: 'bold' },
    },
    tooltip: { trigger: 'item' },
    legend: { bottom: 0, data: ['Tingkat Capaian Saat Ini', 'Target Minimum'] },
    radar: {
      indicator: radarIndicators.value,
      radius: '62%',
      splitNumber: 4,
      axisName: { color: '#4B5563', fontSize: 10, fontWeight: 'bold' },
    },
    series: [
      {
        name: 'Analisis Kompetensi Pegawai',
        type: 'radar',
        data: [
          {
            value: radarCurrents.value,
            name: 'Tingkat Capaian Saat Ini',
            itemStyle: { color: '#5CB85C' },
            areaStyle: { color: '#5CB85C', opacity: 0.25 },
          },
          {
            value: radarTargets.value,
            name: 'Target Minimum',
            itemStyle: { color: '#1E3A5F' },
            lineStyle: { type: 'dashed', width: 2 },
          },
        ],
      },
    ],
  }, true)

  radarChart.resize()
}

function renderBar() {
  if (!barChartRef.value) return

  if (barChart) {
    barChart.dispose()
    barChart = null
  }

  barChart = echarts.init(barChartRef.value)

  const names = sectionSummaryList.value.map((s) => s.name)
  const capablePcts = sectionSummaryList.value.map((s) =>
    s.total > 0 ? Math.round((s.capable / s.total) * 100) : 0
  )
  const targetPcts = sectionSummaryList.value.map(() => 75)

  barChart.setOption({
    title: {
      text: selectedFleetType.value
        ? `Capaian Kompeten per Bidang (${selectedFleetType.value}) - Target 75%`
        : 'Persentase Capaian Kompeten per Bidang / Seksi (Target 75%)',
      left: 'center',
      textStyle: { fontSize: 12, color: '#1E3A5F', fontWeight: 'bold' },
    },
    tooltip: {
      trigger: 'axis',
      axisPointer: { type: 'shadow' },
      formatter: '{b}<br/>Capaian Mampu: <b>{c}%</b>',
    },
    legend: { bottom: 0, data: ['Capaian Saat Ini (%)', 'Target Standar (75%)'] },
    grid: { top: 35, right: 15, bottom: 40, left: 45 },
    xAxis: {
      type: 'category',
      data: names,
      axisLabel: { interval: 0, rotate: names.length > 6 ? 25 : 0, fontSize: 10 },
    },
    yAxis: {
      type: 'value',
      max: 100,
      axisLabel: { formatter: '{value}%', fontSize: 10 },
    },
    series: [
      {
        name: 'Capaian Saat Ini (%)',
        type: 'bar',
        data: capablePcts,
        itemStyle: {
          color: new echarts.graphic.LinearGradient(0, 0, 0, 1, [
            { offset: 0, color: '#5CB85C' },
            { offset: 1, color: '#3d8b3d' },
          ]),
          borderRadius: [4, 4, 0, 0],
        },
      },
      {
        name: 'Target Standar (75%)',
        type: 'line',
        data: targetPcts,
        itemStyle: { color: '#C00000' },
        lineStyle: { type: 'dashed', width: 2 },
      },
    ],
  }, true)

  barChart.resize()
}

onMounted(() => {
  fetchEmployee(true)
  window.addEventListener('resize', () => {
    radarChart?.resize()
    barChart?.resize()
  })
})

watch(selectedFleetType, () => {
  fetchEmployee(false)
})
</script>

<template>
  <AppLayout>
    <template #header>
      <div class="flex items-center gap-3">
        <a href="/matrix" class="p-1 rounded-lg hover:bg-gray-200 text-gray-500 transition">
          <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
          </svg>
        </a>
        <h1 class="text-xl font-bold text-[#1E3A5F]">Detail Profil Pegawai & Matriks Kompetensi</h1>
      </div>
    </template>

    <div v-if="initialLoading" class="p-12 text-center text-gray-400">
      Memuat profil pegawai & matriks kompetensi...
    </div>

    <div v-else-if="employee" class="space-y-6" :class="{ 'opacity-60 transition-opacity': fleetLoading }">
      <!-- ============================================================== -->
      <!-- 1. EMPLOYEE PROFILE HEADER (Persis Format Excel Gambar 1)       -->
      <!-- ============================================================== -->
      <div class="bg-white rounded-xl border border-gray-300 shadow-sm overflow-hidden flex flex-col md:flex-row items-stretch">
        <!-- Tabel Profil Kiri (Excel Standard) -->
        <div class="flex-1 border-r border-gray-200">
          <div class="bg-[#DCE6F1] px-5 py-2.5 text-sm font-bold text-gray-900 border-b border-gray-300 flex items-center justify-between">
            <span>Employee Profile:</span>
            <span class="text-xs font-semibold text-gray-600 bg-white/60 px-2 py-0.5 rounded border border-gray-300">
              GMF AeroAsia Competency Record
            </span>
          </div>
          <table class="w-full text-xs border-collapse">
            <tbody>
              <tr class="border-b border-gray-200">
                <td class="w-36 sm:w-44 py-2 px-4 font-semibold text-gray-700 bg-gray-50/70 border-r border-gray-200">
                  NOPEG
                </td>
                <td class="py-2 px-4 font-mono font-bold text-gray-900">
                  {{ employee.nik }}
                </td>
              </tr>
              <tr class="border-b border-gray-200">
                <td class="w-36 sm:w-44 py-2 px-4 font-semibold text-gray-700 bg-gray-50/70 border-r border-gray-200">
                  Employee Name
                </td>
                <td class="py-2 px-4 font-bold text-[#1E3A5F] text-sm">
                  {{ employee.name }}
                </td>
              </tr>
              <tr class="border-b border-gray-200">
                <td class="w-36 sm:w-44 py-2 px-4 font-semibold text-gray-700 bg-gray-50/70 border-r border-gray-200">
                  Position
                </td>
                <td class="py-2 px-4 font-medium text-gray-800">
                  {{ employee.job_role }}
                </td>
              </tr>
              <tr class="border-b border-gray-200">
                <td class="w-36 sm:w-44 py-2 px-4 font-semibold text-gray-700 bg-gray-50/70 border-r border-gray-200">
                  Unit
                </td>
                <td class="py-2 px-4 font-medium text-gray-800">
                  {{ employee.unit?.name }}
                </td>
              </tr>
              <tr class="border-b border-gray-200">
                <td class="w-36 sm:w-44 py-2 px-4 font-semibold text-gray-700 bg-gray-50/70 border-r border-gray-200">
                  Manager
                </td>
                <td class="py-2 px-4 font-medium text-gray-800 flex items-center justify-between">
                  <span>{{ managerName || 'Manager ' + (employee.unit?.name ?? 'Unit') }}</span>
                  <span class="inline-flex items-center gap-1 text-[10px] bg-emerald-50 text-emerald-700 font-bold px-2 py-0.5 rounded-full border border-emerald-200">
                    <span>✓ Verified by Manager</span>
                  </span>
                </td>
              </tr>
              <tr class="border-b border-gray-200">
                <td class="w-36 sm:w-44 py-2 px-4 font-semibold text-gray-700 bg-gray-50/70 border-r border-gray-200">
                  Fleet Type
                </td>
                <td class="py-2 px-4 font-medium text-gray-800">
                  <template v-if="employee.fleet_type">
                    <div class="flex flex-wrap gap-1.5">
                      <span
                        v-for="ft in String(employee.fleet_type).split(',').map((s: string) => s.trim()).filter(Boolean)"
                        :key="ft"
                        class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-semibold bg-blue-50 text-[#1E3A5F] border border-blue-200"
                      >
                        {{ ft }}
                      </span>
                    </div>
                  </template>
                  <span v-else class="text-gray-400 italic">Belum diatur</span>
                </td>
              </tr>
              <tr class="border-b border-gray-200">
                <td class="w-36 sm:w-44 py-2 px-4 font-semibold text-gray-700 bg-gray-50/70 border-r border-gray-200">
                  No. WhatsApp
                </td>
                <td class="py-2 px-4 font-medium text-gray-800">
                  <a
                    v-if="employee.whatsapp && employee.whatsapp !== '-'"
                    :href="formatWhatsAppUrl(employee.whatsapp)"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-1.5 text-emerald-700 hover:text-emerald-800 font-semibold hover:underline"
                  >
                    <span>{{ employee.whatsapp }}</span>
                  </a>
                  <span v-else class="text-gray-400 italic">Belum diisi</span>
                </td>
              </tr>
              <tr class="border-b border-gray-200">
                <td class="w-36 sm:w-44 py-2 px-4 font-semibold text-gray-700 bg-gray-50/70 border-r border-gray-200">
                  Current License
                </td>
                <td class="py-2 px-4 font-medium text-gray-800">
                  <span v-if="employee.current_license && employee.current_license !== '-'" class="inline-flex items-center px-2 py-0.5 rounded bg-indigo-50 text-indigo-800 border border-indigo-200 text-xs font-semibold whitespace-pre-line break-words">
                    {{ employee.current_license }}
                  </span>
                  <span v-else class="text-gray-500">{{ employee.current_license || '-' }}</span>
                </td>
              </tr>
              <tr>
                <td class="w-36 sm:w-44 py-2 px-4 font-semibold text-gray-700 bg-gray-50/70 border-r border-gray-200">
                  Target License
                </td>
                <td class="py-2 px-4 font-medium text-gray-800">
                  <span v-if="employee.target_license && employee.target_license !== '-'" class="inline-flex items-center px-2 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200 text-xs font-semibold whitespace-pre-line break-words">
                    {{ employee.target_license }}
                  </span>
                  <span v-else class="text-gray-500">{{ employee.target_license || '-' }}</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- KPI Score Summary Kanan -->
        <div class="w-full md:w-80 bg-gray-50/60 p-5 flex flex-col justify-center border-t md:border-t-0 border-gray-200 gap-3">
          <div class="grid grid-cols-2 gap-3 text-center">
            <div class="bg-white p-3 rounded-xl border border-gray-200 shadow-xs">
              <span class="block text-[10px] uppercase font-bold text-gray-500">Current Score</span>
              <span class="text-2xl font-black text-green-600">{{ summary?.current_pct }}%</span>
            </div>
            <div class="bg-white p-3 rounded-xl border border-gray-200 shadow-xs">
              <span class="block text-[10px] uppercase font-bold text-gray-500">Target Score</span>
              <span class="text-2xl font-black text-[#1E3A5F]">{{ summary?.target_pct }}%</span>
            </div>
          </div>
          <div class="bg-white p-3 rounded-xl border border-gray-200 shadow-xs text-center">
            <span class="block text-[10px] uppercase font-bold text-gray-500">Capability Gap</span>
            <span :class="['text-2xl font-black', (summary?.gap ?? 0) > 0 ? 'text-red-600' : 'text-gray-400']">
              {{ summary?.gap }}
            </span>
            <span class="block text-[10px] text-gray-400 mt-0.5">Kompetensi yang butuh peningkatan</span>
          </div>
          <div class="flex items-center justify-between text-xs text-gray-600 px-1 font-semibold">
            <span>Kompeten (L≥{{ capableThreshold }}):</span>
            <span class="font-bold text-[#1E3A5F]">{{ summary?.count_capable }} / {{ summary?.required_capable }}</span>
          </div>
        </div>
      </div>

      <!-- Catatan / Bukti, License & Remarks Card -->
      <div
        v-if="(employee.section_notes && Object.keys(employee.section_notes).length > 0) || employee.career_interest || employee.remarks"
        class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden"
      >
        <div class="bg-[#DCE6F1]/70 px-5 py-2.5 border-b border-gray-200 flex items-center justify-between">
          <div class="flex items-center gap-2">
            <h3 class="text-sm font-bold text-[#1E3A5F]">REMARKS &amp; Informasi Tambahan Crew</h3>
            <span v-if="selectedFleetType" class="text-[11px] font-bold text-[#0284C7] bg-white px-2 py-0.5 rounded border border-sky-200">
              {{ selectedFleetType }}
            </span>
          </div>
          <span v-if="employee.assessment_date" class="text-[11px] font-medium text-gray-600">
            Assessment Date: {{ employee.assessment_date }}
          </span>
        </div>
        <div class="p-4 space-y-3 text-xs">
          <div v-if="employee.career_interest || employee.remarks" class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div v-if="employee.career_interest" class="bg-blue-50/60 border border-blue-100 rounded-lg p-3">
              <div class="font-bold text-[#1E3A5F] uppercase text-[10px] mb-1">Employee Career Interest / Desired Category</div>
              <div class="text-gray-800 whitespace-pre-line">{{ employee.career_interest }}</div>
            </div>
            <div v-if="employee.remarks" class="bg-amber-50/60 border border-amber-200 rounded-lg p-3">
              <div class="font-bold text-[#1E3A5F] uppercase text-[10px] mb-1">Remarks Umum</div>
              <div class="text-gray-800 whitespace-pre-line">{{ employee.remarks }}</div>
            </div>
          </div>

          <div v-if="employee.section_notes && Object.keys(employee.section_notes).length > 0">
            <div class="font-bold text-gray-600 uppercase text-[10px] mb-2">Remarks / Catatan per Seksi</div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
              <div
                v-for="(noteVal, secKey) in employee.section_notes"
                :key="secKey"
                class="bg-gray-50/80 border border-gray-200 rounded-lg px-3 py-2"
              >
                <span class="block text-[10px] font-bold text-[#1E3A5F] uppercase mb-1">{{ secKey }}</span>
                <span class="text-gray-800 font-medium break-words whitespace-pre-line">{{ noteVal }}</span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Fleet Type Filter Bar -->
      <div v-if="availableFleetTypes.length > 0" class="bg-white px-5 py-3 rounded-xl border border-gray-200 shadow-sm flex items-center gap-3 flex-wrap">
        <span class="text-xs font-bold text-gray-600 uppercase">Lihat Kompetensi per Fleet Type:</span>
        <button
          v-for="ft in availableFleetTypes"
          :key="ft"
          @click="selectedFleetType = ft"
          :class="[
            'px-3 py-1 rounded-md text-xs font-semibold transition',
            selectedFleetType === ft ? 'bg-[#0284C7] text-white shadow-sm' : 'bg-gray-100 text-gray-700 hover:bg-gray-200'
          ]"
        >
          {{ ft }}
        </button>
      </div>

      <!-- ============================================================== -->
      <!-- 2. BARIS TENGAH: GRAFIK KOMPETENSI CREW (KIRI) & GAP LIST (KANAN) -->
      <!-- ============================================================== -->
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-stretch">
        <!-- KIRI: GRAFIK DARI KOMPETENSI CREW (Pengganti Gambar 2 menjadi Grafik) -->
        <div class="bg-white p-5 rounded-xl border border-gray-200 shadow-sm flex flex-col h-[440px]">
          <!-- Card Header & Switcher Mode Grafik -->
          <div class="flex items-center justify-between pb-3 border-b border-gray-200 gap-2">
            <div>
              <div class="flex items-center gap-2">
                <h3 class="text-sm font-bold text-[#1E3A5F]">Grafik Analisis Kompetensi Crew</h3>
                <span v-if="selectedFleetType" class="text-xs font-bold text-[#0284C7] bg-sky-50 px-2 py-0.5 rounded border border-sky-200">
                  {{ selectedFleetType }}
                </span>
              </div>
              <p class="text-[11px] text-gray-500 mt-0.5">
                {{ selectedFleetType ? `Visualisasi capaian kompetensi armada ${selectedFleetType} vs target standar` : 'Visualisasi capaian kompetensi pegawai vs target standar' }}
              </p>
            </div>

            <!-- Switcher: Radar vs Bar Chart -->
            <div class="flex items-center bg-gray-100 p-0.5 rounded-lg border border-gray-200 text-xs">
              <button
                @click="switchChartMode('radar')"
                :class="[
                  'px-2.5 py-1 rounded-md text-[11px] font-semibold transition',
                  chartMode === 'radar' ? 'bg-[#1E3A5F] text-white shadow-xs' : 'text-gray-600 hover:text-gray-900'
                ]"
              >
                Radar Kompetensi
              </button>
              <button
                @click="switchChartMode('bar')"
                :class="[
                  'px-2.5 py-1 rounded-md text-[11px] font-semibold transition',
                  chartMode === 'bar' ? 'bg-[#1E3A5F] text-white shadow-xs' : 'text-gray-600 hover:text-gray-900'
                ]"
              >
                Capaian per Seksi
              </button>
            </div>
          </div>

          <!-- CAPAIAN LEVEL pills -->
          <div class="py-2.5 flex items-center justify-between gap-1 flex-wrap border-b border-gray-100 text-[11px]">
            <span class="inline-flex items-center gap-1 font-semibold text-gray-600 text-[10px] uppercase">
              CAPAIAN LEVEL:
            </span>
            <div class="flex items-center gap-1.5 flex-wrap">
              <span class="px-2 py-0.5 rounded text-[11px] font-bold text-white shadow-xs" :style="{ backgroundColor: LEVEL_COLORS[0].bg }" title="Level 0: No Competency">
                L0: {{ levelCounts[0] }}
              </span>
              <span class="px-2 py-0.5 rounded text-[11px] font-bold text-white shadow-xs" :style="{ backgroundColor: LEVEL_COLORS[1].bg }" title="Level 1: Basic">
                L1: {{ levelCounts[1] }}
              </span>
              <span class="px-2 py-0.5 rounded text-[11px] font-bold text-white shadow-xs" :style="{ backgroundColor: LEVEL_COLORS[2].bg }" title="Level 2: Intermediate">
                L2: {{ levelCounts[2] }}
              </span>
              <span class="px-2 py-0.5 rounded text-[11px] font-bold text-white shadow-xs" :style="{ backgroundColor: LEVEL_COLORS[3].bg }" title="Level 3: Capable">
                L3: {{ levelCounts[3] }}
              </span>
              <span class="px-2 py-0.5 rounded text-[11px] font-bold text-white shadow-xs" :style="{ backgroundColor: LEVEL_COLORS[4].bg }" title="Level 4: Expert / Trainer">
                L4: {{ levelCounts[4] }}
              </span>
              <span class="px-2 py-0.5 rounded text-[11px] font-bold text-white shadow-xs" :style="{ backgroundColor: LEVEL_COLORS['X'].bg }" title="Exempt / Dikecualikan">
                X: {{ levelCounts.X }}
              </span>
            </div>
          </div>

          <!-- Chart Area -->
          <div class="flex-1 w-full p-2 flex items-center justify-center">
            <div v-show="chartMode === 'radar'" ref="radarChartRef" class="w-full h-72"></div>
            <div v-show="chartMode === 'bar'" ref="barChartRef" class="w-full h-72"></div>
          </div>
        </div>

        <!-- KANAN: DAFTAR GAP & KEBUTUHAN TRAINING -->
        <div class="bg-white p-5 rounded-xl border border-gray-200 shadow-sm flex flex-col h-[440px]">
          <div class="flex items-center justify-between pb-3 border-b border-gray-200">
            <div>
              <h3 class="text-sm font-bold text-[#1E3A5F]">Daftar Gap & Kebutuhan Training</h3>
              <p class="text-[11px] text-gray-500 mt-0.5">Kompetensi yang belum memenuhi target minimum</p>
            </div>
            <span class="text-xs font-bold text-red-600 bg-red-50 border border-red-200 px-2.5 py-1 rounded-full">
              {{ gaps.length }} Gap Ditemukan
            </span>
          </div>

          <div class="flex-1 overflow-y-auto space-y-2 pt-3">
            <div
              v-for="gap in gaps"
              :key="gap.skill_id"
              class="p-3 bg-red-50/60 border border-red-200 rounded-lg flex items-center justify-between text-xs hover:bg-red-50 transition"
            >
              <div>
                <div class="font-bold text-red-900">{{ gap.skill_name }}</div>
                <div class="text-gray-500 text-[11px] mt-0.5">
                  Current: <span class="font-bold text-gray-700">L{{ gap.current_level ?? 0 }}</span> → Target: <span class="font-bold text-[#1E3A5F]">L{{ gap.target_level }}</span>
                </div>
              </div>
              <span class="px-2.5 py-1 bg-red-600 text-white rounded-lg font-bold text-xs shadow-xs">
                Gap: {{ gap.gap }} level
              </span>
            </div>
            <div v-if="gaps.length === 0" class="p-8 text-center text-gray-400 text-xs">
              Pegawai telah mencapai seluruh target kompetensi.
            </div>
          </div>
        </div>
      </div>

      <!-- ============================================================== -->
      <!-- 3. BARIS BAWAH: KOMPETENSI YANG DINILAI (KIRI) & REGULASI (KANAN) -->
      <!-- ============================================================== -->
      <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-stretch">
        <!-- KIRI (2 Kolom): KOMPETENSI YANG DINILAI DARI CREW -->
        <div class="bg-white p-5 rounded-xl border border-gray-200 shadow-sm lg:col-span-2 flex flex-col h-[440px]">
          <!-- Card Header & Filter -->
          <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between pb-3 border-b border-gray-200 gap-2">
            <div>
              <div class="flex items-center gap-2">
                <h3 class="text-sm font-bold text-[#1E3A5F]">Kompetensi yang Dinilai (Matriks Teknis Crew)</h3>
              </div>
              <p class="text-[11px] text-gray-500 mt-0.5">
                {{ selectedFleetType ? `Menampilkan penilaian mandiri teknis crew untuk armada ${selectedFleetType}` : 'Seluruh kompetensi kerja teknis per seksi kabin dan sub-task' }}
              </p>
            </div>
            <!-- Toolbar Filter -->
            <div class="flex items-center gap-2 flex-wrap">
              <!-- Fleet Filter in Card 3 -->
              <select
                v-if="availableFleetTypes.length > 0"
                v-model="selectedFleetType"
                class="text-xs border border-gray-300 rounded-lg px-2.5 py-1 focus:ring-1 focus:ring-[#1E3A5F] outline-none font-semibold text-[#1E3A5F] bg-blue-50/60"
                title="Saring matriks teknis berdasarkan Fleet Type"
              >
                <option v-for="ft in availableFleetTypes" :key="ft" :value="ft">
                  Fleet: {{ ft }}
                </option>
              </select>

              <select
                v-if="matrixSections.length > 1"
                v-model="selectedMatrixSection"
                class="text-xs border border-gray-300 rounded-lg px-2 py-1 focus:ring-1 focus:ring-[#1E3A5F] outline-none max-w-[140px]"
              >
                <option value="">Semua Seksi</option>
                <option v-for="sec in matrixSections" :key="sec" :value="sec">{{ sec }}</option>
              </select>
              <input
                v-model="matrixSearch"
                placeholder="Cari komponen / tugas..."
                class="text-xs border border-gray-300 rounded-lg px-2.5 py-1 focus:ring-1 focus:ring-[#1E3A5F] outline-none w-44"
              />
            </div>
          </div>

          <!-- Matriks Grid Table -->
          <div class="flex-1 overflow-y-auto rounded-lg border border-gray-200 mt-3">
            <!-- Mode Cabin Production: Seksi x Sub-task (INSP, PERF, REPL, REPR, TRBL) -->
            <table v-if="isCabinUnit" class="w-full text-left text-xs border-collapse">
              <thead class="bg-gray-100 text-gray-700 font-bold uppercase text-[10px] tracking-wider sticky top-0 z-10 border-b border-gray-200 shadow-xs">
                <tr>
                  <th class="px-3 py-2 bg-gray-100 sticky left-0 z-20">KOMPONEN</th>
                  <th
                    v-for="dim in activeTableDimensions"
                    :key="dim"
                    class="px-2 py-2 text-center min-w-[50px]"
                    :title="dim"
                  >
                    {{ dimensionLabels[dim] || dim }}
                  </th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100 font-sans">
                <tr v-for="row in cabinMatrixRows" :key="row.section + '::' + row.component" class="hover:bg-blue-50/30 transition">
                  <td class="px-3 py-2 font-medium text-gray-900 bg-white sticky left-0 z-10 text-[11px] truncate max-w-[200px]" :title="`${row.section} - ${row.component}`">
                    <span class="text-[9px] block text-gray-400 uppercase font-semibold leading-none">{{ row.section }}</span>
                    <span>{{ row.component }}</span>
                  </td>
                  <!-- Sub-task Dimensions with colored cell badge -->
                  <td
                    v-for="dim in activeTableDimensions"
                    :key="dim"
                    class="p-1.5 text-center"
                  >
                    <span
                      v-if="row.tasks[dim] && (row.tasks[dim].current_level !== null || row.tasks[dim].is_exempt)"
                      class="inline-block w-9 py-0.5 rounded text-[11px] font-bold text-center select-none shadow-xs"
                      :style="cellStyle(row.tasks[dim].current_level, row.tasks[dim].is_exempt)"
                      :title="`${dim}: Level ${row.tasks[dim].is_exempt ? 'X' : (row.tasks[dim].current_level ?? '-')} (Target: ${row.tasks[dim].target_level ?? '-'})`"
                    >
                      {{ formatCell(row.tasks[dim].current_level, null, row.tasks[dim].is_exempt) }}
                    </span>
                    <span v-else class="text-gray-300 font-mono text-[10px]">—</span>
                  </td>
                </tr>
                <tr v-if="cabinMatrixRows.length === 0">
                  <td :colspan="1 + activeTableDimensions.length" class="p-8 text-center text-gray-400 text-xs">
                    Tidak ada komponen yang cocok dengan pencarian.
                  </td>
                </tr>
              </tbody>
            </table>

            <!-- Mode General Unit: Skill Code, Name, Cur, Tar, Gap, Status -->
            <table v-else class="w-full text-left text-xs border-collapse">
              <thead class="bg-gray-100 text-gray-700 font-bold uppercase text-[10px] tracking-wider sticky top-0 z-10 border-b border-gray-200 shadow-xs">
                <tr>
                  <th class="px-3 py-2 bg-gray-100 sticky left-0 z-20">Kompetensi</th>
                  <th class="px-2 py-2 text-center">Cur</th>
                  <th class="px-2 py-2 text-center">Tar</th>
                  <th class="px-2 py-2 text-center">Gap</th>
                  <th class="px-2 py-2 text-center">Status</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100">
                <tr v-for="c in generalMatrixRows" :key="c.skill_id" class="hover:bg-blue-50/30 transition">
                  <td class="px-3 py-1.5 text-gray-900 font-medium max-w-[200px] truncate" :title="c.skill_name">
                    <span class="text-[9px] block text-gray-400 font-mono">{{ c.skill_code }}</span>
                    <span>{{ c.skill_name }}</span>
                  </td>
                  <td class="px-2 py-1 text-center whitespace-nowrap">
                    <span
                      v-if="c.is_exempt || c.current_level !== null"
                      class="inline-block px-2 py-0.5 rounded text-[11px] font-bold text-center shadow-xs"
                      :style="cellStyle(c.current_level, c.is_exempt)"
                    >
                      {{ c.is_exempt ? 'X' : c.current_level }}
                    </span>
                    <span v-else class="text-gray-300 font-mono text-[10px]">—</span>
                  </td>
                  <td class="px-2 py-1 text-center font-bold text-gray-700 text-[11px]">
                    {{ c.target_level ?? '-' }}
                  </td>
                  <td class="px-2 py-1 text-center font-bold text-[11px]">
                    <span v-if="!c.is_exempt && c.target_level !== null && (c.current_level === null || c.current_level < c.target_level)" class="text-red-600">
                      -{{ Math.max(0, c.target_level - (c.current_level ?? 0)) }}
                    </span>
                    <span v-else class="text-gray-300">—</span>
                  </td>
                  <td class="px-2 py-1 text-center whitespace-nowrap">
                    <span v-if="c.is_exempt" class="text-[10px] text-gray-500 font-semibold bg-gray-100 px-1.5 py-0.5 rounded">Exempt</span>
                    <span v-else-if="c.current_level >= 3" class="text-[10px] text-emerald-700 font-bold bg-emerald-50 px-1.5 py-0.5 rounded">✓ Capable</span>
                    <span v-else class="text-[10px] text-red-600 font-semibold bg-red-50 px-1.5 py-0.5 rounded">Need Training</span>
                  </td>
                </tr>
                <tr v-if="generalMatrixRows.length === 0">
                  <td colspan="5" class="p-8 text-center text-gray-400 text-xs">
                    Tidak ada kompetensi yang cocok dengan pencarian.
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- KANAN (1 Kolom): AREA PENGETAHUAN MANUAL & REGULASI -->
        <div class="bg-white p-5 rounded-xl border border-gray-200 shadow-sm flex flex-col h-[440px]">
          <div class="pb-3 border-b border-gray-200">
            <h3 class="text-sm font-bold text-[#1E3A5F]">Area Pengetahuan Manual & Regulasi</h3>
            <p class="text-[11px] text-gray-500 mt-0.5">Dokumentasi teknis pesawat udara (Aircraft Manuals)</p>
          </div>
          <div class="flex-1 overflow-y-auto space-y-2 pt-3">
            <div
              v-for="k in knowledgeCompetencies"
              :key="k.skill_id"
              class="p-3 bg-gray-50 rounded-lg border border-gray-200 flex items-center justify-between text-xs hover:bg-gray-100/60 transition"
            >
              <div>
                <span class="font-bold text-gray-800 block text-[11px]">{{ k.skill_name }}</span>
                <span class="text-[10px] text-gray-500 font-mono">{{ k.skill_code }}</span>
              </div>
              <div class="flex items-center gap-1.5">
                <span
                  class="px-2.5 py-0.5 rounded text-[11px] font-bold text-white shadow-xs"
                  :style="{ backgroundColor: LEVEL_COLORS[k.current_level ?? 0]?.bg }"
                >
                  L{{ k.current_level ?? 0 }}
                </span>
                <span class="text-[11px] font-bold text-gray-400">/ L{{ k.target_level }}</span>
              </div>
            </div>
            <div v-if="knowledgeCompetencies.length === 0" class="p-8 text-center text-gray-400 text-xs">
              Tidak ada modul pengetahuan umum khusus untuk unit ini.
            </div>
          </div>
        </div>
      </div>

      <!-- ============================================================== -->
      <!-- 4. MANAGER VERIFICATION & SUMMARY                              -->
      <!-- ============================================================== -->
      <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
        <!-- Header -->
        <div class="flex items-center justify-between mb-4">
          <div>
            <h3 class="text-sm font-bold text-[#1E3A5F]">Manager Summary</h3>
            <p class="text-[11px] text-gray-500 mt-0.5">Penilaian dan rekomendasi dari Manager atas kompetensi crew</p>
          </div>
          <div class="flex items-center gap-2">
            <!-- Verified badge -->
            <span
              v-if="verifiedAt"
              class="inline-flex items-center gap-1.5 text-[11px] bg-emerald-50 text-emerald-700 font-bold px-3 py-1 rounded-full border border-emerald-200"
            >
              <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
              Verified
            </span>
            <!-- Verify / Edit button — manager or admin only -->
            <button
              v-if="isManagerOrAdmin"
              @click="openVerifyForm"
              class="inline-flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-lg border transition"
              :class="managerSummary
                ? 'bg-white border-[#1E3A5F] text-[#1E3A5F] hover:bg-[#1E3A5F] hover:text-white'
                : 'bg-[#1E3A5F] border-[#1E3A5F] text-white hover:bg-[#16304f]'"
            >
              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
              {{ managerSummary ? 'Edit Summary' : 'Buat Summary' }}
            </button>
          </div>
        </div>

        <!-- Form verifikasi (hanya muncul saat mode edit) -->
        <div v-if="showVerifyForm" class="mb-5 p-4 bg-blue-50 border border-blue-200 rounded-xl space-y-3">
          <p class="text-xs font-bold text-[#1E3A5F] uppercase tracking-wide">Form Verifikasi Manager</p>
          <p v-if="verifyError" class="text-xs text-red-600 font-semibold bg-red-50 border border-red-200 rounded-lg p-2">{{ verifyError }}</p>
          <div>
            <label class="block text-[11px] font-bold text-green-700 mb-1">Strengths (Kelebihan) *</label>
            <textarea
              v-model="verifyForm.strengths"
              rows="2"
              placeholder="Contoh: Sangat kuat pada pengerjaan Section Seat & Galley (Replacement & Repair)."
              class="w-full text-xs border border-green-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-green-400 resize-none"
            />
          </div>
          <div>
            <label class="block text-[11px] font-bold text-yellow-700 mb-1">Development Areas (Area Pengembangan) *</label>
            <textarea
              v-model="verifyForm.development_areas"
              rows="2"
              placeholder="Contoh: Perlu peningkatan kapabilitas Troubleshooting pada sistem IFE & Avionic cabin."
              class="w-full text-xs border border-yellow-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-yellow-400 resize-none"
            />
          </div>
          <div>
            <label class="block text-[11px] font-bold text-blue-700 mb-1">Recommended Action (Tindakan Rekomendasi) *</label>
            <textarea
              v-model="verifyForm.recommended_action"
              rows="2"
              placeholder="Contoh: Menugaskan OJT khusus A330 IFE Troubleshooting bersama teknisi Expert (L4)."
              class="w-full text-xs border border-blue-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-400 resize-none"
            />
          </div>
          <div class="flex items-center gap-2 justify-end pt-1">
            <button
              @click="showVerifyForm = false"
              class="text-xs px-4 py-1.5 rounded-lg border border-gray-300 text-gray-600 hover:bg-gray-100 transition"
            >Batal</button>
            <button
              @click="submitVerification"
              :disabled="verifySaving"
              class="text-xs px-5 py-1.5 rounded-lg bg-[#1E3A5F] text-white font-bold hover:bg-[#16304f] transition disabled:opacity-50"
            >
              {{ verifySaving ? 'Menyimpan...' : '✓ Simpan & Verifikasi' }}
            </button>
          </div>
        </div>

        <!-- Tampilan summary yang sudah ada -->
        <div v-if="managerSummary && !showVerifyForm" class="space-y-3">
          <!-- Strengths -->
          <div class="p-4 bg-green-50 border border-green-200 rounded-xl">
            <p class="text-xs font-bold text-green-700 mb-1">Strengths (Kelebihan):</p>
            <p class="text-sm text-green-900">{{ managerSummary.strengths }}</p>
          </div>
          <!-- Development Areas -->
          <div class="p-4 bg-yellow-50 border border-yellow-200 rounded-xl">
            <p class="text-xs font-bold text-yellow-700 mb-1">Development Areas (Area Pengembangan):</p>
            <p class="text-sm text-yellow-900">{{ managerSummary.development_areas }}</p>
          </div>
          <!-- Recommended Action -->
          <div class="p-4 bg-blue-50 border border-blue-200 rounded-xl">
            <p class="text-xs font-bold text-blue-700 mb-1">Recommended Action (Tindakan Rekomendasi):</p>
            <p class="text-sm text-blue-900">{{ managerSummary.recommended_action }}</p>
          </div>
          <!-- Footer info -->
          <p v-if="verifiedAt" class="text-[11px] text-gray-400 text-right">
            Diverifikasi oleh <span class="font-semibold text-gray-600">{{ verifiedByName ?? managerName }}</span>
            pada {{ new Date(verifiedAt).toLocaleString('id-ID', { day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' }) }}
          </p>
        </div>

        <!-- Belum ada summary -->
        <div v-if="!managerSummary && !showVerifyForm" class="py-8 text-center text-gray-400 text-xs">
          <svg class="w-10 h-10 mx-auto mb-2 text-gray-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
          Belum ada Manager Summary untuk crew ini.
          <span v-if="isManagerOrAdmin" class="block mt-1 font-semibold text-[#1E3A5F] cursor-pointer hover:underline" @click="openVerifyForm">
            Klik "Buat Summary" untuk memulai verifikasi.
          </span>
        </div>
      </div>

      <!-- ============================================================== -->
      <!-- 5. RIWAYAT PERUBAHAN KOMPETENSI (AUDIT TRAIL)                   -->
      <!-- ============================================================== -->
      <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
        <div class="flex items-center justify-between gap-2 mb-3">
          <h3 class="text-sm font-bold text-[#1E3A5F]">Riwayat Perubahan Kompetensi</h3>
          <button
            v-if="canClearHistory && history.length > 0"
            @click="clearEmployeeHistory"
            :disabled="clearingHistory"
            title="Bersihkan riwayat perubahan pegawai ini"
            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-semibold bg-red-50 text-red-600 border border-red-200 hover:bg-red-100 transition disabled:opacity-50"
          >
            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
              <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
            </svg>
            <span>{{ clearingHistory ? 'Membersihkan...' : 'Bersihkan Log' }}</span>
          </button>
        </div>
        <div class="space-y-2.5">
          <div
            v-for="h in history"
            :key="h.id"
            class="flex items-start gap-3 text-xs border-l-2 border-[#1E3A5F] pl-3 py-1"
          >
            <div class="text-gray-400 min-w-[130px] font-mono text-[11px]">
              {{ new Date(h.changed_at).toLocaleString('id-ID') }}
            </div>
            <div class="flex-1">
              <span class="font-bold text-gray-800">{{ h.assessment?.skill?.name }}:</span>
              Current (L{{ h.old_current ?? '-' }} → L{{ h.new_current ?? '-' }}),
              Target (L{{ h.old_target ?? '-' }} → L{{ h.new_target ?? '-' }})
              <span v-if="h.reason" class="text-gray-500 italic block mt-0.5">Alasan: {{ h.reason }}</span>
            </div>
            <div class="text-gray-500 font-medium">Oleh: {{ h.changed_by?.name || 'Sistem' }}</div>
          </div>
          <div v-if="history.length === 0" class="text-center py-4 text-gray-400 text-xs">
            Belum ada riwayat perubahan asesmen untuk pegawai ini.
          </div>
        </div>
      </div>
    </div>
  </AppLayout>
</template>
