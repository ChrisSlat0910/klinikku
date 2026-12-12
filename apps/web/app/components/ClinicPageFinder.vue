<script setup lang="ts">
import type { DashboardLink } from '~/utils/clinic-dashboard'

const props = defineProps<{ links: DashboardLink[] }>()
const route = useRoute()
const search = ref('')
const menu = ref<HTMLDetailsElement>()
const trigger = ref<HTMLElement>()
const input = ref<HTMLInputElement>()

const pages = computed(() => [
  { view: 'dashboard', label: 'Ringkasan', icon: 'i-lucide-layout-dashboard' },
  ...props.links
].filter(page => page.label.toLocaleLowerCase('id').includes(search.value.trim().toLocaleLowerCase('id'))))

function close(restoreFocus = false) {
  if (menu.value) menu.value.open = false
  search.value = ''
  if (restoreFocus) trigger.value?.focus()
}

watch(() => route.fullPath, () => close())
</script>

<template>
  <details
    ref="menu"
    class="clinic-page-finder"
    @toggle="menu?.open && input?.focus()"
    @keydown.esc.stop.prevent="close(true)"
    @focusout="!menu?.contains($event.relatedTarget as Node | null) && close()"
  >
    <summary ref="trigger">
      <UIcon name="i-lucide-search" /> <span>Cari menu</span>
    </summary>
    <div class="clinic-page-finder-results">
      <input
        ref="input"
        v-model="search"
        type="search"
        placeholder="Misalnya, janji temu"
        aria-label="Cari menu staf"
      >
      <NuxtLink
        v-for="page in pages"
        :key="page.view"
        :to="{ query: { demo: route.query.demo, view: page.view } }"
        @click="close()"
      >
        <UIcon :name="page.icon" /> {{ page.label }}
      </NuxtLink>
      <p v-if="!pages.length">
        Menu tidak ditemukan.
      </p>
    </div>
  </details>
</template>
