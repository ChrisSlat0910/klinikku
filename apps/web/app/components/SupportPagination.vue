<script setup lang="ts">
import type { SupportPageMeta } from '~/composables/useSupportApi'

defineProps<{ meta: SupportPageMeta | null, busy: boolean, label: string }>()
defineEmits<{ page: [number] }>()
</script>

<template>
  <nav
    v-if="meta && meta.last_page > 1"
    class="staff-action-row support-pagination"
    :aria-label="label"
  >
    <button
      type="button"
      class="desk-button secondary"
      :disabled="busy || meta.current_page <= 1"
      @click="$emit('page', meta.current_page - 1)"
    >
      Sebelumnya
    </button>
    <span>Halaman {{ meta.current_page }} dari {{ meta.last_page }}</span>
    <button
      type="button"
      class="desk-button secondary"
      :disabled="busy || meta.current_page >= meta.last_page"
      @click="$emit('page', meta.current_page + 1)"
    >
      Berikutnya
    </button>
  </nav>
</template>
