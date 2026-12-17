<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted, watch, nextTick } from 'vue'
import AppLayout from '@/Components/AppLayout.vue'
import KpiCard from '@/Components/KpiCard.vue'
import axios from 'axios'
import * as echarts from 'echarts/core'
import { LineChart, GaugeChart, PieChart, BarChart } from 'echarts/charts'
import {
  TitleComponent,
  TooltipComponent,
  LegendComponent,
  GridComponent,
  DataZoomComponent,
  MarkLineComponent,
} from 'echarts/components'
import { CanvasRenderer } from 'echarts/renderers'

echarts.use([
  LineChart,
  GaugeChart,
  PieChart,
  BarChart,
  TitleComponent,
  TooltipComponent,
  LegendComponent,
  GridComponent,
  DataZoomComponent,
  MarkLineComponent,
  CanvasRenderer,
])

interface DashboardPayload {
  unit: { id: number; name: string; code: string }
  stats: {
    employee_count: number
    skill_count: number
    current_pct: number
    target_pct: number
    upskill_target_date?: string | null
  }
  line_chart: Array<{ name: string; current_pct: number; target_pct: number }>
  gauge: { current: number; target: number }
  donut: { current: number; gap1: number; gap2: number }
  top_gaps: Array<{ skill_id: number; skill_name: string; skill_code: string; gap: number; current_pct: number; target_pct: number }>
  broad_threshold: number
}

interface Props {
  units: Array<{ id: number; code: string; name: string }>
  default_unit_id: number | null
  initial_dashboard?: DashboardPayload | null
  auth_user: any
}

const props = defineProps<Props>()

const FLEET_TYPE_OPTIONS = ['A320', 'A320 NEO', 'A330-900', 'A330-300', 'B737-800', 'B737-MAX', 'B777-300ER']
const selectedUnitId = ref<number | null>(props.default_unit_id)
const selectedFleetType = ref<string>(FLEET_TYPE_OPTIONS[0])
const loading = ref(false)

const stats = ref(
  props.initial_dashboard?.stats ?? {
    employee_count: 0,
    skill_count: 0,
    current_pct: 0,
    target_pct: 0,
  }
)

const unitInfo = ref(props.initial_dashboard?.unit ?? { id: 0, name: '', code: '' })
const topGaps = ref<DashboardPayload['top_gaps']>(props.initial_dashboard?.top_gaps ?? [])
const priorityList = ref<Array<any>>(
  (props.initial_dashboard?.top_gaps ?? []).map((g) => ({
    skill_name: g.skill_name,
    skill_code: g.skill_code,
    gap_count: g.gap,
    current_pct: `${g.current_pct}%`,
    target_pct: `${g.target_pct}%`,
    urgency: g.gap >= 5 ? 'Tinggi' : g.gap >= 2 ? 'Sedang' : 'Rendah',
  }))
)

// Filter unit options into Crew JKTTNL and Other Units
const jkttnlUnits = computed(() => props.units.filter((u) => u.code.startsWith('JKTTNL')))
const otherUnits = computed(() => props.units.filter((u) => !u.code.startsWith('JKTTNL')))

// Chart DOM refs
const lineChartRef = ref<HTMLDivElement | null>(null)
const gaugeChartRef = ref<HTMLDivElement | null>(null)
const donutChartRef = ref<HTMLDivElement | null>(null)
const barChartRef = ref<HTMLDivElement | null>(null)

let lineChart: echarts.ECharts | null = null
let gaugeChart: echarts.ECharts | null = null
let donutChart: echarts.ECharts | null = null
let barChart: echarts.ECharts | null = null
let resizeObserver: ResizeObserver | null = null
let activeRequestController: AbortController | null = null

async function applyDashboardData(data: DashboardPayload) {
  unitInfo.value = data.unit
  stats.value = data.stats
  topGaps.value = data.top_gaps
  generatePriorityList(data.line_chart, data.top_gaps)

  await nextTick()
  renderLineChart(data.line_chart, data.broad_threshold)
  renderGaugeChart(data.gauge.current, data.gauge.target)
  renderDonutChart(data.donut)
  renderBarChart(data.top_gaps)
}

