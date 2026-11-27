<script setup lang="ts">
import { ref } from 'vue'
import { useForm } from '@inertiajs/vue3'

const form = useForm({
  email: '',
  password: '',
  remember: false,
})

const showPassword = ref(false)

function submit() {
  form.post('/login', {
    onFinish: () => form.reset('password'),
  })
}

function fillDemo(email: string, pass: string = 'password123') {
  form.email = email
  form.password = pass
}
</script>

<template>
  <!-- Layar login fix penuh setinggi layar tanpa scrolling jendela -->
  <div class="h-screen w-screen overflow-hidden flex flex-col lg:flex-row bg-[#F8F9FA]">
    <!-- Kolom Kiri: Foto login-gmf dengan lapisan biru halus & judul dashboard yang sesuai -->
    <div class="relative w-full lg:flex-1 h-1/3 sm:h-2/5 lg:h-full min-h-0 bg-[#0A1626] overflow-hidden flex flex-col justify-end p-6 sm:p-8 lg:p-10 xl:p-12 flex-shrink-0">
      <!-- Background Image dengan posisi Y dinaikkan (center 26%) agar tulisan GMFAeroAsia tepat di atas -->
      <img
        src="/images/hanggar-gmf.png"
        alt="GMF AeroAsia Maintenance Facility"
        class="absolute inset-0 w-full h-full object-cover filter contrast-[1.05] saturate-[1.12] brightness-[0.98] select-none pointer-events-none transition-all duration-500"
        style="object-position: center 26%;"
      />

      <!-- Lapisan Biru Tipis & Tidak Terlalu Tebal (Subtle Blue Layer & Clean Bottom Gradient) -->
      <div class="absolute inset-0 bg-[#0C2440]/25 pointer-events-none" />
      <div class="absolute inset-0 bg-gradient-to-t from-[#07172C]/85 via-[#07172C]/30 to-transparent pointer-events-none" />

      <!-- Judul yang Sesuai dengan Dashboard Ini di Gambar Tersebut -->
      <div class="relative z-10 max-w-xl">
        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/15 border border-white/25 text-blue-100 text-[11px] sm:text-xs font-semibold mb-2 backdrop-blur-md shadow-sm">
          <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
          Aircraft Maintenance & Engineering
        </div>
        <h2 class="text-2xl sm:text-3xl lg:text-4xl font-extrabold text-white tracking-tight leading-tight drop-shadow-md">
          Competency Matrix Dashboard
        </h2>
        <p class="text-blue-100/90 text-xs sm:text-sm mt-1.5 leading-relaxed drop-shadow-sm hidden sm:block">
          Sistem Terpadu Pemetaan Kompetensi, Kualifikasi Personel & Analisis Gap MRO GMF AeroAsia
        </p>
      </div>
    </div>

    <!-- Kolom Kanan: Form Input Username & Password (480px - 560px) -->
    <div class="w-full lg:w-[480px] xl:w-[520px] 2xl:w-[560px] lg:flex-shrink-0 h-2/3 sm:h-3/5 lg:h-full min-h-0 bg-white flex flex-col justify-between p-6 sm:p-8 lg:p-10 xl:p-12 border-l border-gray-100 shadow-xl lg:shadow-none overflow-y-auto lg:overflow-hidden">
      <!-- Top Bar / Version Badge -->
      <div class="flex items-center justify-between mb-3 flex-shrink-0">
        <div class="flex items-center gap-2 lg:hidden">
          <div class="w-8 h-8 bg-white border border-gray-200 rounded-lg p-1 flex items-center justify-center shadow-xs">
            <img src="/images/gmf-logo.png" alt="GMF AeroAsia" class="w-full h-full object-contain" />
          </div>
          <span class="font-bold text-gray-800 text-xs sm:text-sm">Competency Matrix</span>
        </div>
        <span class="text-[11px] text-gray-500 bg-gray-100 px-2.5 py-0.5 rounded-full font-medium ml-auto">v1.0 • MRO Portal</span>
      </div>

      <!-- Login Form Center Box -->
      <div class="w-full max-w-md mx-auto my-auto py-2">
        <!-- Logo GMF & Brand Header (Desktop) -->
        <div class="hidden lg:flex items-center gap-3 mb-6">
          <div class="w-11 h-11 bg-white border border-gray-200 rounded-xl p-1.5 flex items-center justify-center shadow-sm flex-shrink-0">
            <img src="/images/gmf-logo.png" alt="GMF AeroAsia" class="w-full h-full object-contain" />
          </div>
          <div>
            <div class="text-[#1E3A5F] font-bold text-base leading-tight">Cabin Line Services</div>
            <div class="text-gray-500 text-xs">Competency Matrix System</div>
          </div>
        </div>

        <div class="mb-6">
          <h1 class="text-2xl sm:text-3xl font-extrabold text-[#1E3A5F] tracking-tight">
            Masuk ke Akun
          </h1>
          <p class="text-gray-500 text-xs sm:text-sm mt-1.5 leading-relaxed">
            Silakan masukkan username atau email dan kata sandi Anda.
          </p>
        </div>

        <!-- Error Notification -->
        <div
          v-if="form.errors.email"
          class="mb-4 p-3.5 bg-red-50 border border-red-200 rounded-xl text-xs sm:text-sm text-red-700 flex items-start gap-2"
        >
          <svg class="w-4 h-4 flex-shrink-0 text-red-500 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
          </svg>
          <div class="flex-1 font-medium">
            {{ form.errors.email }}
          </div>
        </div>

        <!-- Form Elements -->
        <form @submit.prevent="submit" class="space-y-4">
          <!-- Input Username / Email -->
          <div>
            <label class="block text-xs sm:text-sm font-semibold text-gray-700 mb-1.5">
              Username atau Email
            </label>
            <div class="relative">
              <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-gray-400">
                <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                </svg>
              </div>
              <input
                v-model="form.email"
                type="text"
                required
                autocomplete="username"
                placeholder="admin atau nama@gmf-aeroasia.co.id"
                class="w-full pl-10 pr-3.5 py-2.5 border border-gray-300 rounded-xl text-xs sm:text-sm focus:ring-2 focus:ring-[#1E3A5F] focus:border-transparent outline-none transition bg-white text-gray-900"
              />
            </div>
          </div>

          <!-- Input Password -->
          <div>
            <div class="flex items-center justify-between mb-1.5">
              <label class="block text-xs sm:text-sm font-semibold text-gray-700">
                Kata Sandi
              </label>
            </div>
            <div class="relative">
              <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-gray-400">
                <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                </svg>
              </div>
              <input
                v-model="form.password"
                :type="showPassword ? 'text' : 'password'"
                required
                autocomplete="current-password"
                placeholder="••••••••••••"
                class="w-full pl-10 pr-11 py-2.5 border border-gray-300 rounded-xl text-xs sm:text-sm focus:ring-2 focus:ring-[#1E3A5F] focus:border-transparent outline-none transition bg-white text-gray-900"
              />
              <button
                type="button"
                @click="showPassword = !showPassword"
                class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-gray-400 hover:text-gray-600 transition"
                tabindex="-1"
              >
                <!-- Eye / Eye Off -->
                <svg v-if="!showPassword" class="w-4 h-4 sm:w-5 sm:h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                </svg>
                <svg v-else class="w-4 h-4 sm:w-5 sm:h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l18 18" />
                </svg>
              </button>
            </div>
          </div>

          <!-- Remember Me -->
          <div class="flex items-center justify-between text-xs sm:text-sm">
            <label class="flex items-center gap-2 cursor-pointer select-none">
              <input
                v-model="form.remember"
                type="checkbox"
                class="w-4 h-4 rounded border-gray-300 text-[#1E3A5F] focus:ring-[#1E3A5F]"
              />
              <span class="text-gray-600">Ingat sesi saya</span>
            </label>
          </div>

          <!-- Submit Button -->
          <button
            type="submit"
            :disabled="form.processing"
            class="w-full py-2.5 sm:py-3 px-4 bg-[#1E3A5F] hover:bg-[#152D4A] active:bg-[#0F233A] text-white font-semibold rounded-xl text-xs sm:text-sm shadow-md hover:shadow-lg transition disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center gap-2"
          >
            <svg v-if="form.processing" class="animate-spin w-4 h-4 text-white" fill="none" viewBox="0 0 24 24">
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
            </svg>
            <span>{{ form.processing ? 'Memverifikasi...' : 'Masuk ke Dashboard' }}</span>
          </button>
        </form>

        <!-- Akun Demo Cepat (Quick Fill) -->
        <div class="mt-6 pt-4 border-t border-gray-100">
          <div class="mb-2.5">
            <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-wider">
              Pilihan Akun Demo (Klik untuk Isi):
            </span>
          </div>
          <div class="grid grid-cols-3 gap-2">
            <button
              type="button"
              @click="fillDemo('admin@gmf-aeroasia.co.id')"
              class="text-left px-2.5 py-2 bg-blue-50/70 hover:bg-blue-100/80 border border-blue-200/60 rounded-lg transition group"
            >
              <div class="text-[11px] font-bold text-blue-900 group-hover:text-blue-950">Admin</div>
              <div class="text-[10px] text-blue-700/80 truncate font-mono">admin</div>
            </button>
            <button
              type="button"
              @click="fillDemo('hc@gmf-aeroasia.co.id')"
              class="text-left px-2.5 py-2 bg-purple-50/70 hover:bg-purple-100/80 border border-purple-200/60 rounded-lg transition group"
            >
              <div class="text-[11px] font-bold text-purple-900 group-hover:text-purple-950">HC</div>
              <div class="text-[10px] text-purple-700/80 truncate font-mono">hc</div>
            </button>
            <button
              type="button"
              @click="fillDemo('manager.lm@gmf-aeroasia.co.id')"
              class="text-left px-2.5 py-2 bg-emerald-50/70 hover:bg-emerald-100/80 border border-emerald-200/60 rounded-lg transition group"
            >
              <div class="text-[11px] font-bold text-emerald-900 group-hover:text-emerald-950">Manager</div>
              <div class="text-[10px] text-emerald-700/80 truncate font-mono">manager</div>
            </button>
          </div>
        </div>
      </div>

      <!-- Bottom Footer -->
      <div class="mt-3 pt-2 text-center lg:text-left text-[11px] text-gray-400 flex-shrink-0">
        &copy; 2026 PT Garuda Maintenance Facility Aero Asia Tbk.
      </div>
    </div>
  </div>
</template>
