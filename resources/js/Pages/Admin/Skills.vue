<script setup lang="ts">
import AppLayout from '@/Components/AppLayout.vue'
import Pagination from '@/Components/Pagination.vue'
import { router, usePage } from '@inertiajs/vue3'
import { ref, computed, watch, onBeforeUnmount } from 'vue'
import axios from 'axios'

interface UnitOption {
  id: number
  code: string
  name: string
}

interface SkillItem {
  id: number
  code: string
  name: string
  description?: string | null
  category?: string | null
  section?: string | null
  task_dimension?: string | null
  unit_id: number | null
  sort_order: number
  is_active: boolean
  unit?: { id: number; code: string; name: string } | null
}

interface PaginatedData<T> {
  data: T[]
  current_page: number
  last_page: number
  per_page: number
  total: number
  from?: number | null
  to?: number | null
  links: { url: string | null; label: string; active: boolean }[]
}

interface DimensionSummary {
  name: string
  skills_count: number
}

const props = defineProps<{
  skills: PaginatedData<SkillItem>
  units: UnitOption[]
  categories: string[]
  dimensions: string[]
  filters: { unit_id?: number; category?: string; search?: string }
}>()

const page = usePage()
const isManager = computed(() => (page.props as any)?.auth?.user?.role === 'manager')

const search = ref(props.filters.search ?? '')
const selectedCategory = ref(props.filters.category ?? '')

const showModal = ref(false)
const saving = ref(false)
const togglingId = ref<number | null>(null)
const deletingId = ref<number | null>(null)
const errorMsg = ref('')

const form = ref({
  id: null as number | null,
  code: '',
  name: '',
  description: '',
  category: '',
  section: '',
  task_dimension: '',
  unit_id: (props.units[0]?.id ?? null) as number | null,
  sort_order: 0,
  is_active: true,
})

let searchTimer: ReturnType<typeof setTimeout> | null = null

function applyFilter() {
  if (searchTimer) {
    clearTimeout(searchTimer)
    searchTimer = null
  }
  router.get(
    '/admin/skills',
    {
      search: search.value || undefined,
      category: selectedCategory.value || undefined,
    },
    { preserveState: true, replace: true }
  )
}

watch(search, () => {
  if (searchTimer) clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    applyFilter()
  }, 250)
})

onBeforeUnmount(() => {
  if (searchTimer) clearTimeout(searchTimer)
})

function resetFilter() {
  search.value = ''
  selectedCategory.value = ''
  applyFilter()
}

function openCreate() {
  form.value = {
    id: null,
    code: '',
    name: '',
    description: '',
    category: '',
    section: '',
    task_dimension: '',
    unit_id: props.units[0]?.id ?? null,
    sort_order: 0,
    is_active: true,
  }
  errorMsg.value = ''
  showModal.value = true
}

function openEdit(skill: SkillItem) {
  form.value = {
    id: skill.id,
    code: skill.code,
    name: skill.name,
    description: skill.description || '',
    category: skill.category || '',
    section: skill.section || '',
    task_dimension: skill.task_dimension || '',
    unit_id: skill.unit_id,
    sort_order: skill.sort_order,
    is_active: Boolean(skill.is_active),
  }
  errorMsg.value = ''
  showModal.value = true
}

function closeModal() {
  showModal.value = false
}

async function save() {
  saving.value = true
  errorMsg.value = ''
  try {
    const payload = {
      code: form.value.code,
      name: form.value.name,
      description: form.value.description || null,
      category: form.value.category || null,
      section: form.value.section || null,
      task_dimension: form.value.task_dimension || null,
      unit_id: form.value.unit_id,
      sort_order: form.value.sort_order,
      is_active: form.value.is_active,
    }

    if (form.value.id) {
      await axios.patch(`/api/skills/${form.value.id}`, payload)
    } else {
      await axios.post('/api/skills', payload)
    }
    closeModal()
    router.reload()
  } catch (e: any) {
    errorMsg.value = e?.response?.data?.message ?? 'Gagal menyimpan data skill.'
  } finally {
    saving.value = false
  }
}

