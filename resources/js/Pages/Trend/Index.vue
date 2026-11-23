<script setup lang="ts">
import { ref, onMounted, watch } from 'vue'
import AppLayout from '@/Components/AppLayout.vue'
import axios from 'axios'
import * as echarts from 'echarts'

interface Props {
  units: Array<{ id: number; code: string; name: string }>
  default_unit_id: number | null
  auth_user: any
}

const props = defineProps<Props>()

const selectedUnitId = ref<number | null>(props.default_unit_id)
const loading = ref(false)
const snapshots = ref<Array<any>>([])
const chartRef = ref<HTMLDivElement | null>(null)
let trendChart: echarts.ECharts | null = null

async function fetchTrends() {
  if (!selectedUnitId.value) return
  loading.value = true

  try {
    const res = await axios.get('/api/trends', {
      params: { unit_id: selectedUnitId.value },
    })

    snapshots.value = res.data.snapshots
    renderTrendChart(res.data.snapshots)
  } catch (err) {
    console.error('Failed to load trends:', err)
  } finally {
    loading.value = false
  }
}

async function takeSnapshot() {
  if (!selectedUnitId.value) return
  try {
    await axios.post('/api/snapshots', {
      unit_id: selectedUnitId.value,
      snapshot_date: new Date().toISOString().split('T')[0],
    })
    alert('Snapshot berhasil disimpan!')
    fetchTrends()
  } catch (err) {
    alert('Gagal mengambil snapshot.')
  }
}

function renderTrendChart(snaps: Array<any>) {
  if (!chartRef.value) return
  if (!trendChart) trendChart = echarts.init(chartRef.value)

  const dates = snaps.map((s) => s.snapshot_date)
  const currents = snaps.map((s) => s.current_score)
  const targets = snaps.map((s) => s.target_score)

  trendChart.setOption({
    title: { text: 'Tren Kapabilitas Tim dari Waktu ke Waktu', left: 'center', textStyle: { fontSize: 13, color: '#1E3A5F' } },
    tooltip: { trigger: 'axis' },
    legend: { bottom: 0, data: ['Current Score %', 'Target Score %'] },
    grid: { left: '3%', right: '4%', bottom: '12%', top: '15%', containLabel: true },
    xAxis: { type: 'category', data: dates },
    yAxis: { type: 'value', min: 0, max: 100, axisLabel: { formatter: '{value}%' } },
    series: [
      {
        name: 'Current Score %',
        type: 'line',
        data: currents,
        itemStyle: { color: '#5CB85C' },
        lineStyle: { width: 3 },
        smooth: true,
      },
      {
        name: 'Target Score %',
        type: 'line',
        data: targets,
        itemStyle: { color: '#1E3A5F' },
        lineStyle: { type: 'dashed', width: 2 },
        smooth: true,
      },
    ],
  })
}

onMounted(() => {
  fetchTrends()
  window.addEventListener('resize', () => trendChart?.resize())
})

watch(selectedUnitId, () => {
  fetchTrends()
})
</script>

<template>
  <AppLayout>
    <template #header>
      <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 class="text-xl font-bold text-[#1E3A5F]">Tren Kapabilitas & Riwayat Snapshot</h1>
          <p class="text-xs text-gray-500">Pelacakan peningkatan kapabilitas per bulan/kuartal</p>
        </div>

        <div class="flex items-center gap-3">
          <select
            v-model="selectedUnitId"
            class="px-3 py-1.5 bg-white border border-gray-300 rounded-lg text-xs font-semibold text-gray-800"
          >
            <option v-for="u in units" :key="u.id" :value="u.id">
              {{ u.code }} – {{ u.name }}
            </option>
          </select>

          <button
            @click="takeSnapshot"
            class="px-3 py-1.5 bg-[#1E3A5F] hover:bg-[#152D4A] text-white text-xs font-semibold rounded-lg shadow-sm transition"
          >
            + Ambil Snapshot Manual
          </button>
        </div>
      </div>
    </template>

    <div class="space-y-6">
      <!-- Line chart -->
      <div class="bg-white p-5 rounded-xl border border-gray-200 shadow-sm">
        <div ref="chartRef" class="w-full h-80"></div>
      </div>

      <!-- History Table -->
      <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
          <h2 class="text-sm font-bold text-[#1E3A5F]">Daftar Snapshot Tersimpan</h2>
        </div>
        <table class="w-full text-left text-xs">
          <thead class="bg-gray-50 text-gray-600 uppercase font-semibold">
            <tr>
              <th class="px-6 py-3">Tanggal Snapshot</th>
              <th class="px-6 py-3 text-center">Jumlah Pegawai</th>
              <th class="px-6 py-3 text-center">Jumlah Skill</th>
              <th class="px-6 py-3 text-center">Current Score</th>
              <th class="px-6 py-3 text-center">Target Score</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-200">
            <tr v-for="s in snapshots" :key="s.id" class="hover:bg-gray-50">
              <td class="px-6 py-3 font-semibold text-gray-800">{{ s.snapshot_date }}</td>
              <td class="px-6 py-3 text-center">{{ s.employee_count }}</td>
              <td class="px-6 py-3 text-center">{{ s.skill_count }}</td>
              <td class="px-6 py-3 text-center font-bold text-green-600">{{ s.current_score }}%</td>
              <td class="px-6 py-3 text-center font-bold text-[#1E3A5F]">{{ s.target_score }}%</td>
            </tr>
            <tr v-if="snapshots.length === 0">
              <td colspan="5" class="px-6 py-8 text-center text-gray-400">
                Belum ada data snapshot untuk unit ini. Klik tombol "Ambil Snapshot Manual" untuk membuat snapshot pertama.
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </AppLayout>
</template>

