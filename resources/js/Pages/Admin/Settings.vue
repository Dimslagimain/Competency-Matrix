<script setup lang="ts">
import AppLayout from '@/Components/AppLayout.vue'
import { ref, computed, onMounted } from 'vue'
import axios from 'axios'

const props = defineProps<{
  settings: Record<string, any>
}>()

// ─── SYSTEM SETTINGS ────────────────────────────────────────────────────────
const formSettings = ref<Record<string, any>>({ ...props.settings })
const saving = ref(false)
const message = ref('')
const errorMsg = ref('')

// ─── GOOGLE FORM SYNC ────────────────────────────────────────────────────────
const gformUrl = ref('https://docs.google.com/spreadsheets/d/e/2PACX-1vQeN6MRwZCJOOZJcmXRrI09FNCZ1f4e9_nRjA2dgfw5f3ohOFNJTFsEZxF0xQcBReVVlZO3ABdNCTuK/pub?output=csv')
const gformSyncing = ref(false)
const gformSuccessMsg = ref('')
const gformErrorMsg = ref('')
const gformResult = ref<any>(null)

async function syncGoogleForm() {
  if (!gformUrl.value) {
    gformErrorMsg.value = 'URL Google Sheet tidak boleh kosong.'
    return
  }
  gformSyncing.value = true
  gformSuccessMsg.value = ''
  gformErrorMsg.value = ''
  gformResult.value = null

  try {
    const res = await axios.post('/api/sync/google-form', {
      url: gformUrl.value,
    })
    gformResult.value = res.data
    gformSuccessMsg.value = res.data.message || 'Sinkronisasi Google Form berhasil!'
  } catch (err: any) {
    gformErrorMsg.value = err?.response?.data?.message || 'Gagal melakukan sinkronisasi dengan Google Sheet.'
    if (err?.response?.data) {
      gformResult.value = err.response.data
    }
  } finally {
    gformSyncing.value = false
  }
}

async function save() {
  saving.value = true
  message.value = ''
  errorMsg.value = ''
  try {
    await axios.patch('/api/settings', { settings: formSettings.value })
    message.value = 'Pengaturan sistem berhasil disimpan.'
  } catch (e: any) {
    errorMsg.value = e?.response?.data?.message ?? 'Gagal menyimpan pengaturan.'
  } finally {
    saving.value = false
  }
}

// ─── USER MANAGEMENT ────────────────────────────────────────────────────────
interface UserRow {
  id: number
  name: string
  email: string
  role: string
  unit_ids: number[]
}

interface UnitOption {
  id: number
  code: string
  name: string
}

const users = ref<UserRow[]>([])
const units = ref<UnitOption[]>([])
const usersLoading = ref(true)
const userError = ref('')
const userSuccess = ref('')

// Modal state
const showModal = ref(false)
const isEdit = ref(false)
const modalSaving = ref(false)
const modalError = ref('')

const emptyForm = () => ({ id: 0, name: '', email: '', password: '', role: 'manager', unit_ids: [] as number[] })
const form = ref(emptyForm())

const ROLES = [
  { value: 'admin', label: 'Admin' },
  { value: 'hc', label: 'HC (Human Capital)' },
  { value: 'manager', label: 'Manager' },
  { value: 'employee', label: 'Employee' },
  { value: 'executive', label: 'Executive' },
]

const roleBadge: Record<string, string> = {
  admin: 'bg-red-100 text-red-700',
  hc: 'bg-purple-100 text-purple-700',
  manager: 'bg-blue-100 text-blue-700',
  employee: 'bg-gray-100 text-gray-600',
  executive: 'bg-amber-100 text-amber-700',
}

const needsUnit = computed(() => form.value.role === 'manager')

async function fetchUsers() {
  usersLoading.value = true
  userError.value = ''
  try {
    const res = await axios.get('/api/users')
    users.value = res.data.users
    units.value = res.data.units
  } catch (e: any) {
    userError.value = 'Gagal memuat daftar akun.'
  } finally {
    usersLoading.value = false
  }
}

function openCreate() {
  isEdit.value = false
  form.value = emptyForm()
  modalError.value = ''
  showModal.value = true
}

function openEdit(u: UserRow) {
  isEdit.value = true
  form.value = { id: u.id, name: u.name, email: u.email, password: '', role: u.role, unit_ids: [...u.unit_ids] }
  modalError.value = ''
  showModal.value = true
}

function closeModal() {
  showModal.value = false
}

function toggleUnit(id: number) {
  const idx = form.value.unit_ids.indexOf(id)
  if (idx === -1) form.value.unit_ids.push(id)
  else form.value.unit_ids.splice(idx, 1)
}

