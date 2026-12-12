<script setup lang="ts">
import type { RouteLocationRaw } from 'vue-router'
import { NuxtLink } from '#components'

defineProps<{
  title: string
  description?: string
  preview?: string
  status?: string
  tone?: string
  icon?: string
  marker?: string
  current?: boolean
  to?: RouteLocationRaw
}>()
</script>

<template>
  <component
    :is="to ? NuxtLink : 'button'"
    :to="to"
    :type="to ? undefined : 'button'"
    class="mobile-work-card"
    :aria-current="current ? 'true' : undefined"
    :data-tone="tone"
  >
    <span
      v-if="marker || icon"
      class="mobile-work-mark"
      aria-hidden="true"
    >
      <span v-if="marker">{{ marker }}</span>
      <UIcon
        v-else-if="icon"
        :name="icon"
      />
    </span>
    <span class="mobile-work-copy">
      <strong>{{ title }}</strong>
      <small v-if="description">{{ description }}</small>
    </span>
    <span
      v-if="status"
      class="mobile-work-status"
    >{{ status }}</span>
    <UIcon
      class="mobile-work-chevron"
      name="i-lucide-chevron-right"
      aria-hidden="true"
    />
    <small
      v-if="preview"
      class="mobile-work-preview"
    >{{ preview }}</small>
  </component>
</template>
