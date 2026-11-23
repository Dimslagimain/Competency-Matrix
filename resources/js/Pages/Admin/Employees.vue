<script setup lang="ts">
import AppLayout from '@/Components/AppLayout.vue'
import { router } from '@inertiajs/vue3'
import { ref } from 'vue'
import axios from 'axios'

interface UnitOption {
  id: number
  code: string
  name: string
}

interface EmployeeItem {
  id: number
  nik: string
  name: string
  job_role: string
  unit_id: number
  status: 'active' | 'inactive'
  unit?: { id: number; code: string; name: string } | null
}

interface PaginatedData<T> {
  data: T[]
  current_page: number
  last_page: number
  per_page: number
  total: number
  links: { url: string | null; label: string; active: boolean }[]
}

const props = defineProps<{
  employees: PaginatedData<EmployeeItem>
  units: UnitOption[]
  filters: { unit_id?: number; status?: string; search?: string }
}>()

const search = ref(props.filters.search ?? '')
const selectedUnit = ref(props.filters.unit_id ? String(props.filters.unit_id) : '')
const selectedStatus = ref(props.filters.status ?? '')

const showModal = ref(false)
const saving = ref(false)
const togglingId = ref<number | null>(null)
const deletingId = ref<number | null>(null)
const errorMsg = ref('')

const form = ref({
  id: null as number | null,
  nik: '',
  name: '',
  job_role: '',
  unit_id: (props.units[0]?.id ?? 1) as number,
  status: 'active' as 'active' | 'inactive',
})

function applyFilter() {
  router.get(
    '/admin/employees',
    {
      search: search.value || undefined,
      unit_id: selectedUnit.value || undefined,
      status: selectedStatus.value || undefined,
    },
    { preserveState: true, replace: true }
  )
}

function resetFilter() {
  search.value = ''
  selectedUnit.value = ''
  selectedStatus.value = ''
  applyFilter()
}

function openCreate() {
  form.value = {
    id: null,
    nik: '',
    name: '',
    job_role: '',
    unit_id: props.units[0]?.id ?? 1,
    status: 'active',
  }
  errorMsg.value = ''
  showModal.value = true
}

function openEdit(emp: EmployeeItem) {
  form.value = {
    id: emp.id,
    nik: emp.nik,
    name: emp.name,
    job_role: emp.job_role,
    unit_id: emp.unit_id,
    status: emp.status,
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
    if (form.value.id) {
      await axios.patch(`/api/employees/${form.value.id}`, {
        nik: form.value.nik,
        name: form.value.name,
        job_role: form.value.job_role,
        unit_id: form.value.unit_id,
        status: form.value.status,
      })
    } else {
      await axios.post('/api/employees', {
        nik: form.value.nik,
        name: form.value.name,
        job_role: form.value.job_role,
        unit_id: form.value.unit_id,
        status: form.value.status,
      })
    }
    closeModal()
    router.reload()
  } catch (e: any) {
    errorMsg.value = e?.response?.data?.message ?? 'Gagal menyimpan data pegawai.'
  } finally {
    saving.value = false
  }
}

async function toggleStatus(emp: EmployeeItem) {
  const newStatus = emp.status === 'active' ? 'inactive' : 'active'
  const actionLabel = newStatus === 'active' ? 'mengaktifkan kembali' : 'menonaktifkan'
  if (!confirm(`Apakah Anda yakin ingin ${actionLabel} pegawai "${emp.name}" (${emp.nik})?`)) {
    return
  }

  togglingId.value = emp.id
  try {
    await axios.patch(`/api/employees/${emp.id}`, { status: newStatus })
    emp.status = newStatus
  } catch (e: any) {
    alert(e?.response?.data?.message ?? 'Gagal memperbarui status pegawai.')
  } finally {
    togglingId.value = null
  }
}

async function deleteEmployee(emp: EmployeeItem) {
  if (!confirm(`Hapus permanen pegawai "${emp.name}"? Data penilaian kompetensi terkait juga dapat terpengaruh.`)) {
    return
  }
  deletingId.value = emp.id
  try {
    await axios.delete(`/api/employees/${emp.id}`)
    router.reload()
  } catch (e: any) {
    alert(e?.response?.data?.message ?? 'Gagal menghapus pegawai.')
  } finally {
    deletingId.value = null
  }
}
</script>