async function submitForm() {
  modalError.value = ''
  modalSaving.value = true
  userSuccess.value = ''
  try {
    const payload: any = {
      name: form.value.name,
      email: form.value.email,
      role: form.value.role,
      unit_ids: needsUnit.value ? form.value.unit_ids : [],
    }
    if (form.value.password) payload.password = form.value.password

    if (isEdit.value) {
      const res = await axios.patch(`/api/users/${form.value.id}`, payload)
      const idx = users.value.findIndex((u) => u.id === form.value.id)
      if (idx !== -1) users.value[idx] = res.data
      userSuccess.value = `Akun "${res.data.name}" berhasil diperbarui.`
    } else {
      if (!form.value.password) {
        modalError.value = 'Password wajib diisi untuk akun baru.'
        modalSaving.value = false
        return
      }
      payload.password = form.value.password
      const res = await axios.post('/api/users', payload)
      users.value.push(res.data)
      userSuccess.value = `Akun "${res.data.name}" berhasil dibuat.`
    }
    showModal.value = false
  } catch (e: any) {
    const errs = e?.response?.data?.errors
    if (errs) {
      modalError.value = Object.values(errs).flat().join(' ')
    } else {
      modalError.value = e?.response?.data?.message ?? 'Terjadi kesalahan.'
    }
  } finally {
    modalSaving.value = false
  }
}

async function deleteUser(u: UserRow) {
  if (!confirm(`Hapus akun "${u.name}" (${u.email})? Tindakan ini tidak dapat dibatalkan.`)) return
  userSuccess.value = ''
  userError.value = ''
  try {
    await axios.delete(`/api/users/${u.id}`)
    users.value = users.value.filter((x) => x.id !== u.id)
    userSuccess.value = `Akun "${u.name}" berhasil dihapus.`
  } catch (e: any) {
    userError.value = e?.response?.data?.message ?? 'Gagal menghapus akun.'
  }
}

onMounted(fetchUsers)
</script>