async function toggleActive(skill: SkillItem) {
  const newActive = !skill.is_active
  togglingId.value = skill.id
  try {
    await axios.patch(`/api/skills/${skill.id}`, { is_active: newActive })
    skill.is_active = newActive
  } catch (e: any) {
    alert(e?.response?.data?.message ?? 'Gagal mengubah status aktif skill.')
  } finally {
    togglingId.value = null
  }
}

async function deleteSkill(skill: SkillItem) {
  if (!confirm(`Hapus permanen skill "${skill.name}" (${skill.code})? Data penilaian kompetensi terkait skill ini akan dihapus.`)) {
    return
  }
  deletingId.value = skill.id
  try {
    await axios.delete(`/api/skills/${skill.id}`)
    router.reload()
  } catch (e: any) {
    alert(e?.response?.data?.message ?? 'Gagal menghapus skill.')
  } finally {
    deletingId.value = null
  }
}

// --- Pengaturan Dimensi Tugas ---
const showDimModal = ref(false)
const dimList = ref<DimensionSummary[]>([])
const dimLoading = ref(false)
const dimSaving = ref(false)
const dimError = ref('')
const newDimensionName = ref('')
const editingDimOldName = ref<string | null>(null)
const editingDimNewName = ref('')

async function fetchDimensions() {
  dimLoading.value = true
  dimError.value = ''
  try {
    const res = await axios.get('/api/task-dimensions')
    dimList.value = res.data.dimensions || []
  } catch (e: any) {
    dimError.value = e?.response?.data?.message ?? 'Gagal memuat daftar dimensi tugas.'
  } finally {
    dimLoading.value = false
  }
}

function openDimensionModal() {
  showDimModal.value = true
  newDimensionName.value = ''
  editingDimOldName.value = null
  editingDimNewName.value = ''
  fetchDimensions()
}

function closeDimensionModal() {
  showDimModal.value = false
  editingDimOldName.value = null
  editingDimNewName.value = ''
  dimError.value = ''
}

function syncDimensionsToPage(dimensions: DimensionSummary[]) {
  dimList.value = dimensions
  router.reload({ only: ['skills', 'dimensions'] })
}

async function addDimension() {
  const name = newDimensionName.value.trim()
  if (!name) {
    dimError.value = 'Masukkan nama dimensi tugas terlebih dahulu.'
    return
  }
  dimSaving.value = true
  dimError.value = ''
  try {
    const res = await axios.post('/api/task-dimensions', { name })
    newDimensionName.value = ''
    syncDimensionsToPage(res.data.dimensions || [])
  } catch (e: any) {
    dimError.value = e?.response?.data?.message ?? 'Gagal menambahkan dimensi tugas.'
  } finally {
    dimSaving.value = false
  }
}

function startRenameDimension(name: string) {
  editingDimOldName.value = name
  editingDimNewName.value = name
  dimError.value = ''
}

function cancelRenameDimension() {
  editingDimOldName.value = null
  editingDimNewName.value = ''
}

async function saveRenameDimension() {
  if (!editingDimOldName.value) return
  const newName = editingDimNewName.value.trim()
  if (!newName) {
    dimError.value = 'Nama dimensi tugas tidak boleh kosong.'
    return
  }
  if (newName === editingDimOldName.value) {
    cancelRenameDimension()
    return
  }
  dimSaving.value = true
  dimError.value = ''
  try {
    const res = await axios.patch('/api/task-dimensions/rename', {
      old_name: editingDimOldName.value,
      new_name: newName,
    })
    cancelRenameDimension()
    syncDimensionsToPage(res.data.dimensions || [])
  } catch (e: any) {
    dimError.value = e?.response?.data?.message ?? 'Gagal mengubah nama dimensi tugas.'
  } finally {
    dimSaving.value = false
  }
}

async function moveDimension(index: number, direction: -1 | 1) {
  const target = index + direction
  if (target < 0 || target >= dimList.value.length) return
  const updated = [...dimList.value]
  const [moved] = updated.splice(index, 1)
  updated.splice(target, 0, moved)
  dimList.value = updated

  dimSaving.value = true
  dimError.value = ''
  try {
    const res = await axios.put('/api/task-dimensions/reorder', {
      dimensions: updated.map((d) => d.name),
    })
    syncDimensionsToPage(res.data.dimensions || [])
  } catch (e: any) {
    dimError.value = e?.response?.data?.message ?? 'Gagal menyimpan urutan dimensi tugas.'
    fetchDimensions()
  } finally {
    dimSaving.value = false
  }
}

