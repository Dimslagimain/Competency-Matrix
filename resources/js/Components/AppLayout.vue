<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'

const page = usePage()

const user = computed(() => page.props.auth?.user as {
  name: string
  email: string
  role: string
} | undefined)

// Mobile drawer state
const sidebarOpen = ref(false)

// Desktop collapse state (persisted in localStorage)
const sidebarCollapsed = ref(false)

onMounted(() => {
  try {
    const saved = localStorage.getItem('gmf_sidebar_collapsed')
    if (saved !== null) {
      sidebarCollapsed.value = saved === 'true'
    }
  } catch {
    // localStorage may be restricted in some environments
  }
})

function toggleSidebar() {
  if (typeof window !== 'undefined' && window.innerWidth < 1024) {
    sidebarOpen.value = !sidebarOpen.value
  } else {
    sidebarCollapsed.value = !sidebarCollapsed.value
    try {
      localStorage.setItem('gmf_sidebar_collapsed', String(sidebarCollapsed.value))
    } catch {
      // ignore
    }
  }
}

function closeMobileSidebar() {
  sidebarOpen.value = false
}

const isAdmin = computed(() =>
  user.value?.role === 'admin' || user.value?.role === 'hc'
)

const roleBadgeClass = computed(() => {
  switch (user.value?.role) {
    case 'admin':
      return 'bg-red-100 text-red-700'
    case 'hc':
      return 'bg-blue-100 text-blue-700'
    case 'manager':
      return 'bg-purple-100 text-purple-700'
    default:
      return 'bg-gray-100 text-gray-700'
  }
})

const navLinks = computed(() => {
  const links = [
    { label: 'Dashboard', href: '/dashboard', icon: 'chart-bar' },
    { label: 'Matrix Kompetensi', href: '/matrix', icon: 'table' },
    { label: 'Tren Kapabilitas', href: '/trends', icon: 'trending-up' },
    { label: 'Audit Log', href: '/audit-log', icon: 'clipboard-list' },
  ]
  if (user.value?.role === 'manager') {
    links.push({ label: 'Manajemen Skill', href: '/admin/skills', icon: 'academic-cap' })
  }
  return links
})

const adminLinks = [
  { label: 'Manajemen Unit', href: '/admin/units', icon: 'office-building' },
  { label: 'Manajemen Pegawai', href: '/admin/employees', icon: 'users' },
  { label: 'Manajemen Skill', href: '/admin/skills', icon: 'academic-cap' },
  { label: 'Pengaturan', href: '/admin/settings', icon: 'cog' },
]

function isActive(href: string): boolean {
  return page.url.startsWith(href)
}
</script>