<template>
  <AppLayout title="Pengaturan Sistem">
    <div class="p-6 max-w-5xl space-y-6">
      <div>
        <h1 class="text-xl font-bold text-[#1E3A5F]">Pengaturan Sistem</h1>
        <p class="text-sm text-gray-500 mt-0.5">Konfigurasi parameter aplikasi Competency Matrix GMF AeroAsia</p>
      </div>

      <!-- System settings alerts -->
      <div v-if="message" class="p-4 bg-emerald-50 text-emerald-800 rounded-xl text-sm font-medium border border-emerald-200">{{ message }}</div>
      <div v-if="errorMsg" class="p-4 bg-red-50 text-red-800 rounded-xl text-sm font-medium border border-red-200">{{ errorMsg }}</div>

      <!-- ─── SYSTEM SETTINGS CARD ─────────────────────────────────────── -->
      <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6 space-y-6">
        <div>
          <h2 class="text-base font-semibold text-gray-800 mb-2">Informasi Aplikasi</h2>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm text-gray-600 bg-gray-50 p-4 rounded-lg border border-gray-200">
            <div><span class="font-semibold text-gray-700">Versi:</span> 1.0.0 (Production Ready)</div>
            <div><span class="font-semibold text-gray-700">Skala Penilaian:</span> Level 0 – 4 &amp; Exempt (X)</div>
            <div><span class="font-semibold text-gray-700">Standar Kompeten (Capable):</span> Level ≥ 3</div>
            <div><span class="font-semibold text-gray-700">Standar Trainer / Expert:</span> Level 4</div>
          </div>
        </div>

        <form @submit.prevent="save" class="space-y-4">
          <div class="border-t border-gray-100 pt-4 flex justify-end">
            <button
              type="submit"
              :disabled="saving"
              class="px-5 py-2.5 text-sm font-semibold bg-[#1E3A5F] text-white rounded-lg hover:bg-[#162d4a] transition disabled:opacity-60"
            >
              {{ saving ? 'Menyimpan...' : 'Simpan Pengaturan' }}
            </button>
          </div>
        </form>
      </div>

      <!-- ─── GOOGLE FORM SYNC CARD ──────────────────────────────────────── -->
      <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4">
          <div>
            <div class="flex items-center gap-2">
              <span class="p-1.5 rounded-lg bg-emerald-50 text-emerald-600">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
              </span>
              <h2 class="text-base font-semibold text-gray-800">Sinkronisasi Nilai Google Form (Sheet)</h2>
            </div>
            <p class="text-xs text-gray-500 mt-1">Perbarui nilai penilaian kompetensi pegawai secara langsung dari respon Google Sheet berdasarkan Nopeg/NIK.</p>
          </div>
        </div>

        <!-- Info Rule Notice -->
        <div class="mb-4 p-3 bg-blue-50/70 text-blue-800 rounded-lg text-xs border border-blue-200 flex items-start gap-2">
          <svg class="w-4 h-4 text-blue-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
          </svg>
          <div>
            <span class="font-bold">Aturan Validasi Ketat:</span> Hanya pegawai dengan <strong>Nopeg (NIK)</strong> yang sudah terdaftar di database yang akan diperbarui nilainya. Data baris dengan Nopeg yang belum ada di database akan <strong>otomatis dilewati</strong> (tidak akan membuat pegawai baru).
          </div>
        </div>

        <!-- Input Form -->
        <div class="space-y-3">
          <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">
              URL Google Sheet Respon Form
            </label>
            <div class="flex flex-col sm:flex-row gap-2">
              <input
                v-model="gformUrl"
                type="url"
                placeholder="https://docs.google.com/spreadsheets/d/.../edit?usp=sharing"
                class="flex-1 border border-gray-300 rounded-lg px-3 py-2 text-xs font-mono focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40"
              />
              <button
                type="button"
                :disabled="gformSyncing || !gformUrl"
                @click="syncGoogleForm"
                class="inline-flex items-center justify-center gap-2 px-5 py-2 text-xs font-semibold bg-emerald-600 text-white rounded-lg hover:bg-emerald-700 transition disabled:opacity-50 shrink-0 shadow-xs cursor-pointer"
              >
                <svg v-if="gformSyncing" class="animate-spin -ml-1 mr-1 h-4 w-4 text-white" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
                <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                </svg>
                <span>{{ gformSyncing ? 'Sedang Memproses...' : 'Tarik & Sinkronkan Nilai' }}</span>
              </button>
            </div>
          </div>

          <!-- Alert Success / Error -->
          <div v-if="gformSuccessMsg" class="p-3 bg-emerald-50 text-emerald-800 rounded-lg text-xs font-medium border border-emerald-200">
            {{ gformSuccessMsg }}
          </div>
          <div v-if="gformErrorMsg" class="p-3 bg-red-50 text-red-800 rounded-lg text-xs font-medium border border-red-200">
            {{ gformErrorMsg }}
          </div>

          <!-- Result Details Panel -->
          <div v-if="gformResult && gformResult.success" class="mt-4 pt-4 border-t border-gray-100 space-y-4">
            <!-- Metrics Summary Cards -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
              <div class="bg-gray-50 p-3 rounded-lg border border-gray-200/80">
                <div class="text-[10px] font-bold uppercase tracking-wider text-gray-500">Total Baris Form</div>
                <div class="text-xl font-bold text-gray-800 mt-0.5">{{ gformResult.total_rows }}</div>
              </div>
              <div class="bg-emerald-50/60 p-3 rounded-lg border border-emerald-200/80">
                <div class="text-[10px] font-bold uppercase tracking-wider text-emerald-700">Pegawai Diperbarui</div>
                <div class="text-xl font-bold text-emerald-700 mt-0.5">{{ gformResult.matched_count }}</div>
              </div>
              <div class="bg-blue-50/60 p-3 rounded-lg border border-blue-200/80">
                <div class="text-[10px] font-bold uppercase tracking-wider text-blue-700">Nilai Skill Diperbarui</div>
                <div class="text-xl font-bold text-blue-700 mt-0.5">{{ gformResult.updated_assessments_count }}</div>
              </div>
              <div class="bg-amber-50/60 p-3 rounded-lg border border-amber-200/80">
                <div class="text-[10px] font-bold uppercase tracking-wider text-amber-700">Dilewati (Tidak Terdaftar)</div>
                <div class="text-xl font-bold text-amber-700 mt-0.5">{{ gformResult.skipped_count }}</div>
              </div>
            </div>

            <!-- Skipped Employees List -->
            <div v-if="gformResult.skipped_employees && gformResult.skipped_employees.length > 0" class="border border-amber-200 rounded-lg bg-amber-50/30 overflow-hidden">
              <div class="px-4 py-2 bg-amber-100/60 text-amber-800 text-xs font-semibold flex items-center justify-between">
                <span>Daftar Pegawai yang Dilewati (Nopeg Tidak Terdaftar di Database):</span>
                <span class="text-[11px] font-normal text-amber-700">{{ gformResult.skipped_employees.length }} orang</span>
              </div>
              <div class="max-h-40 overflow-y-auto divide-y divide-amber-100 text-xs">
                <div v-for="(skip, sIdx) in gformResult.skipped_employees" :key="sIdx" class="px-4 py-2 flex items-center justify-between text-gray-700">
                  <div class="flex items-center gap-2">
                    <span class="font-mono font-bold text-amber-900 bg-amber-100/80 px-1.5 py-0.5 rounded text-[11px]">{{ skip.nik }}</span>
                    <span>{{ skip.name }}</span>
                  </div>
                  <span class="text-amber-700 italic text-[11px]">{{ skip.reason }}</span>
                </div>
              </div>
            </div>

            <!-- Matched Employees List -->
            <div v-if="gformResult.matched_employees && gformResult.matched_employees.length > 0" class="border border-emerald-200 rounded-lg bg-emerald-50/30 overflow-hidden">
              <div class="px-4 py-2 bg-emerald-100/60 text-emerald-800 text-xs font-semibold flex items-center justify-between">
                <span>Daftar Pegawai yang Berhasil Diperbarui:</span>
                <span class="text-[11px] font-normal text-emerald-700">{{ gformResult.matched_employees.length }} orang</span>
              </div>
              <div class="max-h-40 overflow-y-auto divide-y divide-emerald-100 text-xs">
                <div v-for="(emp, eIdx) in gformResult.matched_employees" :key="eIdx" class="px-4 py-2 flex items-center justify-between text-gray-700">
                  <div class="flex items-center gap-2">
                    <span class="font-mono font-bold text-emerald-900 bg-emerald-100/80 px-1.5 py-0.5 rounded text-[11px]">{{ emp.nik }}</span>
                    <span class="font-medium text-gray-900">{{ emp.name }}</span>
                  </div>
                  <span class="text-emerald-700 font-semibold text-[11px]">{{ emp.updated_skills }} skill diperbarui</span>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- ─── USER MANAGEMENT CARD ──────────────────────────────────────── -->
      <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
        <!-- Header -->
        <div class="flex items-center justify-between mb-4">
          <div>
            <h2 class="text-base font-semibold text-gray-800">Manajemen Akun</h2>
            <p class="text-xs text-gray-500 mt-0.5">Tambah, edit, atau hapus akun pengguna sistem</p>
          </div>
          <button
            @click="openCreate"
            class="inline-flex items-center gap-1.5 text-sm font-semibold px-4 py-2 rounded-lg bg-[#1E3A5F] text-white hover:bg-[#162d4a] transition"
          >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
            </svg>
            Tambah Akun
          </button>
        </div>

        <!-- Alerts -->
        <div v-if="userSuccess" class="mb-3 p-3 bg-emerald-50 text-emerald-800 rounded-lg text-sm font-medium border border-emerald-200">{{ userSuccess }}</div>
        <div v-if="userError" class="mb-3 p-3 bg-red-50 text-red-800 rounded-lg text-sm font-medium border border-red-200">{{ userError }}</div>

        <!-- Table -->
        <div v-if="usersLoading" class="py-10 text-center text-gray-400 text-sm">Memuat daftar akun...</div>
        <div v-else class="overflow-x-auto rounded-lg border border-gray-200">
          <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs font-semibold text-gray-600 uppercase tracking-wide">
              <tr>
                <th class="px-4 py-3 text-left">Nama</th>
                <th class="px-4 py-3 text-left">Email</th>
                <th class="px-4 py-3 text-left">Role</th>
                <th class="px-4 py-3 text-left">Unit Akses</th>
                <th class="px-4 py-3 text-center">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-for="u in users" :key="u.id" class="hover:bg-gray-50 transition">
                <td class="px-4 py-3 font-medium text-gray-900">{{ u.name }}</td>
                <td class="px-4 py-3 text-gray-600 font-mono text-xs">{{ u.email }}</td>
                <td class="px-4 py-3">
                  <span
                    class="inline-block text-xs font-bold px-2.5 py-0.5 rounded-full"
                    :class="roleBadge[u.role] ?? 'bg-gray-100 text-gray-600'"
                  >
                    {{ ROLES.find(r => r.value === u.role)?.label ?? u.role }}
                  </span>
                </td>
                <td class="px-4 py-3 text-xs text-gray-500">
                  <span v-if="u.unit_ids.length === 0" class="text-gray-300">—</span>
                  <span v-else>
                    {{ u.unit_ids.map(id => units.find(un => un.id === id)?.code).filter(Boolean).join(', ') }}
                  </span>
                </td>
                <td class="px-4 py-3">
                  <div class="flex items-center justify-center gap-2">
                    <button
                      @click="openEdit(u)"
                      class="text-xs font-semibold text-[#1E3A5F] hover:underline"
                    >Edit</button>
                    <span class="text-gray-300">|</span>
                    <button
                      @click="deleteUser(u)"
                      class="text-xs font-semibold text-red-500 hover:underline"
                    >Hapus</button>
                  </div>
                </td>
              </tr>
              <tr v-if="users.length === 0">
                <td colspan="5" class="px-4 py-8 text-center text-gray-400 text-xs">Belum ada akun terdaftar.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ─── MODAL TAMBAH / EDIT AKUN ──────────────────────────────────────── -->
    <Teleport to="body">
      <div
        v-if="showModal"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 backdrop-blur-sm"
        @mousedown.self="closeModal"
      >
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md mx-4 overflow-hidden">
          <!-- Modal Header -->
          <div class="flex items-center justify-between px-6 py-4 bg-[#1E3A5F]">
            <h3 class="text-sm font-bold text-white">{{ isEdit ? 'Edit Akun' : 'Tambah Akun Baru' }}</h3>
            <button @click="closeModal" class="text-white/70 hover:text-white text-xl leading-none">&times;</button>
          </div>

          <!-- Modal Body -->
          <form @submit.prevent="submitForm" class="p-6 space-y-4">
            <div v-if="modalError" class="p-3 bg-red-50 text-red-700 text-xs rounded-lg border border-red-200">{{ modalError }}</div>

            <!-- Nama -->
            <div>
              <label class="block text-xs font-semibold text-gray-600 mb-1">Nama Lengkap <span class="text-red-500">*</span></label>
              <input
                v-model="form.name"
                required
                placeholder="Contoh: Ahmad Santoso"
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40"
              />
            </div>

            <!-- Email -->
            <div>
              <label class="block text-xs font-semibold text-gray-600 mb-1">Email <span class="text-red-500">*</span></label>
              <input
                v-model="form.email"
                type="email"
                required
                placeholder="Contoh: ahmad@gmf-aeroasia.co.id"
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40"
              />
            </div>

            <!-- Password -->
            <div>
              <label class="block text-xs font-semibold text-gray-600 mb-1">
                Password <span v-if="!isEdit" class="text-red-500">*</span>
                <span v-else class="text-gray-400 font-normal">(kosongkan jika tidak diganti)</span>
              </label>
              <input
                v-model="form.password"
                type="password"
                :required="!isEdit"
                placeholder="Min. 8 karakter"
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40"
              />
            </div>

            <!-- Role -->
            <div>
              <label class="block text-xs font-semibold text-gray-600 mb-1">Role <span class="text-red-500">*</span></label>
              <select
                v-model="form.role"
                required
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40"
              >
                <option v-for="r in ROLES" :key="r.value" :value="r.value">{{ r.label }}</option>
              </select>
            </div>

            <!-- Unit Akses (hanya untuk role manager) -->
            <div v-if="needsUnit">
              <label class="block text-xs font-semibold text-gray-600 mb-1.5">Unit yang Dapat Diakses</label>
              <div class="grid grid-cols-2 gap-1.5 max-h-36 overflow-y-auto pr-1">
                <label
                  v-for="un in units"
                  :key="un.id"
                  class="flex items-center gap-2 text-xs cursor-pointer p-2 rounded-lg border hover:bg-blue-50 transition"
                  :class="form.unit_ids.includes(un.id) ? 'bg-blue-50 border-[#1E3A5F]' : 'border-gray-200'"
                >
                  <input
                    type="checkbox"
                    :checked="form.unit_ids.includes(un.id)"
                    @change="toggleUnit(un.id)"
                    class="rounded accent-[#1E3A5F]"
                  />
                  <span class="font-mono font-semibold text-[#1E3A5F]">{{ un.code }}</span>
                </label>
              </div>
            </div>

            <!-- Actions -->
            <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
              <button
                type="button"
                @click="closeModal"
                class="px-4 py-2 text-sm text-gray-600 border border-gray-300 rounded-lg hover:bg-gray-100 transition"
              >Batal</button>
              <button
                type="submit"
                :disabled="modalSaving"
                class="px-5 py-2 text-sm font-semibold bg-[#1E3A5F] text-white rounded-lg hover:bg-[#162d4a] transition disabled:opacity-60"
              >
                {{ modalSaving ? 'Menyimpan...' : (isEdit ? 'Simpan Perubahan' : 'Buat Akun') }}
              </button>
            </div>
          </form>
        </div>
      </div>
    </Teleport>
  </AppLayout>
</template>
