<script setup lang="ts">
import AppLayout from '@/Components/AppLayout.vue'
import { ref } from 'vue'
import axios from 'axios'

const props = defineProps<{
  settings: Record<string, any>
}>()

const formSettings = ref<Record<string, any>>({ ...props.settings })
const saving = ref(false)
const message = ref('')
const errorMsg = ref('')

async function save() {
  saving.value = true
  message.value = ''
  errorMsg.value = ''
  try {
    await axios.post('/api/settings', { settings: formSettings.value })
    message.value = 'Pengaturan sistem berhasil disimpan.'
  } catch (e: any) {
    errorMsg.value = e?.response?.data?.message ?? 'Gagal menyimpan pengaturan.'
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <AppLayout title="Pengaturan Sistem">
    <div class="p-6 max-w-4xl space-y-4">
      <div>
        <h1 class="text-xl font-bold text-[#1E3A5F]">Pengaturan Sistem</h1>
        <p class="text-sm text-gray-500 mt-0.5">Konfigurasi parameter aplikasi Competency Matrix GMF AeroAsia</p>
      </div>

      <div v-if="message" class="p-4 bg-emerald-50 text-emerald-800 rounded-xl text-sm font-medium border border-emerald-200">
        {{ message }}
      </div>
      <div v-if="errorMsg" class="p-4 bg-red-50 text-red-800 rounded-xl text-sm font-medium border border-red-200">
        {{ errorMsg }}
      </div>

      <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6 space-y-6">
        <div>
          <h2 class="text-base font-semibold text-gray-800 mb-2">Informasi Aplikasi</h2>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm text-gray-600 bg-gray-50 p-4 rounded-lg border border-gray-200">
            <div><span class="font-semibold text-gray-700">Versi:</span> 1.0.0 (Production Ready)</div>
            <div><span class="font-semibold text-gray-700">Skala Penilaian:</span> Level 0 – 4 & Exempt (X)</div>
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
    </div>
  </AppLayout>
</template>