async function deleteDimension(dim: DimensionSummary) {
  const msg = dim.skills_count > 0
    ? `Hapus dimensi "${dim.name}"? ${dim.skills_count} skill yang menggunakan dimensi ini akan dikosongkan dimensi tugasnya.`
    : `Hapus dimensi "${dim.name}"?`
  if (!confirm(msg)) return

  dimSaving.value = true
  dimError.value = ''
  try {
    const res = await axios.delete('/api/task-dimensions', {
      data: { name: dim.name },
    })
    syncDimensionsToPage(res.data.dimensions || [])
  } catch (e: any) {
    dimError.value = e?.response?.data?.message ?? 'Gagal menghapus dimensi tugas.'
  } finally {
    dimSaving.value = false
  }
}
</script>

<template>
  <AppLayout title="Manajemen Skill">
    <div class="p-6 space-y-4">
      <!-- Header -->
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h1 class="text-xl font-bold text-[#1E3A5F]">Manajemen Skill & Kompetensi</h1>
          <p class="text-sm text-gray-500 mt-0.5">Kelola daftar kompetensi teknis, seksi kabin, dan dimensi tugas</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 self-start sm:self-auto">
          <button
            v-if="!isManager"
            @click="openDimensionModal"
            class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-white text-[#1E3A5F] border border-[#1E3A5F]/30 text-sm font-semibold rounded-lg hover:bg-slate-50 transition"
          >
            <span>Atur Dimensi Tugas</span>
          </button>
          <button
            @click="openCreate"
            class="inline-flex items-center gap-1.5 px-4 py-2 bg-[#1E3A5F] text-white text-sm font-semibold rounded-lg hover:bg-[#162d4a] transition"
          >
            <span>+ Tambah Skill</span>
          </button>
        </div>
      </div>

      <!-- Filters -->
      <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 flex flex-wrap gap-3 items-center">
        <div class="flex-1 min-w-[200px]">
          <input
            v-model="search"
            @keyup.enter="applyFilter"
            placeholder="Cari Kode atau Nama Skill..."
            class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40"
          />
        </div>
        <div class="w-56">
          <select
            v-model="selectedCategory"
            @change="applyFilter"
            class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40"
          >
            <option value="">Semua Kategori</option>
            <option v-for="cat in categories" :key="cat" :value="cat">{{ cat }}</option>
          </select>
        </div>
        <button
          @click="applyFilter"
          class="px-3.5 py-2 text-sm bg-gray-100 hover:bg-gray-200 text-gray-700 font-medium rounded-lg transition"
        >
          Filter
        </button>
        <button
          v-if="search || selectedCategory"
          @click="resetFilter"
          class="px-3 py-2 text-sm text-gray-500 hover:text-gray-800 transition"
        >
          Reset
        </button>
      </div>

      <!-- Table -->
      <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <table class="w-full text-sm">
          <thead class="bg-gray-50 text-xs font-semibold text-gray-600 uppercase tracking-wide">
            <tr>
              <th class="px-4 py-3 text-left">Kode</th>
              <th class="px-4 py-3 text-left">Nama Kompetensi</th>
              <th class="px-4 py-3 text-left">Seksi / Kategori</th>
              <th class="px-4 py-3 text-left">Dimensi Tugas</th>
              <th class="px-4 py-3 text-left">Unit</th>
              <th class="px-4 py-3 text-center">Status</th>
              <th v-if="!isManager" class="px-4 py-3 text-center">Aksi Status</th>
              <th v-if="!isManager" class="px-4 py-3 text-center">Tindakan</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr
              v-for="sk in skills.data"
              :key="sk.id"
              :class="['hover:bg-gray-50 transition', !sk.is_active ? 'bg-gray-50/70 text-gray-400' : '']"
            >
              <td class="px-4 py-3 font-mono font-bold text-gray-700 whitespace-nowrap">{{ sk.code }}</td>
              <td class="px-4 py-3 font-medium text-gray-900">
                <span>{{ sk.name }}</span>
              </td>
              <td class="px-4 py-3 text-gray-600 text-xs">
                {{ sk.section || sk.category || '—' }}
              </td>
              <td class="px-4 py-3 text-gray-600 text-xs">
                <span
                  v-if="sk.task_dimension"
                  class="inline-block bg-blue-50 text-blue-700 px-2 py-0.5 rounded font-medium"
                >
                  {{ sk.task_dimension }}
                </span>
                <span v-else class="text-gray-400">—</span>
              </td>
              <td class="px-4 py-3 text-gray-600">
                <span class="inline-block bg-slate-100 text-slate-700 px-2 py-0.5 rounded text-xs font-medium">
                  {{ sk.unit?.code ?? '—' }}
                </span>
              </td>
              <td class="px-4 py-3 text-center">
                <span
                  :class="[
                    'inline-block px-2.5 py-0.5 rounded-full text-xs font-semibold',
                    sk.is_active
                      ? 'bg-emerald-100 text-emerald-800'
                      : 'bg-gray-200 text-gray-700'
                  ]"
                >
                  {{ sk.is_active ? 'Aktif' : 'Nonaktif' }}
                </span>
              </td>
              <td v-if="!isManager" class="px-4 py-3 text-center">
                <button
                  @click="toggleActive(sk)"
                  :disabled="togglingId === sk.id"
                  :class="[
                    'px-2.5 py-1 text-xs font-semibold rounded-lg transition disabled:opacity-50',
                    sk.is_active
                      ? 'bg-amber-50 text-amber-700 border border-amber-200 hover:bg-amber-100'
                      : 'bg-emerald-600 text-white hover:bg-emerald-700'
                  ]"
                >
                  <span v-if="togglingId === sk.id">...</span>
                  <span v-else-if="sk.is_active">Nonaktifkan</span>
                  <span v-else>Aktifkan</span>
                </button>
              </td>
              <td v-if="!isManager" class="px-4 py-3 text-center">
                <div class="flex items-center justify-center gap-2">
                  <button
                    @click="openEdit(sk)"
                    class="px-2.5 py-1 text-xs bg-blue-50 text-blue-700 rounded-md hover:bg-blue-100 transition font-medium"
                  >
                    Edit
                  </button>
                  <button
                    @click="deleteSkill(sk)"
                    :disabled="deletingId === sk.id"
                    class="px-2.5 py-1 text-xs bg-red-50 text-red-600 rounded-md hover:bg-red-100 transition font-medium disabled:opacity-50"
                  >
                    Hapus
                  </button>
                </div>
              </td>
            </tr>
            <tr v-if="skills.data.length === 0">
              <td :colspan="isManager ? 6 : 8" class="px-4 py-8 text-center text-gray-400">
                Tidak ada data kompetensi yang sesuai.
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Pagination -->
      <Pagination
        :links="skills.links"
        :from="skills.from"
        :to="skills.to"
        :total="skills.total"
        item-name="skill"
      />
    </div>

    <!-- Modal Form Tambah / Edit Skill -->
    <Teleport to="body">
      <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto">
          <div class="flex items-center justify-between p-5 border-b border-gray-100 sticky top-0 bg-white z-10">
            <h2 class="font-bold text-[#1E3A5F]">
              {{ form.id ? 'Edit Skill / Kompetensi' : 'Tambah Skill / Kompetensi' }}
            </h2>
            <button @click="closeModal" class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
          </div>
          <form @submit.prevent="save" class="p-5 space-y-4">
            <div v-if="errorMsg" class="p-3 bg-red-50 text-red-700 text-sm rounded-lg">{{ errorMsg }}</div>

            <div class="grid grid-cols-2 gap-3">
              <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Kode Skill <span class="text-red-500">*</span></label>
                <input
                  v-model="form.code"
                  required
                  maxlength="50"
                  placeholder="Contoh: CP-COCKPIT-01-INSP"
                  class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40"
                />
              </div>
              <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Unit Organisasi</label>
                <select
                  v-model="form.unit_id"
                  class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40"
                >
                  <option :value="null">— Tidak Terikat Unit —</option>
                  <option v-for="u in units" :key="u.id" :value="u.id">{{ u.code }} – {{ u.name }}</option>
                </select>
              </div>
            </div>

            <div>
              <label class="block text-xs font-semibold text-gray-600 mb-1">Nama Kompetensi <span class="text-red-500">*</span></label>
              <input
                v-model="form.name"
                required
                maxlength="255"
                placeholder="Nama item pekerjaan atau kompetensi"
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40"
              />
            </div>

            <div class="grid grid-cols-3 gap-3">
              <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Kategori</label>
                <input
                  v-model="form.category"
                  placeholder="General / Technical"
                  class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40"
                />
              </div>
              <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Seksi Kabin</label>
                <input
                  v-model="form.section"
                  placeholder="Contoh: Cockpit"
                  class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40"
                />
              </div>
              <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Dimensi Tugas</label>
                <select
                  v-model="form.task_dimension"
                  class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40"
                >
                  <option value="">— Tidak Ada —</option>
                  <option v-for="dim in dimensions" :key="dim" :value="dim">{{ dim }}</option>
                </select>
              </div>
            </div>

            <div>
              <label class="block text-xs font-semibold text-gray-600 mb-1">Deskripsi / Scope</label>
              <textarea
                v-model="form.description"
                rows="2"
                placeholder="Deskripsi ruang lingkup kompetensi..."
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40"
              ></textarea>
            </div>

            <div class="grid grid-cols-2 gap-3 items-center">
              <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Nomor Urut Tampilan</label>
                <input
                  type="number"
                  v-model.number="form.sort_order"
                  min="0"
                  class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40"
                />
              </div>
              <div class="flex items-center gap-2 pt-5">
                <input
                  type="checkbox"
                  id="is_active_cb"
                  v-model="form.is_active"
                  class="rounded text-[#1E3A5F] focus:ring-[#1E3A5F] h-4 w-4"
                />
                <label for="is_active_cb" class="text-sm font-medium text-gray-700">Kompetensi Aktif</label>
              </div>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t border-gray-100">
              <button
                type="button"
                @click="closeModal"
                class="px-4 py-2 text-sm text-gray-600 border border-gray-300 rounded-lg hover:bg-gray-50 transition"
              >
                Batal
              </button>
              <button
                type="submit"
                :disabled="saving"
                class="px-4 py-2 text-sm font-semibold bg-[#1E3A5F] text-white rounded-lg hover:bg-[#162d4a] transition disabled:opacity-60"
              >
                {{ saving ? 'Menyimpan…' : 'Simpan Skill' }}
              </button>
            </div>
          </form>
        </div>
      </div>
    </Teleport>

    <!-- Modal Pengaturan Dimensi Tugas -->
    <Teleport to="body">
      <div v-if="showDimModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-xl max-h-[90vh] flex flex-col overflow-hidden">
          <div class="flex items-center justify-between p-5 border-b border-gray-100 bg-white">
            <div>
              <h2 class="font-bold text-[#1E3A5F]">Atur Dimensi Tugas</h2>
              <p class="text-xs text-gray-500 mt-0.5">
                Tambah, ubah nama, atur urutan, atau hapus dimensi tugas yang digunakan pada skill dan lembar kerja.
              </p>
            </div>
            <button @click="closeDimensionModal" class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
          </div>

          <div class="p-5 space-y-4 overflow-y-auto flex-1">
            <div v-if="dimError" class="p-3 bg-red-50 text-red-700 text-sm rounded-lg">{{ dimError }}</div>

            <!-- Tambah Dimensi Baru -->
            <form @submit.prevent="addDimension" class="flex gap-2">
              <input
                v-model="newDimensionName"
                maxlength="50"
                placeholder="Nama dimensi tugas baru (cth: Servicing)..."
                class="flex-1 border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40"
              />
              <button
                type="submit"
                :disabled="dimSaving"
                class="px-4 py-2 bg-[#1E3A5F] text-white text-sm font-semibold rounded-lg hover:bg-[#162d4a] transition disabled:opacity-50"
              >
                + Tambah
              </button>
            </form>

            <!-- Daftar Dimensi -->
            <div v-if="dimLoading" class="py-8 text-center text-sm text-gray-400">
              Memuat daftar dimensi tugas...
            </div>
            <div v-else-if="dimList.length === 0" class="py-8 text-center text-sm text-gray-400 border border-dashed border-gray-200 rounded-xl">
              Belum ada dimensi tugas.
            </div>
            <div v-else class="divide-y divide-gray-100 border border-gray-200 rounded-xl overflow-hidden">
              <div
                v-for="(dim, idx) in dimList"
                :key="dim.name"
                class="flex items-center justify-between gap-2 px-3.5 py-2.5 bg-white hover:bg-gray-50/80 transition"
              >
                <div class="flex items-center gap-2.5 min-w-0 flex-1">
                  <span class="text-xs font-mono text-gray-400 w-5 text-right shrink-0">{{ idx + 1 }}.</span>
                  <template v-if="editingDimOldName === dim.name">
                    <input
                      v-model="editingDimNewName"
                      maxlength="50"
                      @keyup.enter="saveRenameDimension"
                      @keyup.escape="cancelRenameDimension"
                      class="flex-1 min-w-0 border border-blue-300 rounded-md px-2.5 py-1 text-sm focus:outline-none focus:ring-2 focus:ring-blue-400"
                    />
                  </template>
                  <template v-else>
                    <span class="text-sm font-medium text-gray-800 truncate">{{ dim.name }}</span>
                    <span class="inline-block bg-slate-100 text-slate-600 text-[11px] font-medium px-2 py-0.5 rounded-full shrink-0">
                      {{ dim.skills_count }} skill
                    </span>
                  </template>
                </div>

                <div class="flex items-center gap-1 shrink-0">
                  <template v-if="editingDimOldName === dim.name">
                    <button
                      type="button"
                      @click="saveRenameDimension"
                      :disabled="dimSaving"
                      class="px-2.5 py-1 text-xs font-semibold bg-emerald-600 text-white rounded-md hover:bg-emerald-700 transition disabled:opacity-50"
                    >
                      Simpan
                    </button>
                    <button
                      type="button"
                      @click="cancelRenameDimension"
                      class="px-2 py-1 text-xs text-gray-600 border border-gray-300 rounded-md hover:bg-gray-50 transition"
                    >
                      Batal
                    </button>
                  </template>
                  <template v-else>
                    <button
                      type="button"
                      @click="moveDimension(idx, -1)"
                      :disabled="dimSaving || idx === 0"
                      title="Naikkan urutan"
                      class="px-2 py-1 text-xs bg-gray-100 text-gray-600 rounded-md hover:bg-gray-200 transition disabled:opacity-30"
                    >
                      ↑
                    </button>
                    <button
                      type="button"
                      @click="moveDimension(idx, 1)"
                      :disabled="dimSaving || idx === dimList.length - 1"
                      title="Turunkan urutan"
                      class="px-2 py-1 text-xs bg-gray-100 text-gray-600 rounded-md hover:bg-gray-200 transition disabled:opacity-30"
                    >
                      ↓
                    </button>
                    <button
                      type="button"
                      @click="startRenameDimension(dim.name)"
                      :disabled="dimSaving"
                      class="px-2.5 py-1 text-xs bg-blue-50 text-blue-700 rounded-md hover:bg-blue-100 transition font-medium disabled:opacity-50"
                    >
                      Ubah
                    </button>
                    <button
                      type="button"
                      @click="deleteDimension(dim)"
                      :disabled="dimSaving"
                      class="px-2.5 py-1 text-xs bg-red-50 text-red-600 rounded-md hover:bg-red-100 transition font-medium disabled:opacity-50"
                    >
                      Hapus
                    </button>
                  </template>
                </div>
              </div>
            </div>
          </div>

          <div class="flex justify-end p-4 border-t border-gray-100 bg-gray-50">
            <button
              type="button"
              @click="closeDimensionModal"
              class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 transition"
            >
              Tutup
            </button>
          </div>
        </div>
      </div>
    </Teleport>
  </AppLayout>
</template>

