<script setup lang="ts">
import { router } from '@inertiajs/vue3'

export interface PaginationLink {
  url: string | null
  label: string
  active: boolean
}

const props = withDefaults(
  defineProps<{
    links?: PaginationLink[]
    from?: number | null
    to?: number | null
    total?: number | null
    itemName?: string
    preserveScroll?: boolean
    preserveState?: boolean
    mode?: 'inertia' | 'event'
  }>(),
  {
    links: () => [],
    from: null,
    to: null,
    total: null,
    itemName: 'data',
    preserveScroll: true,
    preserveState: true,
    mode: 'inertia',
  }
)

const emit = defineEmits<{
  (e: 'pageChange', page: number, url: string | null): void
}>()

function isPrevious(label: string, idx?: number): boolean {
  if (idx === 0) return true
  const l = (label || '').toLowerCase()
  return (
    l.includes('previous') ||
    l.includes('prev') ||
    l.includes('sebelum') ||
    l.includes('&laquo;') ||
    l.includes('«')
  )
}

function isNext(label: string, idx?: number, totalLinks?: number): boolean {
  if (totalLinks !== undefined && idx === totalLinks - 1) return true
  const l = (label || '').toLowerCase()
  return (
    l.includes('next') ||
    l.includes('selanjut') ||
    l.includes('&raquo;') ||
    l.includes('»')
  )
}

function isDots(label: string): boolean {
  return label === '...' || label.includes('...')
}

function handleClick(link: PaginationLink) {
  if (!link.url || link.active) return

  let pageNum = 1
  try {
    const parsed = new URL(link.url, window.location.origin)
    pageNum = parseInt(parsed.searchParams.get('page') || '1', 10)
  } catch {
    pageNum = 1
  }

  emit('pageChange', pageNum, link.url)

  if (props.mode === 'inertia') {
    router.get(
      link.url,
      {},
      {
        preserveScroll: props.preserveScroll,
        preserveState: props.preserveState,
      }
    )
  }
}
</script>

<template>
  <div
    v-if="links && links.length > 3"
    class="flex flex-col sm:flex-row items-center justify-between gap-3 pt-3 pb-1 text-xs select-none"
  >
    <!-- Left: Showing summary text -->
    <div class="text-gray-500 text-xs font-medium">
      <template v-if="total !== null && total !== undefined">
        Menampilkan
        <template v-if="from !== null && to !== null">
          <span class="font-semibold text-gray-800">{{ from }}</span>
          –
          <span class="font-semibold text-gray-800">{{ to }}</span>
          dari
        </template>
        <span class="font-semibold text-gray-800">{{ total }}</span>
        {{ itemName }}
      </template>
    </div>

    <!-- Right: Minimalist & Elegant Pagination Navigation -->
    <nav class="inline-flex items-center gap-1 bg-white p-1 rounded-xl border border-gray-200/80 shadow-xs" aria-label="Pagination">
      <template v-for="(link, idx) in links" :key="idx">
        <!-- Previous Button -->
        <button
          v-if="isPrevious(link.label, idx)"
          type="button"
          :disabled="!link.url"
          @click="handleClick(link)"
          class="inline-flex items-center justify-center h-8 px-2.5 rounded-lg text-xs font-medium transition-all duration-150"
          :class="[
            link.url
              ? 'text-gray-600 hover:text-[#1E3A5F] hover:bg-gray-100 active:scale-95'
              : 'text-gray-300 cursor-not-allowed bg-transparent'
          ]"
          title="Previous"
          aria-label="Previous"
        >
          <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
          </svg>
          <span>Previous</span>
        </button>

        <!-- Next Button -->
        <button
          v-else-if="isNext(link.label, idx, links.length)"
          type="button"
          :disabled="!link.url"
          @click="handleClick(link)"
          class="inline-flex items-center justify-center h-8 px-2.5 rounded-lg text-xs font-medium transition-all duration-150"
          :class="[
            link.url
              ? 'text-gray-600 hover:text-[#1E3A5F] hover:bg-gray-100 active:scale-95'
              : 'text-gray-300 cursor-not-allowed bg-transparent'
          ]"
          title="Next"
          aria-label="Next"
        >
          <span>Next</span>
          <svg class="w-4 h-4 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
          </svg>
        </button>

        <!-- Dots (...) -->
        <span
          v-else-if="isDots(link.label)"
          class="inline-flex items-center justify-center w-8 h-8 text-xs font-medium text-gray-400"
        >
          &hellip;
        </span>

        <!-- Page Numbers -->
        <button
          v-else
          type="button"
          :disabled="link.active || !link.url"
          @click="handleClick(link)"
          class="inline-flex items-center justify-center min-w-[32px] h-8 px-2 rounded-lg text-xs font-semibold transition-all duration-150"
          :class="[
            link.active
              ? 'bg-[#1E3A5F] text-white shadow-xs scale-100'
              : link.url
              ? 'text-gray-700 hover:text-[#1E3A5F] hover:bg-gray-100 active:scale-95'
              : 'text-gray-300 cursor-not-allowed'
          ]"
        >
          {{ link.label }}
        </button>
      </template>
    </nav>
  </div>
</template>