<template>
  <AppLayout title="Manajemen Pegawai">
    <div class="p-6 space-y-4">
      <!-- Header -->
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h1 class="text-xl font-bold text-[#1E3A5F]">Manajemen Pegawai / Crew</h1>
          <p class="text-sm text-gray-500 mt-0.5">Kelola data pegawai, peranan tugas, dan aktivasi status kerja</p>
        </div>
        <button
          @click="openCreate"
          class="inline-flex items-center gap-1.5 px-4 py-2 bg-[#1E3A5F] text-white text-sm font-semibold rounded-lg hover:bg-[#162d4a] transition self-start sm:self-auto"
        >
          <span>+ Tambah Pegawai</span>
        </button>
      </div>

      <!-- Filters -->
      <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 flex flex-wrap gap-3 items-center">
        <div class="flex-1 min-w-[200px]">
          <input
            v-model="search"
            @keyup.enter="applyFilter"
            placeholder="Cari NOPEG atau Nama Pegawai..."
            class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40"
          />
        </div>
        <div class="w-44">
          <select
            v-model="selectedUnit"
            @change="applyFilter"
            class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40"
          >
            <option value="">Semua Unit</option>
            <option v-for="u in units" :key="u.id" :value="u.id">{{ u.code }} - {{ u.name }}</option>
          </select>
        </div>
        <div class="w-36">
          <select
            v-model="selectedStatus"
            @change="applyFilter"
            class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40"
          >
            <option value="">Semua Status</option>
            <option value="active">Aktif</option>
            <option value="inactive">Nonaktif</option>
          </select>
        </div>
        <button
          @click="applyFilter"
          class="px-3.5 py-2 text-sm bg-gray-100 hover:bg-gray-200 text-gray-700 font-medium rounded-lg transition"
        >
          Filter
        </button>
        <button
          v-if="search || selectedUnit || selectedStatus"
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
              <th class="px-4 py-3 text-left">NOPEG</th>
              <th class="px-4 py-3 text-left">Nama</th>
              <th class="px-4 py-3 text-left">Jabatan / Role</th>
              <th class="px-4 py-3 text-left">Unit</th>
              <th class="px-4 py-3 text-center">Status</th>
              <th class="px-4 py-3 text-center">Aksi Status</th>
              <th class="px-4 py-3 text-center">Tindakan</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr
              v-for="emp in employees.data"
              :key="emp.id"
              :class="['hover:bg-gray-50 transition', emp.status === 'inactive' ? 'bg-gray-50/70 text-gray-500' : '']"
            >
              <td class="px-4 py-3 font-mono font-bold text-gray-700">{{ emp.nik }}</td>
              <td class="px-4 py-3 font-medium text-gray-900">
                <a :href="`/employees/${emp.id}`" class="hover:text-[#1E3A5F] hover:underline">
                  {{ emp.name }}
                </a>
              </td>
              <td class="px-4 py-3 text-gray-600">{{ emp.job_role }}</td>
              <td class="px-4 py-3 text-gray-600">
                <span class="inline-block bg-slate-100 text-slate-700 px-2 py-0.5 rounded text-xs font-medium">
                  {{ emp.unit?.code ?? '—' }}
                </span>
              </td>
              <td class="px-4 py-3 text-center">
                <span
                  :class="[
                    'inline-block px-2.5 py-0.5 rounded-full text-xs font-semibold',
                    emp.status === 'active'
                      ? 'bg-emerald-100 text-emerald-800'
                      : 'bg-red-100 text-red-800'
                  ]"
                >
                  {{ emp.status === 'active' ? 'Aktif' : 'Nonaktif' }}
                </span>
              </td>
              <td class="px-4 py-3 text-center">
                <!-- Toggle Status Button (Aktifkan / Nonaktifkan) -->
                <button
                  @click="toggleStatus(emp)"
                  :disabled="togglingId === emp.id"
                  :class="[
                    'px-3 py-1 text-xs font-semibold rounded-lg transition disabled:opacity-50 shadow-xs',
                    emp.status === 'active'
                      ? 'bg-amber-50 text-amber-700 border border-amber-200 hover:bg-amber-100'
                      : 'bg-emerald-600 text-white hover:bg-emerald-700'
                  ]"
                  :title="emp.status === 'active' ? 'Klik untuk menonaktifkan crew' : 'Klik untuk mengaktifkan kembali crew'"
                >
                  <span v-if="togglingId === emp.id">...</span>
                  <span v-else-if="emp.status === 'active'">Nonaktifkan</span>
                  <span v-else>✓ Aktifkan Kembali</span>
                </button>
              </td>
              <td class="px-4 py-3 text-center">
                <div class="flex items-center justify-center gap-2">
                  <button
                    @click="openEdit(emp)"
                    class="px-2.5 py-1 text-xs bg-blue-50 text-blue-700 rounded-md hover:bg-blue-100 transition font-medium"
                  >
                    Edit
                  </button>
                  <button
                    @click="deleteEmployee(emp)"
                    :disabled="deletingId === emp.id"
                    class="px-2.5 py-1 text-xs bg-red-50 text-red-600 rounded-md hover:bg-red-100 transition font-medium disabled:opacity-50"
                  >
                    Hapus
                  </button>
                </div>
              </td>
            </tr>
            <tr v-if="employees.data.length === 0">
              <td colspan="7" class="px-4 py-8 text-center text-gray-400">
                Tidak ada data pegawai yang sesuai.
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Pagination -->
      <div v-if="employees.links && employees.links.length > 3" class="flex justify-between items-center py-2 text-sm">
        <span class="text-xs text-gray-500">
          Menampilkan total {{ employees.total }} pegawai
        </span>
        <div class="flex gap-1">
          <a
            v-for="(link, idx) in employees.links"
            :key="idx"
            :href="link.url || '#'"
            v-html="link.label"
            :class="[
              'px-3 py-1.5 rounded text-xs border font-medium transition',
              link.active
                ? 'bg-[#1E3A5F] text-white border-[#1E3A5F]'
                : link.url
                ? 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'
                : 'bg-gray-100 text-gray-400 border-gray-200 cursor-not-allowed'
            ]"
            @click.prevent="link.url ? router.get(link.url, {}, { preserveState: true }) : null"
          />
        </div>
      </div>
    </div>

    <!-- Modal Form Tambah / Edit Pegawai -->
    <Teleport to="body">
      <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
          <div class="flex items-center justify-between p-5 border-b border-gray-100">
            <h2 class="font-bold text-[#1E3A5F]">
              {{ form.id ? 'Edit Pegawai' : 'Tambah Pegawai' }}
            </h2>
            <button @click="closeModal" class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
          </div>
          <form @submit.prevent="save" class="p-5 space-y-4">
            <div v-if="errorMsg" class="p-3 bg-red-50 text-red-700 text-sm rounded-lg">{{ errorMsg }}</div>

            <div>
              <label class="block text-xs font-semibold text-gray-600 mb-1">NOPEG <span class="text-red-500">*</span></label>
              <input
                v-model="form.nik"
                required
                maxlength="20"
                placeholder="Contoh: 531201"
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40"
              />
            </div>

            <div>
              <label class="block text-xs font-semibold text-gray-600 mb-1">Nama Lengkap <span class="text-red-500">*</span></label>
              <input
                v-model="form.name"
                required
                maxlength="255"
                placeholder="Nama Lengkap Pegawai"
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40"
              />
            </div>

            <div>
              <label class="block text-xs font-semibold text-gray-600 mb-1">Jabatan / Role <span class="text-red-500">*</span></label>
              <input
                v-model="form.job_role"
                required
                maxlength="100"
                placeholder="Contoh: Cabin Technician / Line Maintenance Specialist"
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40"
              />
            </div>

            <div>
              <label class="block text-xs font-semibold text-gray-600 mb-1">Unit Organisasi <span class="text-red-500">*</span></label>
              <select
                v-model="form.unit_id"
                required
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40"
              >
                <option v-for="u in units" :key="u.id" :value="u.id">{{ u.code }} – {{ u.name }}</option>
              </select>
            </div>

            <div>
              <label class="block text-xs font-semibold text-gray-600 mb-1">Status Kepegawaian</label>
              <select
                v-model="form.status"
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40"
              >
                <option value="active">Aktif</option>
                <option value="inactive">Nonaktif</option>
              </select>
            </div>

            <div class="flex justify-end gap-2 pt-2">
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
                {{ saving ? 'Menyimpan…' : 'Simpan Pegawai' }}
              </button>
            </div>
          </form>
        </div>
      </div>
    </Teleport>
  </AppLayout>
</template>