async function fetchDashboardData() {
  if (!selectedUnitId.value) return
  activeRequestController?.abort()
  activeRequestController = new AbortController()
  loading.value = true

  try {
    const res = await axios.get('/api/dashboard', {
      params: {
        unit_id: selectedUnitId.value,
        fleet_type: selectedFleetType.value,
      },
      signal: activeRequestController.signal,
    })

    await applyDashboardData(res.data)
  } catch (err: any) {
    if (axios.isCancel(err) || err?.name === 'CanceledError') return
    console.error('Failed to fetch dashboard data:', err)
  } finally {
    loading.value = false
  }
}

function renderLineChart(lineData: Array<{ name: string; current_pct: number; target_pct: number }>, broadThreshold: number) {
  if (!lineChartRef.value) return
  if (!lineChart) lineChart = echarts.init(lineChartRef.value)

  const names = lineData.map((d) => d.name)
  const currents = lineData.map((d) => d.current_pct)
  const targets = lineData.map((d) => d.target_pct)

  lineChart.setOption({
    title: { text: 'Current vs Target Individual Capability', left: 'center', top: 5, textStyle: { fontSize: 13, color: '#1E3A5F' } },
    tooltip: {
      trigger: 'axis',
      formatter: (params: any) => {
        let str = `<b>${params[0].name}</b><br/>`
        params.forEach((p: any) => {
          str += `${p.marker} ${p.seriesName}: <b>${p.value}%</b><br/>`
        })
        return str
      },
    },
    legend: { bottom: 0, data: ['Current', 'Target', 'Broad Capability Threshold (75%)'], textStyle: { fontSize: 11 } },
    grid: { left: '3%', right: '4%', bottom: names.length > 15 ? '20%' : '14%', top: '15%', containLabel: true },
    xAxis: {
      type: 'category',
      data: names,
      axisLabel: {
        rotate: names.length > 8 ? 45 : 0,
        interval: 0,
        fontSize: 10,
        formatter: (val: string) => {
          return val.length > 15 ? val.slice(0, 13) + '...' : val
        },
      },
    },
    yAxis: {
      type: 'value',
      min: 0,
      max: 100,
      axisLabel: { formatter: '{value}%' },
    },
    dataZoom: names.length > 15 ? [
      { type: 'inside', start: 0, end: Math.min(100, Math.round((14 / names.length) * 100)) },
      { type: 'slider', height: 18, bottom: 22, start: 0, end: Math.min(100, Math.round((14 / names.length) * 100)) },
    ] : [],
    series: [
      {
        name: 'Current',
        type: 'line',
        data: currents,
        itemStyle: { color: '#1E3A5F' },
        lineStyle: { width: 2.5 },
      },
      {
        name: 'Target',
        type: 'line',
        data: targets,
        itemStyle: { color: '#0284C7' },
        lineStyle: { type: 'dashed', width: 2 },
      },
      {
        name: 'Broad Capability Threshold (75%)',
        type: 'line',
        data: [],
        markLine: {
          silent: true,
          lineStyle: { color: '#C00000', type: 'dashed', width: 1.5 },
          data: [{ yAxis: broadThreshold || 75 }],
          label: { formatter: 'Threshold (75%)', position: 'end' },
        },
      },
    ],
  })
}

