<script setup lang="ts">
import { ref, computed, onMounted, watch } from 'vue'
import { usePage } from '@inertiajs/vue3'
import AppLayout from '@/Components/AppLayout.vue'
import CompetencyLegend from '@/Components/CompetencyLegend.vue'
import { cellStyle, formatCell, LEVEL_COLORS } from '@/lib/colors'
import { currentScorePercent, targetScorePercent, countCapable, requiredCapable, capabilityGap, Cell } from '@/lib/scoring'
import axios from 'axios'

interface Props {
  units: Array<{ id: number; code: string; name: string }>
  categories: string[]
  default_unit_id: number | null
  auth_user: {
    id: number
    name: string
    email: string
    role: string
    can_edit: boolean
  }
}

const props = defineProps<Props>()

const pageProps = usePage().props as any
const capableThreshold = computed(() => pageProps.appSettings?.capable_threshold ?? 3)

const selectedUnitId = ref<number | null>(props.default_unit_id)
const selectedRole = ref<string>('')
const selectedCategory = ref<string>('')
const selectedSection = ref<string>('')
const selectedDimension = ref<string>('')
const FLEET_TYPE_OPTIONS = ['A320', 'A320 NEO', 'A330-900', 'A330-300', 'B737-800', 'B737-MAX', 'B777-300ER']
const selectedFleetType = ref<string>(FLEET_TYPE_OPTIONS[0])
const onlyHasGap = ref<boolean>(false)
const searchQuery = ref<string>('')

// View mode: 'matrix' (Team Matrix) or 'cabin_sheet' (Excel Sheet Style per Employee)
const viewMode = ref<'matrix' | 'cabin_sheet'>('matrix')
const selectedCabinEmployeeId = ref<number | null>(null)

const loading = ref(false)
const saving = ref(false)

const employees = ref<Array<any>>([])
const skills = ref<Array<any>>([])
const assessments = ref<Record<number, Record<number, any>>>({})
const skillSummaries = ref<Record<number, any>>({})
const availableSections = ref<string[]>([])
const availableDimensions = ref<string[]>([])
const relevantDimensions = ref<string[]>([])

function isDimensionRelevant(dim: string): boolean {
  if (!selectedSection.value && !selectedCategory.value) return true
  return relevantDimensions.value.includes(dim)
}

// Cabin Sheet structured data
const cabinSheetData = ref<{
  employee: any
  sections: Array<{ name: string; components: Array<{ component: string; tasks: Record<string, any> }> }>
  knowledge: Array<any>
  dimensions: string[]
} | null>(null)
const loadingSheet = ref(false)

const cabinDimensions = computed(() => cabinSheetData.value?.dimensions ?? [])

const dimHeaderClasses: Record<string, string> = {
  Inspection: 'text-blue-900 bg-blue-50',
  Perform: 'text-teal-900 bg-teal-50',
  Adjustment: 'text-cyan-900 bg-cyan-50',
  Replacement: 'text-indigo-900 bg-indigo-50',
  'Removal & Installation': 'text-violet-900 bg-violet-50',
  Repair: 'text-emerald-900 bg-emerald-50',
  'Functional Test': 'text-sky-900 bg-sky-50',
  Troubleshooting: 'text-amber-900 bg-amber-50',
  'Inventory / Record Check': 'text-orange-900 bg-orange-50',
  'Quality / Operational Check': 'text-lime-900 bg-lime-50',
  'Software Reload': 'text-fuchsia-900 bg-fuchsia-50',
}

// Active cell for edit popover
const activeCell = ref<{
  employeeId: number
  skillId: number
  employeeName: string
  skillName: string
  current: number | null
  target: number | null
  isExempt: boolean
  note: string
  assessmentId?: number
} | null>(null)

// Crew Detail Modal state (when user clicks crew name)
const showCrewModal = ref(false)
const selectedCrew = ref<any>(null)
const crewSkillFilter = ref('')
const crewStatusFilter = ref('')

function openCrewDetail(emp: any) {
  selectedCrew.value = emp
  crewSkillFilter.value = ''
  crewStatusFilter.value = ''
  showCrewModal.value = true
}

function closeCrewDetail() {
  showCrewModal.value = false
  selectedCrew.value = null
}

const crewCompetenciesList = computed(() => {
  if (!selectedCrew.value) return []
  return skills.value.map(s => {
    const cell = getCell(selectedCrew.value.id, s.id)
    const cur = cell.current_level
    const tar = cell.target_level
    const isExempt = Boolean(cell.is_exempt)
    const gap = (!isExempt && tar !== null && (cur === null || cur < tar)) ? Math.max(0, tar - (cur ?? 0)) : 0
    const isCapable = !isExempt && cur !== null && cur >= capableThreshold.value

    return {
      skill: s,
      cell: cell,
      current: cur,
      target: tar,
      isExempt: isExempt,
      gap: gap,
      isCapable: isCapable,
      note: cell.note || '',
    }
  }).filter(item => {
    if (crewSkillFilter.value) {
      const q = crewSkillFilter.value.toLowerCase()
      const matchName = item.skill.name.toLowerCase().includes(q)
      const matchCode = item.skill.code.toLowerCase().includes(q)
      const matchSec = (item.skill.section || item.skill.category || '').toLowerCase().includes(q)
      if (!matchName && !matchCode && !matchSec) return false
    }
    if (crewStatusFilter.value === 'gap') {
      return item.gap > 0
    }
    if (crewStatusFilter.value === 'capable') {
      return item.isCapable
    }
    if (crewStatusFilter.value === 'exempt') {
      return item.isExempt
    }
    return true
  })
})

function viewCrewInCabinSheet(empId: number) {
  selectedCabinEmployeeId.value = empId
  viewMode.value = 'cabin_sheet'
  closeCrewDetail()
  fetchCabinSheet()
}

async function fetchMatrixData() {
  if (!selectedUnitId.value) return
  loading.value = true

  try {
    const res = await axios.get('/api/matrix', {
      params: {
        unit_id: selectedUnitId.value,
        job_role: selectedRole.value || undefined,
        skill_category: selectedCategory.value || undefined,
        section: selectedSection.value || undefined,
        task_dimension: selectedDimension.value || undefined,
        fleet_type: selectedFleetType.value || undefined,
        has_gap: onlyHasGap.value ? 1 : undefined,
        search: searchQuery.value || undefined,
      },
    })

    employees.value = res.data.employees
    skills.value = res.data.skills
    assessments.value = res.data.assessments || {}
    skillSummaries.value = res.data.skill_summaries || {}
    availableSections.value = res.data.available_sections || []
    availableDimensions.value = res.data.available_dimensions || []
    relevantDimensions.value = res.data.relevant_dimensions || []

    if (selectedDimension.value && (selectedSection.value || selectedCategory.value) && !relevantDimensions.value.includes(selectedDimension.value)) {
      selectedDimension.value = ''
    }

    if (employees.value.length > 0 && !selectedCabinEmployeeId.value) {
      selectedCabinEmployeeId.value = employees.value[0].id
    }

    if (viewMode.value === 'cabin_sheet') {
      fetchCabinSheet()
    }
  } catch (err) {
    console.error('Failed to load matrix:', err)
  } finally {
    loading.value = false
  }
}

