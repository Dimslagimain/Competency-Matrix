<script setup lang="ts">
import { ref, computed, onMounted, nextTick } from 'vue'
import AppLayout from '@/Components/AppLayout.vue'
import axios from 'axios'
import * as echarts from 'echarts'
import { usePage } from '@inertiajs/vue3'

interface Props {
  skill_id: number
  auth_user: any
}

const props = defineProps<Props>()

// Read appSettings from Inertia shared props
const pageProps = usePage().props as any
const capableThreshold = computed(() => pageProps.appSettings?.capable_threshold ?? 3)
const trainerThreshold = computed(() => pageProps.appSettings?.trainer_threshold ?? 4)

const loading = ref(true)
const skill = ref<any>(null)
const capableStaff = ref<Array<any>>([])
const gapStaff = ref<Array<any>>([])
const trainers = ref<Array<any>>([])

const histogramRef = ref<HTMLDivElement | null>(null)
let histogramChart: echarts.ECharts | null = null

async function fetchSkill() {
  loading.value = true
  let distribution: Record<number, number> | null = null
  try {
    const res = await axios.get(`/api/skills/${props.skill_id}`)
    skill.value = res.data.skill
    capableStaff.value = res.data.capable_staff
    gapStaff.value = res.data.gap_staff
    trainers.value = res.data.trainers
    distribution = res.data.distribution
  } catch (err) {
    console.error('Failed to load skill:', err)
  } finally {
    loading.value = false
    if (distribution) {
      await nextTick()
      renderHistogram(distribution)
    }
  }
}

function renderHistogram(dist: Record<number, number>) {
  if (!histogramRef.value) return
  if (!histogramChart) histogramChart = echarts.init(histogramRef.value)

  histogramChart.setOption({
    title: { text: 'Distribusi Level Pegawai', left: 'center', top: 6, textStyle: { fontSize: 13, color: '#1E3A5F' } },
    tooltip: { trigger: 'axis', axisPointer: { type: 'shadow' } },
    grid: { left: 24, right: 20, bottom: 16, top: 68, containLabel: true },
    xAxis: {
      type: 'category',
      data: ['Level 1\nAwareness', 'Level 2\nBasic', 'Level 3\nProficient', 'Level 4\nAdvance'],
      axisLabel: { fontSize: 11 },
    },
    yAxis: {
      type: 'value',
      minInterval: 1,
      max: (value: { max: number }) => Math.max(2, Math.ceil(value.max * 1.25)),
      name: 'Jumlah Pegawai',
      nameGap: 14,
      nameTextStyle: { align: 'left', fontSize: 11, color: '#64748b' },
    },
    series: [
      {
        name: 'Pegawai',
        type: 'bar',
        data: [
          { value: dist[1] || 0, itemStyle: { color: '#C00000' } },
          { value: dist[2] || 0, itemStyle: { color: '#F5A623' } },
          { value: dist[3] || 0, itemStyle: { color: '#5CB85C' } },
          { value: dist[4] || 0, itemStyle: { color: '#7030A0' } },
        ],
        label: { show: true, position: 'top', fontWeight: 'bold' },
      },
    ],
  })
}