function renderGaugeChart(current: number, target: number) {
  if (!gaugeChartRef.value) return
  if (!gaugeChart) gaugeChart = echarts.init(gaugeChartRef.value)

  gaugeChart.setOption({
    title: { text: 'Current vs Target Team Capability', left: 'center', top: 5, textStyle: { fontSize: 13, color: '#1E3A5F' } },
    tooltip: { formatter: '{a} <br/>{b} : {c}%' },
    series: [
      {
        name: 'Team Score',
        type: 'gauge',
        startAngle: 180,
        endAngle: 0,
        min: 0,
        max: 100,
        radius: '85%',
        center: ['50%', '68%'],
        axisLine: {
          lineStyle: {
            width: 20,
            color: [
              [0.25, '#C00000'], // Broad (0-25%)
              [0.50, '#F5A623'], // Developing (25-50%)
              [0.75, '#5CB85C'], // Capability Threshold (50-75%)
              [1.00, '#7030A0'], // Expert (75-100%)
            ],
          },
        },
        pointer: { itemStyle: { color: '#1E3A5F' }, length: '65%', width: 4 },
        axisTick: { show: false },
        splitLine: { length: 8, lineStyle: { color: '#fff', width: 2 } },
        axisLabel: { distance: 22, color: '#4B5563', fontSize: 10, formatter: '{value}%' },
        title: { offsetCenter: [0, '-22%'], fontSize: 11, color: '#6B7280' },
        detail: {
          fontSize: 18,
          fontWeight: 'bold',
          offsetCenter: [0, '20%'],
          valueAnimation: true,
          formatter: (v: number) => `${v.toFixed(1)}%\n(Target: ${target.toFixed(1)}%)`,
          color: '#1E3A5F',
        },
        data: [{ value: current, name: 'Current Score' }],
      },
    ],
  })
}

function renderDonutChart(donut: { current: number; gap1: number; gap2: number }) {
  if (!donutChartRef.value) return
  if (!donutChart) donutChart = echarts.init(donutChartRef.value)

  donutChart.setOption({
    title: { text: 'Current vs Target vs Absolute Potential', left: 'center', top: 5, textStyle: { fontSize: 13, color: '#1E3A5F' } },
    tooltip: { trigger: 'item', formatter: '{b}: <b>{c}%</b> ({d}%)' },
    legend: { bottom: 0, textStyle: { fontSize: 10 } },
    series: [
      {
        name: 'Capability Breakdown',
        type: 'pie',
        radius: ['40%', '68%'],
        center: ['50%', '48%'],
        avoidLabelOverlap: false,
        itemStyle: { borderRadius: 6, borderColor: '#fff', borderWidth: 2 },
        label: { show: false },
        emphasis: { label: { show: true, fontSize: 11, fontWeight: 'bold' } },
        data: [
          { value: donut.current, name: 'Current Team Score', itemStyle: { color: '#5CB85C' } },
          { value: donut.gap1, name: 'Gap (Current to Target)', itemStyle: { color: '#F5A623' } },
          { value: donut.gap2, name: 'Gap (Target to 100%)', itemStyle: { color: '#E5E7EB' } },
        ],
      },
    ],
  })
}

function renderBarChart(topGapsData: Array<any>) {
  if (!barChartRef.value) return
  if (!barChart) barChart = echarts.init(barChartRef.value)

  const names = topGapsData.map((d) => d.skill_name).reverse()
  const gaps = topGapsData.map((d) => d.gap).reverse()

  barChart.setOption({
    title: { text: 'Top Skill Gaps', left: 'center', top: 5, textStyle: { fontSize: 13, color: '#1E3A5F' } },
    tooltip: { trigger: 'axis', axisPointer: { type: 'shadow' } },
    grid: { left: '3%', right: '8%', bottom: '5%', top: '15%', containLabel: true },
    xAxis: { type: 'value', minInterval: 1 },
    yAxis: {
      type: 'category',
      data: names,
      axisLabel: {
        fontSize: 10,
        formatter: (val: string) => val.length > 22 ? val.slice(0, 20) + '...' : val,
      },
    },
    series: [
      {
        name: 'Gap Pegawai',
        type: 'bar',
        data: gaps,
        itemStyle: { color: '#C00000', borderRadius: [0, 4, 4, 0] },
        label: { show: true, position: 'right', fontWeight: 'bold', color: '#C00000', formatter: '{c}' },
      },
    ],
  })
}

function generatePriorityList(lineData: Array<any>, gaps: Array<any>) {
  priorityList.value = gaps.map((g) => ({
    skill_name: g.skill_name,
    skill_code: g.skill_code,
    gap_count: g.gap,
    current_pct: `${g.current_pct}%`,
    target_pct: `${g.target_pct}%`,
    urgency: g.gap >= 5 ? 'Tinggi' : g.gap >= 2 ? 'Sedang' : 'Rendah',
  }))
}

function handleResize() {
  lineChart?.resize()
  gaugeChart?.resize()
  donutChart?.resize()
  barChart?.resize()
}

