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
  links: { url: string | null; label: string; active: boolean }[]
}

const props = defineProps<{
  skills: PaginatedData<SkillItem>
  units: UnitOption[]
  filters: { unit_id?: number; category?: string; search?: string }
}>()

const search = ref(props.filters.search ?? '')
const selectedUnit = ref(props.filters.unit_id ? String(props.filters.unit_id) : '')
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

function applyFilter() {
  router.get(
    '/admin/skills',
    {
      search: search.value || undefined,
      unit_id: selectedUnit.value || undefined,
      category: selectedCategory.value || undefined,
    },
    { preserveState: true, replace: true }
  )
}

function resetFilter() {
  search.value = ''
  selectedUnit.value = ''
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
        <button
          @click="openCreate"
          class="inline-flex items-center gap-1.5 px-4 py-2 bg-[#1E3A5F] text-white text-sm font-semibold rounded-lg hover:bg-[#162d4a] transition self-start sm:self-auto"
        >
          <span>+ Tambah Skill</span>
        </button>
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
        <div class="w-48">
          <select
            v-model="selectedUnit"
            @change="applyFilter"
            class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40"
          >
            <option value="">Semua Unit</option>
            <option v-for="u in units" :key="u.id" :value="u.id">{{ u.code }} - {{ u.name }}</option>
          </select>
        </div>
        <button
          @click="applyFilter"
          class="px-3.5 py-2 text-sm bg-gray-100 hover:bg-gray-200 text-gray-700 font-medium rounded-lg transition"
        >
          Filter
        </button>
        <button
          v-if="search || selectedUnit || selectedCategory"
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
              <th class="px-4 py-3 text-center">Aksi Status</th>
              <th class="px-4 py-3 text-center">Tindakan</th>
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
                <a :href="`/skills/${sk.id}`" class="hover:text-[#1E3A5F] hover:underline">
                  {{ sk.name }}
                </a>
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
              <td class="px-4 py-3 text-center">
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
              <td class="px-4 py-3 text-center">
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
              <td colspan="8" class="px-4 py-8 text-center text-gray-400">
                Tidak ada data kompetensi yang sesuai.
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Pagination -->
      <div v-if="skills.links && skills.links.length > 3" class="flex justify-between items-center py-2 text-sm">
        <span class="text-xs text-gray-500">
          Menampilkan total {{ skills.total }} skill
        </span>
        <div class="flex gap-1 flex-wrap">
          <a
            v-for="(link, idx) in skills.links"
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
                  <option value="Inspection">Inspection</option>
                  <option value="Replacement">Replacement</option>
                  <option value="Repair">Repair</option>
                  <option value="Troubleshooting">Troubleshooting</option>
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
  </AppLayout>
</template>