onMounted(() => {
  fetchSkill()
  window.addEventListener('resize', () => histogramChart?.resize())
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
        <h1 class="text-xl font-bold text-[#1E3A5F]">Detail Skill</h1>
      </div>
    </template>

    <div v-if="loading" class="p-12 text-center text-gray-400">
      Memuat informasi skill...
    </div>

    <div v-else-if="skill" class="space-y-6">
      <!-- Skill Info Card -->
      <div class="bg-white p-6 rounded-xl border border-gray-200 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-4">
          <div>
            <div class="flex items-center gap-2 mb-1">
              <span class="font-mono text-xs font-bold bg-[#1E3A5F] text-white px-2 py-0.5 rounded">{{ skill.code }}</span>
              <span class="text-xs text-gray-500 bg-gray-100 px-2 py-0.5 rounded">{{ skill.category }}</span>
            </div>
            <h2 class="text-2xl font-bold text-gray-900">{{ skill.name }}</h2>
            <p class="text-sm text-gray-600 mt-2 max-w-2xl">{{ skill.description || 'Tidak ada deskripsi detail.' }}</p>
          </div>

          <div class="flex items-center gap-4 bg-gray-50 p-4 rounded-xl border border-gray-200">
            <div class="text-center px-3">
              <div class="text-xs text-gray-500">Capable (L{{ capableThreshold }}+)</div>
              <div class="text-2xl font-bold text-green-600">{{ capableStaff.length }}</div>
            </div>
            <div class="text-center px-3 border-l border-gray-300">
              <div class="text-xs text-gray-500">Need Training</div>
              <div class="text-2xl font-bold text-red-600">{{ gapStaff.length }}</div>
            </div>
            <div class="text-center px-3 border-l border-gray-300">
              <div class="text-xs text-gray-500">Trainers (L{{ trainerThreshold }})</div>
              <div class="text-2xl font-bold text-purple-600">{{ trainers.length }}</div>
            </div>
          </div>
        </div>
      </div>

      <!-- Histogram & Trainers -->
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Histogram -->
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
          <div ref="histogramRef" class="w-full h-72"></div>
        </div>

        <!-- Trainers (L4) -->
        <div class="bg-white p-5 rounded-xl border border-gray-200 shadow-sm flex flex-col">
          <h3 class="text-sm font-bold text-[#1E3A5F] mb-3 flex items-center gap-2">
            <span>Kandidat Trainer (Level {{ trainerThreshold }} - Expert)</span>
            <span class="text-xs bg-purple-100 text-purple-700 px-2 py-0.5 rounded-full font-bold">{{ trainers.length }}</span>
          </h3>
          <div class="flex-1 overflow-y-auto space-y-2 max-h-64">
            <div
              v-for="t in trainers"
              :key="t.id"
              class="p-3 bg-purple-50/50 border border-purple-200 rounded-lg flex items-center justify-between text-xs"
            >
              <div>
                <div class="font-bold text-purple-900">{{ t.name }}</div>
                <div class="text-gray-500 font-mono">NOPEG: {{ t.nik }} • {{ t.job_role }}</div>
              </div>
              <span class="px-2 py-1 bg-[#7030A0] text-white rounded font-bold text-xs">
                Trainer Ready
              </span>
            </div>
            <div v-if="trainers.length === 0" class="p-6 text-center text-gray-400 text-xs">
              Belum ada pegawai dengan level {{ trainerThreshold }} (Expert) pada skill ini.
            </div>
          </div>
        </div>
      </div>

      <!-- Capable vs Gap Staff lists -->
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Capable Staff -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
          <h3 class="text-sm font-bold text-green-700 mb-3">Pegawai Capable (Level {{ capableThreshold }}+)</h3>
          <div class="space-y-2 max-h-64 overflow-y-auto">
            <div
              v-for="c in capableStaff"
              :key="c.id"
              class="p-2.5 bg-green-50/50 border border-green-200 rounded-lg flex items-center justify-between text-xs"
            >
              <div>
                <span class="font-bold text-gray-900">{{ c.name }}</span>
                <span class="text-gray-500 ml-2 font-mono">({{ c.job_role }})</span>
              </div>
              <span class="px-2 py-0.5 rounded font-bold text-white" :style="{ backgroundColor: c.current_level === 4 ? '#7030A0' : '#5CB85C' }">
                L{{ c.current_level }}
              </span>
            </div>
          </div>
        </div>

        <!-- Staff with Gap -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
          <h3 class="text-sm font-bold text-red-700 mb-3">Pegawai dengan Gap (Perlu Training)</h3>
          <div class="space-y-2 max-h-64 overflow-y-auto">
            <div
              v-for="g in gapStaff"
              :key="g.id"
              class="p-2.5 bg-red-50/50 border border-red-200 rounded-lg flex items-center justify-between text-xs"
            >
              <div>
                <span class="font-bold text-gray-900">{{ g.name }}</span>
                <span class="text-gray-500 ml-2 font-mono">({{ g.job_role }})</span>
              </div>
              <div class="flex items-center gap-2">
                <span class="text-gray-600">L{{ g.current_level ?? '-' }} &rarr; Target L{{ g.target_level }}</span>
                <span class="px-2 py-0.5 rounded font-bold bg-red-600 text-white">
                  Gap {{ g.gap }}
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