onMounted(() => {
  if (props.initial_dashboard) {
    applyDashboardData(props.initial_dashboard)
  } else {
    fetchDashboardData()
  }

  window.addEventListener('resize', handleResize)

  if (typeof ResizeObserver !== 'undefined') {
    resizeObserver = new ResizeObserver(() => {
      handleResize()
    })
    if (lineChartRef.value) resizeObserver.observe(lineChartRef.value)
    if (gaugeChartRef.value) resizeObserver.observe(gaugeChartRef.value)
    if (donutChartRef.value) resizeObserver.observe(donutChartRef.value)
    if (barChartRef.value) resizeObserver.observe(barChartRef.value)
  }
})

onUnmounted(() => {
  activeRequestController?.abort()
  window.removeEventListener('resize', handleResize)
  resizeObserver?.disconnect()
  lineChart?.dispose()
  gaugeChart?.dispose()
  donutChart?.dispose()
  barChart?.dispose()
})

watch([selectedUnitId, selectedFleetType], () => {
  fetchDashboardData()
})
</script>

<template>
  <AppLayout>
    <template #header>
      <div>
        <h1 class="text-xl font-bold text-[#1E3A5F]">Dashboard Matriks Kompetensi</h1>
        <p class="text-xs text-gray-500">Pemantauan Kapabilitas & Gap Pelatihan Pegawai</p>
      </div>
    </template>

    <div class="space-y-6">
      <!-- Filter Unit / Tim Kerja (di bawah header dan di atas baris Nama Tim/Unit) -->
      <div class="flex flex-wrap items-center justify-between gap-3 bg-white p-3.5 px-4 rounded-xl border border-gray-200 shadow-xs">
        <div class="flex items-center gap-2">
          <div class="w-2.5 h-2.5 rounded-full bg-[#1E3A5F]"></div>
          <span class="text-xs font-bold uppercase tracking-wider text-gray-600">Unit / Tim Kerja:</span>
        </div>
        <div class="flex flex-wrap items-center gap-2.5 w-full sm:w-auto">
          <div class="flex items-center gap-1.5">
            <span class="text-xs font-bold uppercase tracking-wider text-gray-500">Fleet Type:</span>
            <select
              v-model="selectedFleetType"
              class="px-3 py-1.5 bg-blue-50/70 border border-blue-200 rounded-lg text-xs font-bold text-[#1E3A5F] focus:ring-2 focus:ring-[#1E3A5F] outline-none"
            >
              <option v-for="ft in FLEET_TYPE_OPTIONS" :key="ft" :value="ft">
                {{ ft }}
              </option>
            </select>
          </div>
          <select
            v-model="selectedUnitId"
            class="w-full sm:w-auto px-3.5 py-1.5 bg-gray-50 hover:bg-gray-100/80 border border-gray-300 rounded-lg text-xs font-bold text-[#1E3A5F] focus:ring-2 focus:ring-[#1E3A5F] outline-none shadow-2xs transition-all cursor-pointer min-w-[280px]"
          >
            <!-- Optgroup for Crew JKTTNL 1-7 -->
            <optgroup v-if="jkttnlUnits.length > 0" label="Crew Line Maintenance">
              <option v-for="u in jkttnlUnits" :key="u.id" :value="u.id">
                {{ u.code }} – {{ u.name }}
              </option>
            </optgroup>
            <!-- Optgroup for Other Units -->
            <optgroup v-if="otherUnits.length > 0" label="Unit / Departemen Lain">
              <option v-for="u in otherUnits" :key="u.id" :value="u.id">
                {{ u.code }} – {{ u.name }}
              </option>
            </optgroup>
          </select>
        </div>
      </div>

      <!-- KPI Cards Row -->
      <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3.5 sm:gap-4">
        <KpiCard
          title="Nama Tim/Unit"
          :value="unitInfo.code || '-'"
          :subtitle="unitInfo.name"
          icon="office-building"
        />
        <KpiCard
          title="Jumlah Pegawai"
          :value="stats.employee_count"
          subtitle="Pegawai Aktif"
          icon="users"
        />
        <KpiCard
          title="Jumlah Skill"
          :value="stats.skill_count"
          subtitle="Skill Tercatat"
          icon="academic-cap"
        />
        <KpiCard
          title="Current Team Score"
          :value="`${stats.current_pct}%`"
          subtitle="Skor Kapabilitas Saat Ini"
          color="#5CB85C"
        />
        <KpiCard
          title="Target Team Score"
          :value="`${stats.target_pct}%`"
          subtitle="Target Kapabilitas Unit"
          color="#1E3A5F"
        />
      </div>

      <!-- Charts Row 1: Line Chart & Gauge -->
      <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Line Chart (2 cols) -->
        <div class="lg:col-span-2 bg-white rounded-xl shadow-sm border border-gray-200 p-4 min-w-0 overflow-hidden">
          <div ref="lineChartRef" class="w-full h-80"></div>
        </div>

        <!-- Gauge Chart (1 col) -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 flex flex-col items-center justify-center min-w-0 overflow-hidden">
          <div ref="gaugeChartRef" class="w-full h-80"></div>
        </div>
      </div>

      <!-- Charts Row 2: Donut & Top Skill Gaps Bar Chart -->
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Donut Chart -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 min-w-0 overflow-hidden">
          <div ref="donutChartRef" class="w-full h-72"></div>
        </div>

        <!-- Top Skill Gaps Bar -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 min-w-0 overflow-hidden">
          <div ref="barChartRef" class="w-full h-72"></div>
        </div>
      </div>

      <!-- Training Priority List Table -->
      <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
          <div>
            <h2 class="text-base font-bold text-[#1E3A5F]">Training Priority List</h2>
            <p class="text-xs text-gray-500">Daftar skill dengan gap terbesar yang memerlukan intervensi pelatihan</p>
          </div>
          <a
            :href="`/api/export/matrix.xlsx?unit_id=${selectedUnitId}`"
            class="px-3 py-1.5 bg-[#1E3A5F] hover:bg-[#152D4A] text-white text-xs font-semibold rounded-lg shadow-sm transition flex items-center gap-1.5"
          >
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
            </svg>
            Export Excel
          </a>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-left text-sm">
            <thead class="bg-gray-50 text-gray-600 text-xs uppercase font-semibold border-b border-gray-200">
              <tr>
                <th class="px-6 py-3">Kode Skill</th>
                <th class="px-6 py-3">Nama Skill</th>
                <th class="px-6 py-3 text-center">Gap Pegawai</th>
                <th class="px-6 py-3 text-center">Current Score</th>
                <th class="px-6 py-3 text-center">Target Score</th>
                <th class="px-6 py-3 text-center">Urgensi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-if="priorityList.length === 0">
                <td colspan="6" class="px-6 py-8 text-center text-sm text-gray-400">
                  Semua skill telah mencapai target kapabilitas (Tidak ada gap).
                </td>
              </tr>
              <tr v-for="item in priorityList" :key="item.skill_code" class="hover:bg-gray-50 transition">
                <td class="px-6 py-3.5 font-mono text-xs font-semibold text-[#1E3A5F]">
                  {{ item.skill_code }}
                </td>
                <td class="px-6 py-3.5 font-medium text-gray-800">
                  {{ item.skill_name }}
                </td>
                <td class="px-6 py-3.5 text-center">
                  <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-red-100 text-red-700">
                    {{ item.gap_count }} Pegawai
                  </span>
                </td>
                <td class="px-6 py-3.5 text-center font-semibold text-gray-700">
                  {{ item.current_pct }}
                </td>
                <td class="px-6 py-3.5 text-center font-semibold text-blue-700">
                  {{ item.target_pct }}
                </td>
                <td class="px-6 py-3.5 text-center">
                  <span
                    :class="[
                      'inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold',
                      item.urgency === 'Tinggi' ? 'bg-red-50 text-red-600 border border-red-200' :
                      item.urgency === 'Sedang' ? 'bg-amber-50 text-amber-600 border border-amber-200' :
                      'bg-green-50 text-green-600 border border-green-200'
                    ]"
                  >
                    {{ item.urgency }}
                  </span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </AppLayout>
</template>