async function fetchCabinSheet() {
  if (!selectedCabinEmployeeId.value) return
  loadingSheet.value = true
  try {
    const res = await axios.get('/api/matrix/cabin-sheet', {
      params: {
        employee_id: selectedCabinEmployeeId.value,
        fleet_type: selectedFleetType.value || undefined,
      },
    })
    cabinSheetData.value = res.data
  } catch (err) {
    console.error('Failed to load cabin sheet:', err)
  } finally {
    loadingSheet.value = false
  }
}

function getCell(employeeId: number, skillId: number) {
  return assessments.value[employeeId]?.[skillId] || {
    id: null,
    current_level: null,
    target_level: null,
    is_exempt: false,
    note: '',
  }
}

function openEditCell(emp: any, skill: any) {
  if (!props.auth_user.can_edit) return
  const cell = getCell(emp.id, skill.id)

  activeCell.value = {
    employeeId: emp.id,
    skillId: skill.id,
    employeeName: emp.name,
    skillName: skill.name,
    current: cell.current_level,
    target: cell.target_level,
    isExempt: Boolean(cell.is_exempt),
    note: cell.note || '',
    assessmentId: cell.id,
  }
}

function openEditCabinTask(emp: any, task: any, compName: string, dim: string) {
  if (!props.auth_user.can_edit) return

  activeCell.value = {
    employeeId: emp.id,
    skillId: task.skill_id,
    employeeName: emp.name,
    skillName: `${compName} (${dim})`,
    current: task.current_level,
    target: task.target_level,
    isExempt: Boolean(task.is_exempt),
    note: task.note || '',
    assessmentId: task.assessment_id,
  }
}

function closeEditCell() {
  activeCell.value = null
}

function setLevel(type: 'current' | 'target', level: number | 'X') {
  if (!activeCell.value) return
  if (level === 'X') {
    // Toggle: if already exempt, un-exempt it so user can set a real level
    if (activeCell.value.isExempt) {
      activeCell.value.isExempt = false
    } else {
      activeCell.value.isExempt = true
      activeCell.value.current = null
      activeCell.value.target = null
    }
  } else {
    activeCell.value.isExempt = false
    if (type === 'current') activeCell.value.current = level
    if (type === 'target') activeCell.value.target = level
  }
}

async function saveCell() {
  if (!activeCell.value) return
  saving.value = true

  const { employeeId, skillId, current, target, isExempt, note, assessmentId } = activeCell.value

  // Optimistic update
  if (!assessments.value[employeeId]) {
    assessments.value[employeeId] = {}
  }
  const oldVal = { ...assessments.value[employeeId][skillId] }

  assessments.value[employeeId][skillId] = {
    ...oldVal,
    current_level: isExempt ? null : current,
    target_level: isExempt ? null : target,
    is_exempt: isExempt,
    note,
  }

  // Recalculate local summaries
  recalculateEmployeeSummary(employeeId)
  recalculateSkillSummary(skillId)

  try {
    if (assessmentId) {
      await axios.patch(`/api/assessments/${assessmentId}`, {
        current_level: isExempt ? null : current,
        target_level: isExempt ? null : target,
        is_exempt: isExempt,
        note,
      })
    } else {
      await axios.post('/api/assessments/bulk', {
        assessments: [
          {
            employee_id: employeeId,
            skill_id: skillId,
            current_level: isExempt ? null : current,
            target_level: isExempt ? null : target,
            is_exempt: isExempt,
            note,
          },
        ],
      })
    }
    closeEditCell()
    if (viewMode.value === 'cabin_sheet') {
      fetchCabinSheet()
    }
  } catch (err) {
    assessments.value[employeeId][skillId] = oldVal
    recalculateEmployeeSummary(employeeId)
    recalculateSkillSummary(skillId)
    alert('Gagal menyimpan perubahan. Data dikembalikan.')
  } finally {
    saving.value = false
  }
}

function recalculateEmployeeSummary(empId: number) {
  const emp = employees.value.find((e) => e.id === empId)
  if (!emp) return

  const empCells: Cell[] = skills.value.map((s) => {
    const c = getCell(empId, s.id)
    return {
      current_level: c.current_level,
      target_level: c.target_level,
      is_exempt: Boolean(c.is_exempt),
    }
  })

  emp.summary = {
    count_capable: countCapable(empCells, capableThreshold.value),
    required_capable: requiredCapable(empCells, capableThreshold.value),
    gap: capabilityGap(empCells, capableThreshold.value),
    current_pct: Math.round(currentScorePercent(empCells) * 10) / 10,
    target_pct: Math.round(targetScorePercent(empCells) * 10) / 10,
  }
}

function recalculateSkillSummary(skillId: number) {
  const skillCells: Cell[] = employees.value.map((e) => {
    const c = getCell(e.id, skillId)
    return {
      current_level: c.current_level,
      target_level: c.target_level,
      is_exempt: Boolean(c.is_exempt),
    }
  })

  skillSummaries.value[skillId] = {
    count_capable_staff: countCapable(skillCells, capableThreshold.value),
    required_staff: requiredCapable(skillCells, capableThreshold.value),
    gap: capabilityGap(skillCells, capableThreshold.value),
    current_pct: Math.round(currentScorePercent(skillCells) * 10) / 10,
    target_pct: Math.round(targetScorePercent(skillCells) * 10) / 10,
  }
}

onMounted(() => {
  fetchMatrixData()
})

watch([selectedUnitId, selectedRole, selectedCategory, selectedSection, selectedDimension, selectedFleetType, onlyHasGap], () => {
  fetchMatrixData()
})

watch(selectedCabinEmployeeId, () => {
  if (viewMode.value === 'cabin_sheet') {
    fetchCabinSheet()
  }
})

watch(viewMode, (newMode) => {
  if (newMode === 'cabin_sheet') {
    fetchCabinSheet()
  }
})

let searchTimeout: any = null
function onSearchInput() {
  clearTimeout(searchTimeout)
  searchTimeout = setTimeout(() => {
    fetchMatrixData()
  }, 300)
}
</script>