<template>
  <div class="h-screen w-full flex overflow-hidden bg-[#F8F9FA]">
    <!-- Sidebar Overlay (mobile only) -->
    <div
      v-if="sidebarOpen"
      class="fixed inset-0 z-40 bg-black/40 lg:hidden transition-opacity"
      @click="closeMobileSidebar"
    />

    <!-- Sidebar -->
    <aside
      :class="[
        'h-screen bg-[#1E3A5F] text-white flex flex-col flex-shrink-0 z-50 transition-all duration-300 ease-in-out',
        // Mobile behavior: drawer
        sidebarOpen
          ? 'fixed inset-y-0 left-0 w-64 translate-x-0 shadow-2xl'
          : 'fixed inset-y-0 left-0 w-64 -translate-x-full',
        // Desktop behavior: collapsibility
        'lg:static lg:translate-x-0',
        sidebarCollapsed
          ? 'lg:w-0 lg:overflow-hidden lg:opacity-0 lg:pointer-events-none'
          : 'lg:w-64 lg:opacity-100'
      ]"
    >
      <!-- Logo -->
      <div class="flex items-center h-16 px-4 bg-[#152D4A] border-b border-[#2A4F7A] flex-shrink-0">
        <div class="flex items-center gap-3 overflow-hidden">
          <div class="w-9 h-9 rounded-full overflow-hidden  flex items-center justify-center flex-shrink-0 shadow-xs">
            <img src="/images/cabinx.jpeg" alt="Cabin Line Services" class="w-full h-full object-contain" />
          </div>
          <div class="whitespace-nowrap">
            <div class="text-white font-bold text-sm leading-tight">Cabin Line Services</div>
            <div class="text-blue-300 text-xs">Competency Matrix</div>
          </div>
        </div>
      </div>

      <!-- Navigation -->
      <nav class="flex-1 overflow-y-auto py-4">
        <div class="px-3 mb-2">
          <span class="text-xs font-semibold text-blue-300 uppercase tracking-wider">Menu Utama</span>
        </div>
        <ul class="space-y-0.5 px-2">
          <li v-for="link in navLinks" :key="link.href">
            <Link
              :href="link.href"
              :class="[
                'flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors whitespace-nowrap',
                isActive(link.href)
                  ? 'bg-white/20 text-white'
                  : 'text-blue-100 hover:bg-white/10 hover:text-white',
              ]"
              @click="closeMobileSidebar"
            >
              <!-- Dashboard -->
              <svg v-if="link.icon === 'chart-bar'" class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" /></svg>
              <!-- Table -->
              <svg v-else-if="link.icon === 'table'" class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M3 14h18m-9-4v8m-7 0h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z" /></svg>
              <!-- Trending -->
              <svg v-else-if="link.icon === 'trending-up'" class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6" /></svg>
              <!-- Clipboard -->
              <svg v-else-if="link.icon === 'clipboard-list'" class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" /></svg>
              <!-- Academic Cap (Skills) -->
              <svg v-else-if="link.icon === 'academic-cap'" class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l9-5-9-5-9 5 9 5z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z" /></svg>
              <span>{{ link.label }}</span>
            </Link>
          </li>
        </ul>

        <!-- Admin Section -->
        <div v-if="isAdmin" class="mt-6">
          <div class="px-3 mb-2">
            <span class="text-xs font-semibold text-blue-300 uppercase tracking-wider">Administrasi</span>
          </div>
          <ul class="space-y-0.5 px-2">
            <li v-for="link in adminLinks" :key="link.href">
              <Link
                :href="link.href"
                :class="[
                  'flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors whitespace-nowrap',
                  isActive(link.href)
                    ? 'bg-white/20 text-white'
                    : 'text-blue-100 hover:bg-white/10 hover:text-white',
                ]"
                @click="closeMobileSidebar"
              >
                <svg v-if="link.icon === 'office-building'" class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" /></svg>
                <svg v-else-if="link.icon === 'users'" class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" /></svg>
                <svg v-else-if="link.icon === 'academic-cap'" class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l9-5-9-5-9 5 9 5z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z" /></svg>
                <svg v-else-if="link.icon === 'cog'" class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                <span>{{ link.label }}</span>
              </Link>
            </li>
          </ul>
        </div>
      </nav>

      <!-- User Info (bottom of sidebar) -->
      <div class="p-4 border-t border-[#2A4F7A] flex-shrink-0">
        <div class="flex items-center gap-3">
          <div class="w-8 h-8 rounded-full bg-blue-400 flex items-center justify-center text-white text-sm font-bold flex-shrink-0">
            {{ user?.name?.charAt(0)?.toUpperCase() ?? '?' }}
          </div>
          <div class="min-w-0 flex-1">
            <div class="text-sm font-medium text-white truncate">{{ user?.name }}</div>
            <div class="text-xs text-blue-300 truncate">{{ user?.email }}</div>
          </div>
        </div>
      </div>
    </aside>

    <!-- Main Content Area -->
    <div class="flex-1 flex flex-col h-screen min-w-0 overflow-hidden">
      <!-- Top Header -->
      <header class="min-h-16 h-auto bg-white border-b border-gray-200 flex items-center px-4 py-2 gap-3 flex-shrink-0 shadow-xs z-10">
        <!-- Toggle button (desktop and mobile) -->
        <button
          class="p-2 rounded-lg text-gray-600 hover:text-gray-900 hover:bg-gray-100 transition focus:outline-none focus:ring-2 focus:ring-blue-500"
          @click="toggleSidebar"
          :title="sidebarCollapsed ? 'Tampilkan Sidebar' : 'Sembunyikan Sidebar'"
          aria-label="Toggle sidebar"
        >
          <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
          </svg>
        </button>

        <!-- Page Title slot -->
        <div class="flex-1 min-w-0">
          <slot name="header">
            <h1 class="text-lg font-semibold text-[#1E3A5F] truncate">GMF Competency Matrix</h1>
          </slot>
        </div>

        <!-- Right: User menu -->
        <div class="flex items-center gap-3 flex-shrink-0">
          <span :class="['text-xs font-semibold px-2 py-0.5 rounded-full uppercase', roleBadgeClass]">
            {{ user?.role ?? 'user' }}
          </span>
          <span class="hidden sm:block text-sm text-gray-700 font-medium">{{ user?.name }}</span>
          <Link
            href="/logout"
            method="post"
            as="button"
            class="p-2 rounded-md text-gray-500 hover:text-red-600 hover:bg-red-50 transition"
            title="Keluar"
          >
            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
            </svg>
          </Link>
        </div>
      </header>

      <!-- Page Content -->
      <main class="flex-1 overflow-y-auto p-4 md:p-6">
        <slot />
      </main>
    </div>
  </div>
</template>
