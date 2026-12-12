<script setup lang="ts">
import type { RouteLocationRaw } from 'vue-router'
import { NuxtLink } from '#components'

type Destination = { id: string, label: string, icon: string, group?: string, to?: RouteLocationRaw }
const props = defineProps<{
  items: Destination[]
  priority: readonly string[]
  active: string
  busy?: boolean
}>()
const emit = defineEmits<{ select: [id: string] }>()
const slots = useSlots()
const open = ref(false)
const reducedMotion = usePreferredReducedMotion()
const sorted = computed(() => {
  const priority = props.priority.flatMap(id => props.items.filter(item => item.id === id))
  return priority.concat(props.items.filter(item => !props.priority.includes(item.id)))
})
const primary = computed(() => sorted.value.slice(0, sorted.value.length > 5 || slots.secondary ? 4 : 5))
const isSecondary = computed(() => !primary.value.some(item => item.id === props.active))
const groups = computed(() => [...new Set(props.items.map(item => item.group ?? ''))].map(group => ({
  name: group,
  items: props.items.filter(item => (item.group ?? '') === group)
})))

function select(item: Destination) {
  open.value = false
  if (!item.to) emit('select', item.id)
}

watch(() => props.active, () => {
  open.value = false
})
</script>

<template>
  <nav
    class="workspace-touch-nav"
    aria-label="Navigasi utama"
  >
    <component
      :is="item.to ? NuxtLink : 'button'"
      v-for="item in primary"
      :key="item.id"
      :to="item.to"
      :type="item.to ? undefined : 'button'"
      :disabled="item.to ? undefined : busy"
      class="touch-destination"
      :aria-current="active === item.id ? 'page' : undefined"
      @click="select(item)"
    >
      <span class="touch-destination-icon"><UIcon :name="item.icon" /></span>
      <span>{{ item.label }}</span>
    </component>
    <UModal
      v-if="items.length > primary.length || $slots.secondary"
      v-model:open="open"
      title="Lainnya"
      :transition="reducedMotion !== 'reduce'"
      :ui="{ content: 'workspace-panel-sheet workspace-menu-sheet' }"
    >
      <button
        type="button"
        class="touch-destination"
        :aria-current="isSecondary ? 'page' : undefined"
      >
        <span class="touch-destination-icon"><UIcon name="i-lucide-ellipsis" /></span>
        <span>Lainnya</span>
      </button>
      <template #body>
        <div
          v-for="group in groups"
          :key="group.name"
          class="touch-menu-group"
        >
          <h3 v-if="group.name">
            {{ group.name }}
          </h3>
          <component
            :is="item.to ? NuxtLink : 'button'"
            v-for="item in group.items"
            :key="item.id"
            :to="item.to"
            :type="item.to ? undefined : 'button'"
            :disabled="item.to ? undefined : busy"
            :aria-current="active === item.id ? 'page' : undefined"
            class="touch-menu-item"
            @click="select(item)"
          >
            <UIcon :name="item.icon" />
            <span>{{ item.label }}</span>
            <UIcon name="i-lucide-chevron-right" />
          </component>
        </div>
        <div
          v-if="$slots.secondary"
          class="touch-menu-group touch-menu-secondary"
        >
          <slot name="secondary" />
        </div>
      </template>
    </UModal>
  </nav>
</template>
