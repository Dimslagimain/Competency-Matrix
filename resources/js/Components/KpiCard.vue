<script setup lang="ts">
withDefaults(
  defineProps<{
    title: string
    value: string | number
    subtitle?: string
    color?: string
    icon?: 'users' | 'chart' | 'target' | 'gap' | 'calendar' | 'skill' | 'score'
  }>(),
  {
    color: '#1E3A5F',
  }
)
</script>

<template>
  <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-3 sm:p-3.5 xl:p-4 flex items-center gap-2.5 sm:gap-3 hover:shadow-md transition-shadow min-w-0">
    <!-- Icon -->
    <div
      class="flex-shrink-0 w-9 h-9 sm:w-10 sm:h-10 rounded-lg flex items-center justify-center"
      :style="{ backgroundColor: color + '1A' }"
    >
      <!-- Users -->
      <svg v-if="icon === 'users'" class="w-5 h-5" :style="{ color }" fill="none" viewBox="0 0 24 24" stroke="currentColor">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
      </svg>
      <!-- Chart -->
      <svg v-else-if="icon === 'chart'" class="w-5 h-5" :style="{ color }" fill="none" viewBox="0 0 24 24" stroke="currentColor">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
      </svg>
      <!-- Target -->
      <svg v-else-if="icon === 'target'" class="w-5 h-5" :style="{ color }" fill="none" viewBox="0 0 24 24" stroke="currentColor">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
      </svg>
      <!-- Gap -->
      <svg v-else-if="icon === 'gap'" class="w-5 h-5" :style="{ color }" fill="none" viewBox="0 0 24 24" stroke="currentColor">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
      </svg>
      <!-- Calendar -->
      <svg v-else-if="icon === 'calendar'" class="w-5 h-5" :style="{ color }" fill="none" viewBox="0 0 24 24" stroke="currentColor">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
      </svg>
      <!-- Skill / Academic Cap -->
      <svg v-else-if="icon === 'skill'" class="w-5 h-5" :style="{ color }" fill="none" viewBox="0 0 24 24" stroke="currentColor">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l9-5-9-5-9 5 9 5z" />
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z" />
      </svg>
      <!-- Score -->
      <svg v-else-if="icon === 'score'" class="w-5 h-5" :style="{ color }" fill="none" viewBox="0 0 24 24" stroke="currentColor">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z" />
      </svg>
      <!-- Default dot -->
      <div v-else class="w-2.5 h-2.5 rounded-full" :style="{ backgroundColor: color }" />
    </div>

    <!-- Content -->
    <div class="flex-1 min-w-0 overflow-hidden">
      <p class="text-[10px] sm:text-[11px] font-semibold text-gray-500 uppercase tracking-wider truncate">{{ title }}</p>
      <p class="text-base sm:text-lg xl:text-xl font-extrabold mt-0.5 leading-tight truncate" :style="{ color }">{{ value }}</p>
      <p class="text-[10px] sm:text-[11px] text-gray-400 mt-0.5 truncate min-h-[15px]">{{ subtitle || '\u00A0' }}</p>
    </div>
  </div>
</template>
