<script setup lang="ts">
import { ref, onMounted } from 'vue'
import AppLayout from '@/Components/AppLayout.vue'
import Pagination from '@/Components/Pagination.vue'
import axios from 'axios'

interface Props {
  units: Array<{ id: number; code: string; name: string }>
  auth_user: any
}

defineProps<Props>()

const loading = ref(false)
const clearing = ref(false)
const logs = ref<Array<any>>([])
const pagination = ref<any>(null)

async function fetchLogs(page = 1) {
  loading.value = true
  try {
    const res = await axios.get('/api/audit-log', { params: { page } })
    logs.value = res.data.data
    pagination.value = res.data
  } catch (err) {
    console.error('Failed to load audit logs:', err)
  } finally {
    loading.value = false
  }
}

async function clearLogs() {
  if (!confirm('Apakah Anda yakin ingin membersihkan semua catatan audit log yang tersimpan?')) {
    return
  }
  clearing.value = true
  try {
    await axios.delete('/api/audit-log')
    await fetchLogs(1)
  } catch (err) {
    console.error('Failed to clear audit logs:', err)
    alert('Gagal membersihkan audit log.')
  } finally {
    clearing.value = false
  }
}

onMounted(() => {
  fetchLogs()
})
</script>

<template>
  <AppLayout>
    <template #header>
      <div class="flex flex-wrap items-center justify-between gap-3 w-full">
        <div>
          <h1 class="text-xl font-bold text-[#1E3A5F]">Audit Log Perubahan Kompetensi</h1>
          <p class="text-xs text-gray-500">Pelacakan riwayat modifikasi level kompetensi dan target</p>
        </div>
        <button
          v-if="logs.length > 0"
          @click="clearLogs"
          :disabled="clearing"
          title="Bersihkan semua audit log"
          class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-red-50 text-red-600 border border-red-200 hover:bg-red-100 transition disabled:opacity-50"
        >
          <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
          </svg>
          <span>{{ clearing ? 'Membersihkan...' : 'Bersihkan Log' }}</span>
        </button>
      </div>
    </template>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
      <table class="w-full text-left text-xs">
        <thead class="bg-gray-50 text-gray-600 uppercase font-semibold border-b border-gray-200">
          <tr>
            <th class="px-6 py-3">Waktu</th>
            <th class="px-6 py-3">Pegawai</th>
            <th class="px-6 py-3">Skill</th>
            <th class="px-6 py-3 text-center">Nilai Lama &rarr; Baru</th>
            <th class="px-6 py-3 text-center">Target Lama &rarr; Baru</th>
            <th class="px-6 py-3">Diubah Oleh</th>
            <th class="px-6 py-3">Alasan</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-200">
          <tr v-for="log in logs" :key="log.id" class="hover:bg-gray-50">
            <td class="px-6 py-3 text-gray-500 whitespace-nowrap">{{ new Date(log.changed_at).toLocaleString('id-ID') }}</td>
            <td class="px-6 py-3 font-semibold text-gray-900">{{ log.assessment?.employee?.name }}</td>
            <td class="px-6 py-3 font-medium text-gray-700">{{ log.assessment?.skill?.name }}</td>
            <td class="px-6 py-3 text-center">
              <span class="px-2 py-0.5 rounded bg-gray-100 font-bold">
                {{ log.old_current ?? '-' }} &rarr; {{ log.new_current ?? '-' }}
              </span>
            </td>
            <td class="px-6 py-3 text-center">
              <span class="px-2 py-0.5 rounded bg-blue-50 text-blue-700 font-bold">
                {{ log.old_target ?? '-' }} &rarr; {{ log.new_target ?? '-' }}
              </span>
            </td>
            <td class="px-6 py-3 text-gray-700">{{ log.changed_by?.name || 'Sistem' }}</td>
            <td class="px-6 py-3 text-gray-500 italic">{{ log.reason || '-' }}</td>
          </tr>
          <tr v-if="logs.length === 0">
            <td colspan="7" class="px-6 py-8 text-center text-gray-400">
              Belum ada catatan log aktivitas.
            </td>
          </tr>
        </tbody>
      </table>

      <!-- Pagination -->
      <div v-if="pagination && pagination.links && pagination.links.length > 3" class="px-6 py-3 border-t border-gray-100 bg-gray-50/50">
        <Pagination
          :links="pagination.links"
          :from="pagination.from"
          :to="pagination.to"
          :total="pagination.total"
          item-name="catatan log"
          mode="event"
          @page-change="(p) => fetchLogs(p)"
        />
      </div>
    </div>
  </AppLayout>
</template>