<template>
  <AppLayout>
    <template #header>
      <div>
        <h1 class="text-lg font-bold text-[#1E3A5F] leading-tight">Skills Kompetensi Matrix</h1>
        <p class="text-xs text-gray-500">Mendukung Matriks Tim dan Lembar Kerja Cabin Production</p>
      </div>
    </template>

    <div class="space-y-4">
      <!-- Top Action Bar (Mode Switcher & Export) -->
      <div class="flex flex-wrap items-center justify-between gap-3 bg-white p-3 rounded-xl border border-gray-200 shadow-xs">
        <!-- View Mode Toggle -->
        <div class="bg-gray-100 p-1 rounded-lg flex items-center border border-gray-200 text-xs font-semibold">
          <button
            @click="viewMode = 'matrix'"
            :class="[
              'px-3.5 py-1.5 rounded-md transition flex items-center gap-1.5',
              viewMode === 'matrix' ? 'bg-[#1E3A5F] text-white shadow-xs' : 'text-gray-600 hover:text-gray-900'
            ]"
          >
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16" /></svg>
            <span>Matriks Tim</span>
          </button>
          <button
            @click="viewMode = 'cabin_sheet'"
            :class="[
              'px-3.5 py-1.5 rounded-md transition flex items-center gap-1.5',
              viewMode === 'cabin_sheet' ? 'bg-[#1E3A5F] text-white shadow-xs' : 'text-gray-600 hover:text-gray-900'
            ]"
          >
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
            <span>Lembar Kerja Cabin (Excel Style)</span>
          </button>
        </div>

        <a
          :href="`/api/export/matrix.xlsx?unit_id=${selectedUnitId}`"
          class="px-4 py-2 bg-[#1E3A5F] hover:bg-[#152D4A] text-white text-xs font-semibold rounded-lg shadow-xs transition flex items-center gap-2"
        >
          <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
          </svg>
          <span>Export Excel (.xlsx)</span>
        </a>
      </div>

      <!-- Filter Bar & Legend -->
      <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <!-- Left: Unit & Search -->
          <div class="flex flex-wrap items-center gap-3">
            <div>
              <label class="block text-[10px] uppercase font-bold text-gray-500 mb-0.5">Unit Kerja:</label>
              <select
                v-model="selectedUnitId"
                class="px-3 py-1.5 bg-gray-50 border border-gray-300 rounded-lg text-xs font-semibold text-gray-800 focus:ring-2 focus:ring-[#1E3A5F] outline-none"
              >
                <optgroup v-if="units.some(u => u.code.startsWith('JKTTNL'))" label="Crew Line Maintenance">
                  <option v-for="u in units.filter(u => u.code.startsWith('JKTTNL'))" :key="u.id" :value="u.id">
                    {{ u.code }} – {{ u.name }}
                  </option>
                </optgroup>
                <optgroup label="Unit / Departemen Lain">
                  <option v-for="u in units.filter(u => !u.code.startsWith('JKTTNL'))" :key="u.id" :value="u.id">
                    {{ u.code }} – {{ u.name }}
                  </option>
                </optgroup>
              </select>
            </div>

            <!-- Section filter (Seat, PSU, Galley, etc.) -->
            <div v-if="availableSections.length > 0">
              <label class="block text-[10px] uppercase font-bold text-gray-500 mb-0.5">Section Komponen:</label>
              <select
                v-model="selectedSection"
                class="px-3 py-1.5 bg-gray-50 border border-gray-300 rounded-lg text-xs font-semibold text-gray-800 focus:ring-2 focus:ring-[#1E3A5F] outline-none"
              >
                <option value="">Semua Section ({{ availableSections.length }})</option>
                <option v-for="sec in availableSections" :key="sec" :value="sec">
                  {{ sec }}
                </option>
              </select>
            </div>

            <!-- Fleet Type filter -->
            <div>
              <label class="block text-[10px] uppercase font-bold text-gray-500 mb-0.5">Fleet Type:</label>
              <select
                v-model="selectedFleetType"
                class="px-3 py-1.5 bg-gray-50 border border-gray-300 rounded-lg text-xs font-semibold text-gray-800 focus:ring-2 focus:ring-[#1E3A5F] outline-none"
              >
                <option v-for="ft in FLEET_TYPE_OPTIONS" :key="ft" :value="ft">
                  {{ ft }}
                </option>
              </select>
            </div>

            <div v-if="viewMode === 'matrix'">
              <label class="block text-[10px] uppercase font-bold text-gray-500 mb-0.5">Pencarian:</label>
              <input
                v-model="searchQuery"
                @input="onSearchInput"
                type="text"
                placeholder="Cari nama / NOPEG..."
                class="px-3 py-1.5 bg-gray-50 border border-gray-300 rounded-lg text-xs text-gray-800 placeholder-gray-400 focus:ring-2 focus:ring-[#1E3A5F] outline-none w-40"
              />
            </div>

            <div v-if="viewMode === 'matrix'" class="flex items-center pt-3.5">
              <label class="flex items-center gap-1.5 text-xs text-gray-700 cursor-pointer">
                <input
                  v-model="onlyHasGap"
                  type="checkbox"
                  class="rounded border-gray-300 text-[#1E3A5F] focus:ring-[#1E3A5F]"
                />
                <span class="font-medium">Hanya yang gap</span>
              </label>
            </div>
          </div>

          <!-- Right: Competency Legend -->
          <CompetencyLegend />
        </div>

        <!-- Task Dimension Tabs (PRD Item #2: Inspection, Replacement, Repair, Troubleshooting) -->
        <div v-if="viewMode === 'matrix' && availableDimensions.length > 0" class="pt-2 border-t border-gray-100 flex flex-wrap items-center gap-2">
          <span class="text-xs font-bold text-gray-600 mr-1">Dimensi Sub-Task:</span>
          <button
            @click="selectedDimension = ''"
            :class="[
              'px-3 py-1 rounded-md text-xs font-semibold transition',
              selectedDimension === '' ? 'bg-[#1E3A5F] text-white shadow-sm' : 'bg-gray-100 text-gray-700 hover:bg-gray-200'
            ]"
          >
            Semua Dimensi
          </button>
          <button
            v-for="dim in availableDimensions"
            :key="dim"
            :disabled="!isDimensionRelevant(dim)"
            @click="isDimensionRelevant(dim) && (selectedDimension = dim)"
            :title="!isDimensionRelevant(dim) ? 'Tidak tersedia pada section yang dipilih' : dim"
            :class="[
              'px-3 py-1 rounded-md text-xs font-semibold transition flex items-center gap-1',
              !isDimensionRelevant(dim)
                ? 'bg-gray-50 text-gray-300 border border-gray-200/70 cursor-not-allowed opacity-60'
                : selectedDimension === dim
                  ? 'bg-[#0284C7] text-white shadow-sm cursor-pointer'
                  : 'bg-gray-100 text-gray-700 hover:bg-gray-200 cursor-pointer'
            ]"
          >
            <span>{{ dim }}</span>
          </button>
        </div>
      </div>

      <!-- ============================================================== -->
      <!-- MODE 1: Standard Team Matrix (Pegawai x Skill)                  -->
      <!-- ============================================================== -->
      <div v-if="viewMode === 'matrix'" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden flex flex-col">
        <div class="overflow-x-auto overflow-y-auto max-h-[calc(100vh-270px)]">
          <table class="text-left border-collapse w-full">
            <thead class="sticky top-0 z-20 bg-gray-100 shadow-sm">
              <tr>
                <th class="sticky left-0 z-30 bg-gray-100 px-3 py-2 text-xs font-bold text-gray-700 border border-gray-300 min-w-[65px] text-center">
                  NOPEG
                </th>
                <th class="sticky left-[65px] z-30 bg-gray-100 px-3 py-2 text-xs font-bold text-gray-700 border border-gray-300 min-w-[160px]">
                  Nama Pegawai
                </th>
                <th class="sticky left-[225px] z-30 bg-gray-100 px-3 py-2 text-xs font-bold text-gray-700 border border-gray-300 min-w-[120px]">
                  Role
                </th>

                <!-- Skill Columns -->
                <th
                  v-for="s in skills"
                  :key="s.id"
                  class="p-2 border border-gray-300 text-center min-w-[42px] max-w-[48px] h-28 align-bottom bg-gray-50"
                  :title="`${s.code} - ${s.name}: ${s.description || ''}`"
                >
                  <div class="inline-block transform -rotate-90 origin-bottom-left translate-x-3.5 mb-1.5 text-[11px] font-semibold text-gray-800 whitespace-nowrap overflow-hidden text-ellipsis max-w-[100px]">
                    {{ s.name }}
                  </div>
                </th>

                <!-- Summary Columns on Right -->
                <th class="bg-blue-50 px-2.5 py-2 text-center text-xs font-bold text-[#1E3A5F] border border-gray-300 min-w-[65px]">Capable</th>
                <th class="bg-blue-50 px-2.5 py-2 text-center text-xs font-bold text-[#1E3A5F] border border-gray-300 min-w-[65px]">Required</th>
                <th class="bg-red-50 px-2.5 py-2 text-center text-xs font-bold text-red-700 border border-gray-300 min-w-[60px]">Gap</th>
                <th class="bg-green-50 px-2.5 py-2 text-center text-xs font-bold text-green-800 border border-gray-300 min-w-[70px]">Current %</th>
                <th class="bg-purple-50 px-2.5 py-2 text-center text-xs font-bold text-purple-800 border border-gray-300 min-w-[70px]">Target %</th>
              </tr>
            </thead>

            <tbody>
              <tr v-for="emp in employees" :key="emp.id" class="hover:bg-blue-50/30 transition-colors">
                <td class="sticky left-0 z-10 bg-white px-2 py-1.5 text-xs font-mono text-gray-600 border border-gray-200 text-center">{{ emp.nik }}</td>
                <td class="sticky left-[65px] z-10 bg-white px-3 py-1.5 text-xs font-medium text-gray-900 border border-gray-200 whitespace-nowrap">
                  <a
                    :href="`/employees/${emp.id}`"
                    class="text-[#1E3A5F] hover:text-blue-600 font-semibold hover:underline text-left flex items-center gap-1.5 group cursor-pointer"
                    title="Buka profil & matriks kompetensi crew ini"
                  >
                    <span>{{ emp.name }}</span>
                    <svg class="w-3.5 h-3.5 opacity-50 group-hover:opacity-100 text-blue-500 transition" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                    </svg>
                  </a>
                </td>
                <td class="sticky left-[225px] z-10 bg-white px-2 py-1.5 text-xs text-gray-500 border border-gray-200 whitespace-nowrap">{{ emp.job_role }}</td>

                <!-- Assessment Cells -->
                <td
                  v-for="s in skills"
                  :key="s.id"
                  @click="openEditCell(emp, s)"
                  :style="cellStyle(getCell(emp.id, s.id).current_level, getCell(emp.id, s.id).is_exempt)"
                  class="border border-gray-200 text-center font-bold text-xs cursor-pointer select-none transition-transform hover:scale-110 hover:z-20 hover:shadow-md p-1"
                  :title="`Klik untuk edit: ${emp.name} - ${s.name}`"
                >
                  {{ formatCell(getCell(emp.id, s.id).current_level, getCell(emp.id, s.id).target_level, getCell(emp.id, s.id).is_exempt) }}
                </td>

                <!-- Summary Right -->
                <td class="bg-blue-50/50 px-2 py-1.5 text-center text-xs font-semibold text-gray-800 border border-gray-200">{{ emp.summary?.count_capable ?? 0 }}</td>
                <td class="bg-blue-50/50 px-2 py-1.5 text-center text-xs font-semibold text-gray-800 border border-gray-200">{{ emp.summary?.required_capable ?? 0 }}</td>
                <td :class="['px-2 py-1.5 text-center text-xs font-bold border border-gray-200', (emp.summary?.gap ?? 0) > 0 ? 'bg-red-500 text-white' : 'bg-gray-50 text-gray-400']">
                  {{ emp.summary?.gap ?? 0 }}
                </td>
                <td class="bg-green-50/50 px-2 py-1.5 text-center text-xs font-semibold text-green-700 border border-gray-200">{{ emp.summary?.current_pct ?? 0 }}%</td>
                <td class="bg-purple-50/50 px-2 py-1.5 text-center text-xs font-semibold text-purple-700 border border-gray-200">{{ emp.summary?.target_pct ?? 0 }}%</td>
              </tr>
            </tbody>

            <!-- Bottom Summary -->
            <tfoot class="sticky bottom-0 z-20 bg-gray-100 font-bold border-t-2 border-gray-400 text-xs">
              <tr class="bg-gray-100">
                <td colspan="3" class="sticky left-0 z-30 bg-gray-100 px-3 py-1.5 text-gray-700 border border-gray-300">Capable Staff</td>
                <td v-for="s in skills" :key="s.id" class="p-1 text-center border border-gray-300 text-gray-800 text-[11px]">{{ skillSummaries[s.id]?.count_capable_staff ?? 0 }}</td>
                <td colspan="5" class="bg-gray-100 border border-gray-300"></td>
              </tr>
              <tr class="bg-gray-100">
                <td colspan="3" class="sticky left-0 z-30 bg-gray-100 px-3 py-1.5 text-gray-700 border border-gray-300">Required Staff</td>
                <td v-for="s in skills" :key="s.id" class="p-1 text-center border border-gray-300 text-gray-800 text-[11px]">{{ skillSummaries[s.id]?.required_staff ?? 0 }}</td>
                <td colspan="5" class="bg-gray-100 border border-gray-300"></td>
              </tr>
              <tr>
                <td colspan="3" class="sticky left-0 z-30 bg-gray-100 px-3 py-1.5 text-red-700 font-bold border border-gray-300">Capability Gap</td>
                <td v-for="s in skills" :key="s.id" :class="['p-1 text-center border border-gray-300 text-[11px] font-bold', (skillSummaries[s.id]?.gap ?? 0) > 0 ? 'bg-red-500 text-white' : 'text-gray-400']">
                  {{ skillSummaries[s.id]?.gap ?? 0 }}
                </td>
                <td colspan="5" class="bg-gray-100 border border-gray-300"></td>
              </tr>
              <tr class="bg-green-50">
                <td colspan="3" class="sticky left-0 z-30 bg-green-50 px-3 py-1.5 text-green-800 border border-gray-300">Current Skill %</td>
                <td v-for="s in skills" :key="s.id" class="p-1 text-center border border-gray-300 text-green-800 text-[10px]">{{ skillSummaries[s.id]?.current_pct ?? 0 }}%</td>
                <td colspan="5" class="bg-green-50 border border-gray-300"></td>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>

      <!-- ============================================================== -->
      <!-- MODE 2: Lembar Kerja Cabin Production (Excel Style per Pegawai)-->
      <!-- ============================================================== -->
      <div v-else class="space-y-4">
        <!-- Employee Selector & Profile Card -->
        <div class="bg-white p-5 rounded-xl border border-gray-200 shadow-sm flex flex-wrap items-center justify-between gap-4">
          <div class="flex items-center gap-4">
            <div>
              <label class="block text-xs font-bold text-gray-600 mb-1">Pilih Pegawai Cabin Production:</label>
              <select
                v-model="selectedCabinEmployeeId"
                class="px-4 py-2 bg-gray-50 border border-gray-300 rounded-lg text-sm font-semibold text-gray-800 focus:ring-2 focus:ring-[#1E3A5F] outline-none"
              >
                <option v-for="emp in employees" :key="emp.id" :value="emp.id">
                  {{ emp.name }} ({{ emp.nik }}) – {{ emp.job_role }}
                </option>
              </select>
            </div>

            <div v-if="cabinSheetData?.employee" class="border-l border-gray-200 pl-4 space-y-0.5 text-xs text-gray-600">
              <div><span class="font-bold text-gray-900">Position:</span> {{ cabinSheetData.employee.job_role }}</div>
              <div><span class="font-bold text-gray-900">Unit:</span> {{ cabinSheetData.employee.unit?.name }}</div>
              <div><span class="font-bold text-gray-900">Fleet Type:</span>
                <template v-if="cabinSheetData.employee.fleet_type">
                  <span v-for="ft in String(cabinSheetData.employee.fleet_type).split(',').map((s: string) => s.trim()).filter(Boolean)" :key="ft" class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-semibold bg-blue-50 text-[#1E3A5F] border border-blue-200 ml-1">{{ ft }}</span>
                </template>
                <span v-else class="text-gray-400 italic ml-1">Belum diatur</span>
              </div>
            </div>
          </div>

          <div class="text-right">
            <span class="inline-flex items-center gap-1.5 px-3 py-1 bg-blue-50 text-[#1E3A5F] border border-blue-200 rounded-full text-xs font-bold">
              <span>Verified by Manager</span>
            </span>
          </div>
        </div>

        <div v-if="loadingSheet" class="p-12 text-center text-gray-400">
          Memuat lembar kerja Cabin Production...
        </div>

        <!-- Technical Competency Sheet Table (Dynamic Sections & Sub-Tasks) -->
        <div v-else-if="cabinSheetData" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden flex flex-col">
          <div class="px-6 py-3.5 bg-gray-50 border-b border-gray-200 flex items-center justify-between">
            <h2 class="text-sm font-bold text-[#1E3A5F] uppercase tracking-wide">Technical Competency</h2>
            <span class="text-xs text-gray-500">Klik skor untuk mengedit nilai asesmen</span>
          </div>

          <div class="overflow-x-auto overflow-y-auto max-h-[calc(100vh-320px)]">
            <table class="w-full text-left border-collapse text-xs">
              <thead class="sticky top-0 z-20 bg-gray-100 shadow-sm border-b border-gray-300">
                <tr>
                  <th rowspan="2" class="px-4 py-2.5 font-bold text-gray-700 border border-gray-300 bg-gray-100 min-w-[120px]">
                    Section
                  </th>
                  <th rowspan="2" class="px-4 py-2.5 font-bold text-gray-700 border border-gray-300 bg-gray-100 min-w-[200px]">
                    Component
                  </th>
                  <!-- Sub-tasks with 2 columns each (Self Assessment & Manager Verified) -->
                  <th
                    v-for="dim in cabinDimensions"
                    :key="dim"
                    colspan="2"
                    class="px-2 py-1.5 text-center font-bold border border-gray-300 whitespace-nowrap"
                    :class="dimHeaderClasses[dim] || 'text-slate-900 bg-slate-100'"
                  >
                    {{ dim }}
                  </th>
                </tr>
                <tr class="bg-gray-50 text-[10px] uppercase font-semibold text-gray-600">
                  <template v-for="dim in cabinDimensions" :key="dim">
                    <th class="px-2 py-1 text-center border border-gray-300 min-w-[55px]">Self</th>
                    <th class="px-2 py-1 text-center border border-gray-300 min-w-[45px]">Mgr</th>
                  </template>
                </tr>
              </thead>

              <tbody class="divide-y divide-gray-200">
                <template v-for="sec in cabinSheetData.sections" :key="sec.name">
                  <!-- Section Group Header Row -->
                  <tr class="bg-gray-100/80 font-bold text-[#1E3A5F]">
                    <td :colspan="2 + cabinDimensions.length * 2" class="px-4 py-1.5 border border-gray-300 uppercase tracking-wider text-[11px] bg-gray-200/60">
                      {{ sec.name }} ({{ sec.components.length }} komponen)
                    </td>
                  </tr>

                  <!-- Component Rows -->
                  <tr v-for="comp in sec.components" :key="comp.component" class="hover:bg-blue-50/30 transition-colors">
                    <td class="px-4 py-2 text-gray-500 font-medium border border-gray-200">{{ sec.name }}</td>
                    <td class="px-4 py-2 font-semibold text-gray-900 border border-gray-200">{{ comp.component }}</td>

                    <!-- Sub-tasks -->
                    <template v-for="dim in cabinDimensions" :key="dim">
                      <!-- Self Assessment Score -->
                      <td
                        v-if="comp.tasks[dim]"
                        @click="openEditCabinTask(cabinSheetData.employee, comp.tasks[dim] || {}, comp.component, dim)"
                        :style="cellStyle(comp.tasks[dim]?.current_level, comp.tasks[dim]?.is_exempt)"
                        class="px-2 py-1.5 text-center font-bold border border-gray-200 cursor-pointer select-none hover:opacity-80"
                        :title="`Self Assessment ${comp.component} (${dim})`"
                      >
                        {{ formatCell(comp.tasks[dim]?.current_level, null, comp.tasks[dim]?.is_exempt) }}
                      </td>
                      <td v-else class="px-2 py-1.5 text-center text-gray-300 font-mono text-[10px] border border-gray-200 bg-gray-50/20">—</td>

                      <!-- Manager Rating / Verified Check -->
                      <td
                        v-if="comp.tasks[dim]"
                        class="px-2 py-1.5 text-center font-bold text-gray-700 border border-gray-200 bg-gray-50/50"
                        :title="comp.tasks[dim]?.note || 'Verified by Manager'"
                      >
                        <span v-if="comp.tasks[dim]?.note?.includes('Verified') || comp.tasks[dim]?.current_level >= 3" class="text-green-700 font-black">V</span>
                        <span v-else-if="comp.tasks[dim]?.target_level" class="text-gray-400 text-[10px]">L{{ comp.tasks[dim]?.target_level }}</span>
                        <span v-else class="text-gray-300">-</span>
                      </td>
                      <td v-else class="px-2 py-1.5 text-center text-gray-300 font-mono text-[10px] border border-gray-200 bg-gray-50/20">—</td>
                    </template>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>

          <!-- Knowledge Competency Table (AMM, CMM, IPC, etc.) -->
          <div class="p-6 bg-gray-50 border-t border-gray-300">
            <h3 class="text-sm font-bold text-[#1E3A5F] mb-3">Knowledge Competency & Manager Summary</h3>
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
              <!-- Knowledge Areas -->
              <div class="bg-white rounded-lg border border-gray-200 p-4 shadow-sm">
                <h4 class="text-xs font-bold text-gray-700 uppercase mb-2">Area Pengetahuan Manual & Regulasi</h4>
                <div class="space-y-2">
                  <div
                    v-for="k in cabinSheetData.knowledge"
                    :key="k.code"
                    class="flex items-center justify-between p-2 rounded bg-gray-50 border text-xs"
                  >
                    <div>
                      <span class="font-bold text-gray-900">{{ k.name }}</span>
                      <span class="text-gray-400 ml-2 font-mono">({{ k.code }})</span>
                    </div>
                    <div class="flex items-center gap-3">
                      <span class="px-2 py-0.5 rounded font-bold text-white" :style="{ backgroundColor: LEVEL_COLORS[k.current_level ?? 'X'].bg }">
                        Score: {{ k.current_level ?? '-' }}
                      </span>
                      <span class="text-green-700 font-bold">V</span>
                    </div>
                  </div>
                </div>
              </div>

              <!-- Manager Summary -->
              <div class="bg-white rounded-lg border border-gray-200 p-4 shadow-sm space-y-3 text-xs">
                <h4 class="text-xs font-bold text-gray-700 uppercase mb-2">Manager Summary</h4>
                <div class="bg-green-50 p-2.5 rounded border border-green-200">
                  <div class="font-bold text-green-800">Strengths (Kelebihan):</div>
                  <div class="text-gray-700 mt-0.5">Sangat kuat pada pengerjaan Section Seat & Galley (Replacement & Repair).</div>
                </div>
                <div class="bg-amber-50 p-2.5 rounded border border-amber-200">
                  <div class="font-bold text-amber-800">Development Areas (Area Pengembangan):</div>
                  <div class="text-gray-700 mt-0.5">Perlu peningkatan kapabilitas Troubleshooting pada sistem IFE & Avionic cabin.</div>
                </div>
                <div class="bg-blue-50 p-2.5 rounded border border-blue-200">
                  <div class="font-bold text-blue-800">Recommended Action (Tindakan Rekomendasi):</div>
                  <div class="text-gray-700 mt-0.5">Menugaskan OJT khusus A330 IFE Troubleshooting bersama teknisi Expert (L4).</div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Edit Cell Popover Modal -->
    <div
      v-if="activeCell"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
      @click.self="closeEditCell"
    >
      <div class="bg-white rounded-xl shadow-2xl border border-gray-200 max-w-sm w-full p-5 space-y-4">
        <div class="flex items-start justify-between border-b pb-3">
          <div>
            <h3 class="font-bold text-sm text-[#1E3A5F]">{{ activeCell.employeeName }}</h3>
            <p class="text-xs text-gray-500">{{ activeCell.skillName }}</p>
          </div>
          <button @click="closeEditCell" class="text-gray-400 hover:text-gray-600 text-lg leading-none">&times;</button>
        </div>

        <!-- Exempt Toggle -->
        <div class="flex items-center justify-between bg-gray-50 p-2.5 rounded-lg border border-gray-200">
          <span class="text-xs font-semibold text-gray-700">Dikecualikan (Exempt)</span>
          <button
            @click="setLevel('current', 'X')"
            :class="[
              'px-3 py-1 text-xs font-bold rounded-md transition',
              activeCell.isExempt ? 'bg-gray-500 text-white' : 'bg-gray-200 text-gray-700 hover:bg-gray-300'
            ]"
          >
            {{ activeCell.isExempt ? '✓ Exempt — Klik untuk Batalkan' : 'Set Exempt (X)' }}
          </button>
        </div>

        <div v-if="!activeCell.isExempt" class="space-y-3">
          <!-- Current / Self Assessment Level (0-4 per Cabin Matrix) -->
          <div>
            <label class="block text-xs font-semibold text-gray-600 mb-1.5">Self Assessment Level (0–4):</label>
            <div class="grid grid-cols-5 gap-1">
              <button
                v-for="lvl in [0, 1, 2, 3, 4]"
                :key="lvl"
                @click="setLevel('current', lvl)"
                :class="[
                  'py-2 text-xs font-bold rounded-lg border transition',
                  activeCell.current === lvl ? 'ring-2 ring-[#1E3A5F] shadow-sm text-white' : 'bg-gray-50 text-gray-700 hover:bg-gray-100'
                ]"
                :style="activeCell.current === lvl ? { backgroundColor: LEVEL_COLORS[lvl].bg } : {}"
              >
                L{{ lvl }}
              </button>
            </div>
            <p class="text-[10px] text-gray-400 mt-1">0=None, 1=Aware, 2=Basic, 3=Proficient, 4=Advanced</p>
          </div>

          <!-- Target / Manager Rating Level (1-4) -->
          <div>
            <label class="block text-xs font-semibold text-gray-600 mb-1.5">Target Level / Manager Rating (1–4):</label>
            <div class="grid grid-cols-4 gap-1.5">
              <button
                v-for="lvl in [1, 2, 3, 4]"
                :key="lvl"
                @click="setLevel('target', lvl)"
                :class="[
                  'py-2 text-xs font-bold rounded-lg border transition',
                  activeCell.target === lvl ? 'ring-2 ring-blue-500 shadow-sm text-white' : 'bg-gray-50 text-gray-700 hover:bg-gray-100'
                ]"
                :style="activeCell.target === lvl ? { backgroundColor: LEVEL_COLORS[lvl].bg } : {}"
              >
                Target {{ lvl }}
              </button>
            </div>
          </div>
        </div>

        <!-- Note Textarea -->
        <div>
          <label class="block text-xs font-semibold text-gray-600 mb-1">Catatan / Verifikasi Manager:</label>
          <textarea
            v-model="activeCell.note"
            rows="2"
            placeholder="Misal: Verified by Manager (V), catatan training..."
            class="w-full px-3 py-1.5 border border-gray-300 rounded-lg text-xs outline-none focus:ring-2 focus:ring-[#1E3A5F]"
          ></textarea>
        </div>

        <div class="flex items-center justify-end gap-2 pt-2 border-t">
          <button @click="closeEditCell" class="px-3 py-1.5 text-xs text-gray-600 hover:bg-gray-100 rounded-lg transition">Batal</button>
          <button
            @click="saveCell"
            :disabled="saving"
            class="px-4 py-1.5 bg-[#1E3A5F] hover:bg-[#152D4A] text-white text-xs font-semibold rounded-lg shadow-sm transition disabled:opacity-50"
          >
            {{ saving ? 'Menyimpan...' : 'Simpan Level' }}
          </button>
        </div>
      </div>
    </div>
    <!-- Crew Detail Modal (Tampilkan Nama Crew dan Nilai-Nilai Kompetensi) -->
    <div
      v-if="showCrewModal && selectedCrew"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-xs"
    >
      <div class="bg-white rounded-2xl shadow-2xl w-full max-w-4xl max-h-[92vh] flex flex-col overflow-hidden animate-in fade-in zoom-in-95 duration-150">
        <!-- Modal Header -->
        <div class="px-6 py-4 bg-gradient-to-r from-[#1E3A5F] to-[#152D4A] text-white flex items-center justify-between">
          <div class="flex items-center gap-3.5">
            <div class="w-11 h-11 rounded-xl bg-white/10 border border-white/20 flex items-center justify-center font-bold text-lg text-white shadow-inner">
              {{ selectedCrew.name.charAt(0) }}
            </div>
            <div>
              <div class="flex items-center gap-2">
                <h2 class="text-lg font-bold text-white tracking-tight">{{ selectedCrew.name }}</h2>
                <span class="font-mono text-xs bg-white/15 px-2 py-0.5 rounded text-blue-100">NOPEG: {{ selectedCrew.nik }}</span>
              </div>
              <p class="text-xs text-blue-200 mt-0.5 flex items-center gap-2">
                <span>{{ selectedCrew.job_role }}</span>
                <span>•</span>
                <span class="text-emerald-300 font-medium">Status: Aktif</span>
              </p>
            </div>
          </div>
          <button
            @click="closeCrewDetail"
            class="text-white/70 hover:text-white p-1.5 rounded-lg hover:bg-white/10 transition text-xl leading-none"
          >
            &times;
          </button>
        </div>

        <!-- Summary KPI Score Cards -->
        <div class="p-5 bg-gray-50 border-b border-gray-200 grid grid-cols-2 sm:grid-cols-5 gap-3 text-center">
          <div class="bg-white p-3 rounded-xl border border-gray-200 shadow-xs">
            <span class="block text-[10px] uppercase font-bold text-gray-500">Current Score</span>
            <span class="text-lg font-extrabold text-emerald-600">{{ selectedCrew.summary?.current_pct ?? 0 }}%</span>
          </div>
          <div class="bg-white p-3 rounded-xl border border-gray-200 shadow-xs">
            <span class="block text-[10px] uppercase font-bold text-gray-500">Target Score</span>
            <span class="text-lg font-extrabold text-[#1E3A5F]">{{ selectedCrew.summary?.target_pct ?? 0 }}%</span>
          </div>
          <div class="bg-white p-3 rounded-xl border border-gray-200 shadow-xs">
            <span class="block text-[10px] uppercase font-bold text-gray-500">Capable (L≥{{ capableThreshold }})</span>
            <span class="text-lg font-extrabold text-blue-700">{{ selectedCrew.summary?.count_capable ?? 0 }}</span>
          </div>
          <div class="bg-white p-3 rounded-xl border border-gray-200 shadow-xs">
            <span class="block text-[10px] uppercase font-bold text-gray-500">Required Target</span>
            <span class="text-lg font-extrabold text-gray-700">{{ selectedCrew.summary?.required_capable ?? 0 }}</span>
          </div>
          <div class="bg-white p-3 rounded-xl border border-gray-200 shadow-xs col-span-2 sm:col-span-1">
            <span class="block text-[10px] uppercase font-bold text-gray-500">Capability Gap</span>
            <span :class="['text-lg font-extrabold', (selectedCrew.summary?.gap ?? 0) > 0 ? 'text-red-600' : 'text-gray-400']">
              {{ selectedCrew.summary?.gap ?? 0 }}
            </span>
          </div>
        </div>

        <!-- Toolbar & Quick Action Buttons -->
        <div class="px-6 py-3 border-b border-gray-200 bg-white flex flex-wrap items-center justify-between gap-3">
          <!-- Filter Search & Status -->
          <div class="flex items-center gap-2 flex-1 min-w-[260px]">
            <input
              v-model="crewSkillFilter"
              placeholder="Cari kompetensi atau seksi..."
              class="w-full max-w-xs text-xs border border-gray-300 rounded-lg px-3 py-1.5 focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40"
            />
            <select
              v-model="crewStatusFilter"
              class="text-xs border border-gray-300 rounded-lg px-2.5 py-1.5 focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40"
            >
              <option value="">Semua Status</option>
              <option value="gap">Butuh Peningkatan (Ada Gap)</option>
              <option value="capable">Kompeten (L≥{{ capableThreshold }})</option>
              <option value="exempt">Dikecualikan (Exempt)</option>
            </select>
          </div>

          <!-- Action Links -->
          <div class="flex items-center gap-2">
            <button
              v-if="selectedUnitId === 4 || availableSections.length > 0"
              @click="viewCrewInCabinSheet(selectedCrew.id)"
              class="px-3 py-1.5 text-xs font-semibold bg-blue-50 text-[#1E3A5F] hover:bg-blue-100 border border-blue-200 rounded-lg transition flex items-center gap-1.5"
            >
              <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
              <span>Lembar Kerja Cabin (Excel)</span>
            </button>
            <a
              :href="`/employees/${selectedCrew.id}`"
              class="px-3 py-1.5 text-xs font-semibold bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg transition flex items-center gap-1"
            >
              <span>Halaman Profil Lengkap &rarr;</span>
            </a>
          </div>
        </div>

        <!-- Competencies Table -->
        <div class="flex-1 overflow-y-auto p-6">
          <div class="rounded-xl border border-gray-200 overflow-hidden shadow-xs">
            <table class="w-full text-left text-xs">
              <thead class="bg-gray-100 text-gray-700 font-semibold uppercase text-[10px] tracking-wider border-b border-gray-200 sticky top-0 z-10">
                <tr>
                  <th class="px-3 py-2.5">No</th>
                  <th class="px-3 py-2.5">Kode</th>
                  <th class="px-3 py-2.5">Nama Kompetensi</th>
                  <th class="px-3 py-2.5">Seksi / Kategori</th>
                  <th class="px-3 py-2.5">Dimensi</th>
                  <th class="px-3 py-2.5 text-center">Nilai Saat Ini (Current)</th>
                  <th class="px-3 py-2.5 text-center">Nilai Target</th>
                  <th class="px-3 py-2.5 text-center">Status / Gap</th>
                  <th class="px-3 py-2.5">Catatan</th>
                  <th v-if="props.auth_user.can_edit" class="px-3 py-2.5 text-center">Aksi</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100">
                <tr
                  v-for="(item, idx) in crewCompetenciesList"
                  :key="item.skill.id"
                  class="hover:bg-blue-50/40 transition"
                >
                  <td class="px-3 py-2 text-gray-400 font-mono">{{ idx + 1 }}</td>
                  <td class="px-3 py-2 font-mono font-bold text-gray-800 whitespace-nowrap">{{ item.skill.code }}</td>
                  <td class="px-3 py-2 font-medium text-gray-900 max-w-[240px] truncate" :title="item.skill.name">
                    {{ item.skill.name }}
                  </td>
                  <td class="px-3 py-2 text-gray-500 whitespace-nowrap">
                    {{ item.skill.section || item.skill.category || '—' }}
                  </td>
                  <td class="px-3 py-2 text-gray-600 whitespace-nowrap">
                    <span v-if="item.skill.task_dimension" class="px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 text-[10px] font-semibold">
                      {{ item.skill.task_dimension }}
                    </span>
                    <span v-else class="text-gray-400">—</span>
                  </td>
                  <!-- Nilai Saat Ini (Current) -->
                  <td class="px-3 py-2 text-center whitespace-nowrap">
                    <span
                      v-if="item.isExempt"
                      class="inline-block px-2 py-0.5 rounded text-[11px] font-bold text-white bg-[#9CA3AF]"
                    >
                      X (Exempt)
                    </span>
                    <span
                      v-else-if="item.current !== null && item.current !== undefined"
                      class="inline-block px-2.5 py-0.5 rounded text-[11px] font-bold text-white shadow-xs"
                      :style="{ backgroundColor: LEVEL_COLORS[item.current]?.bg || '#9CA3AF' }"
                    >
                      L{{ item.current }} – {{ LEVEL_COLORS[item.current]?.label || 'Level ' + item.current }}
                    </span>
                    <span v-else class="text-gray-300 font-mono">—</span>
                  </td>
                  <!-- Nilai Target -->
                  <td class="px-3 py-2 text-center whitespace-nowrap">
                    <span
                      v-if="item.target !== null && item.target !== undefined && !item.isExempt"
                      class="inline-block px-2 py-0.5 rounded text-[11px] font-bold bg-slate-100 text-slate-800 border border-slate-300"
                    >
                      L{{ item.target }}
                    </span>
                    <span v-else class="text-gray-300 font-mono">—</span>
                  </td>
                  <!-- Status / Gap -->
                  <td class="px-3 py-2 text-center whitespace-nowrap">
                    <span
                      v-if="item.isExempt"
                      class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-gray-100 text-gray-600"
                    >
                      Dikecualikan
                    </span>
                    <span
                      v-else-if="item.gap > 0"
                      class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-red-100 text-red-700 border border-red-200"
                    >
                      Gap -{{ item.gap }}
                    </span>
                    <span
                      v-else-if="item.isCapable"
                      class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200"
                    >
                      ✓ Kompeten
                    </span>
                    <span
                      v-else
                      class="px-2 py-0.5 rounded-full text-[10px] font-medium bg-gray-100 text-gray-500"
                    >
                      Sesuai Target
                    </span>
                  </td>
                  <!-- Catatan -->
                  <td class="px-3 py-2 text-gray-500 text-[11px] max-w-[150px] truncate" :title="item.note">
                    {{ item.note || '—' }}
                  </td>
                  <!-- Aksi Edit Nilai Langsung -->
                  <td v-if="props.auth_user.can_edit" class="px-3 py-2 text-center">
                    <button
                      @click="openEditCell(selectedCrew, item.skill)"
                      class="px-2 py-1 text-[11px] font-semibold bg-blue-50 text-blue-700 hover:bg-blue-100 rounded transition"
                      title="Ubah nilai kompetensi ini"
                    >
                      Edit
                    </button>
                  </td>
                </tr>
                <tr v-if="crewCompetenciesList.length === 0">
                  <td :colspan="props.auth_user.can_edit ? 10 : 9" class="p-8 text-center text-gray-400">
                    Tidak ada kompetensi yang sesuai filter.
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Modal Footer -->
        <div class="px-6 py-3 bg-gray-50 border-t border-gray-200 flex justify-between items-center text-xs text-gray-500">
          <div>
            Total <span class="font-bold text-gray-800">{{ crewCompetenciesList.length }}</span> kompetensi terdaftar untuk crew ini
          </div>
          <button
            @click="closeCrewDetail"
            class="px-4 py-2 bg-[#1E3A5F] hover:bg-[#152D4A] text-white font-semibold rounded-lg transition"
          >
            Tutup
          </button>
        </div>
      </div>
    </div>
  </AppLayout>
</template>
