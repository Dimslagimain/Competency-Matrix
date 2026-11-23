<script setup lang="ts">
import AppLayout from '@/Components/AppLayout.vue'
import { router } from '@inertiajs/vue3'
import { ref, computed } from 'vue'
import axios from 'axios'

interface Unit {
  id: number
  code: string
  name: string
  parent_id: number | null
  parent?: { id: number; code: string; name: string } | null
  employees_count: number
  skills_count: number
}

const props = defineProps<{ units: Unit[] }>()

const units = ref<Unit[]>(props.units)
const showModal = ref(false)
const saving = ref(false)
const deleting = ref<number | null>(null)
const errorMsg = ref('')

const form = ref({ id: null as number | null, code: '', name: '', parent_id: null as number | null })

function openCreate() {
  form.value = { id: null, code: '', name: '', parent_id: null }
  errorMsg.value = ''
  showModal.value = true
}

function openEdit(unit: Unit) {
  form.value = { id: unit.id, code: unit.code, name: unit.name, parent_id: unit.parent_id }
  errorMsg.value = ''
  showModal.value = true
}

function closeModal() {
  showModal.value = false
}

const parentOptions = computed(() =>
  units.value.filter(u => form.value.id === null || u.id !== form.value.id)
)

async function save() {
  saving.value = true
  errorMsg.value = ''
  try {
    if (form.value.id) {
      await axios.patch(`/api/units/${form.value.id}`, {
        code: form.value.code,
        name: form.value.name,
        parent_id: form.value.parent_id,
      })
    } else {
      await axios.post('/api/units', {
        code: form.value.code,
        name: form.value.name,
        parent_id: form.value.parent_id,
      })
    }
    closeModal()
    router.reload({ only: ['units'] })
  } catch (e: any) {
    errorMsg.value = e?.response?.data?.message ?? 'Gagal menyimpan data.'
  } finally {
    saving.value = false
  }
}

async function deleteUnit(unit: Unit) {
  if (!confirm(`Hapus unit "${unit.name}"? Pastikan tidak ada pegawai atau skill yang terkait.`)) return
  deleting.value = unit.id
  try {
    await axios.delete(`/api/units/${unit.id}`)
    units.value = units.value.filter(u => u.id !== unit.id)
  } catch (e: any) {
    alert(e?.response?.data?.message ?? 'Gagal menghapus unit.')
  } finally {
    deleting.value = null
  }
}
</script>

<template>
  <AppLayout title="Manajemen Unit">
    <div class="p-6 space-y-4">
      <!-- Header -->
      <div class="flex items-center justify-between">
        <div>
          <h1 class="text-xl font-bold text-[#1E3A5F]">Manajemen Unit</h1>
          <p class="text-sm text-gray-500 mt-0.5">Kelola unit / divisi organisasi</p>
        </div>
        <button
          @click="openCreate"
          class="px-4 py-2 bg-[#1E3A5F] text-white text-sm font-semibold rounded-lg hover:bg-[#162d4a] transition"
        >
          + Tambah Unit
        </button>
      </div>

      <!-- Table -->
      <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <table class="w-full text-sm">
          <thead class="bg-gray-50 text-xs font-semibold text-gray-600 uppercase tracking-wide">
            <tr>
              <th class="px-4 py-3 text-left">Kode</th>
              <th class="px-4 py-3 text-left">Nama Unit</th>
              <th class="px-4 py-3 text-left">Parent</th>
              <th class="px-4 py-3 text-center">Pegawai</th>
              <th class="px-4 py-3 text-center">Skill</th>
              <th class="px-4 py-3 text-center">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="unit in units" :key="unit.id" class="hover:bg-gray-50 transition">
              <td class="px-4 py-3 font-mono font-bold text-[#1E3A5F]">{{ unit.code }}</td>
              <td class="px-4 py-3 font-medium text-gray-800">{{ unit.name }}</td>
              <td class="px-4 py-3 text-gray-500">{{ unit.parent?.code ?? '—' }}</td>
              <td class="px-4 py-3 text-center text-gray-700">{{ unit.employees_count }}</td>
              <td class="px-4 py-3 text-center text-gray-700">{{ unit.skills_count }}</td>
              <td class="px-4 py-3 text-center">
                <div class="flex items-center justify-center gap-2">
                  <button
                    @click="openEdit(unit)"
                    class="px-3 py-1 text-xs bg-blue-50 text-blue-700 rounded-md hover:bg-blue-100 transition font-medium"
                  >Edit</button>
                  <button
                    @click="deleteUnit(unit)"
                    :disabled="deleting === unit.id"
                    class="px-3 py-1 text-xs bg-red-50 text-red-600 rounded-md hover:bg-red-100 transition font-medium disabled:opacity-50"
                  >Hapus</button>
                </div>
              </td>
            </tr>
            <tr v-if="units.length === 0">
              <td colspan="6" class="px-4 py-8 text-center text-gray-400">Belum ada unit.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Modal -->
    <Teleport to="body">
      <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
          <div class="flex items-center justify-between p-5 border-b border-gray-100">
            <h2 class="font-bold text-[#1E3A5F]">{{ form.id ? 'Edit Unit' : 'Tambah Unit' }}</h2>
            <button @click="closeModal" class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
          </div>
          <form @submit.prevent="save" class="p-5 space-y-4">
            <div v-if="errorMsg" class="p-3 bg-red-50 text-red-700 text-sm rounded-lg">{{ errorMsg }}</div>

            <div>
              <label class="block text-xs font-semibold text-gray-600 mb-1">Kode Unit <span class="text-red-500">*</span></label>
              <input v-model="form.code" required maxlength="20"
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40" />
            </div>
            <div>
              <label class="block text-xs font-semibold text-gray-600 mb-1">Nama Unit <span class="text-red-500">*</span></label>
              <input v-model="form.name" required maxlength="255"
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40" />
            </div>
            <div>
              <label class="block text-xs font-semibold text-gray-600 mb-1">Parent Unit</label>
              <select v-model="form.parent_id"
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#1E3A5F]/40">
                <option :value="null">— Tidak ada (top-level) —</option>
                <option v-for="u in parentOptions" :key="u.id" :value="u.id">{{ u.code }} – {{ u.name }}</option>
              </select>
            </div>

            <div class="flex justify-end gap-2 pt-2">
              <button type="button" @click="closeModal"
                class="px-4 py-2 text-sm text-gray-600 border border-gray-300 rounded-lg hover:bg-gray-50 transition">
                Batal
              </button>
              <button type="submit" :disabled="saving"
                class="px-4 py-2 text-sm font-semibold bg-[#1E3A5F] text-white rounded-lg hover:bg-[#162d4a] transition disabled:opacity-60">
                {{ saving ? 'Menyimpan…' : 'Simpan' }}
              </button>
            </div>
          </form>
        </div>
      </div>
    </Teleport>
  </AppLayout>
</template>

