<script setup lang="ts">
import { id } from '@nuxt/ui/locale'

useHead({ htmlAttrs: { lang: 'id' } })
useSeoMeta({
  title: 'Klinikku | Ruang kerja staf',
  description: 'Ruang kerja staf Klinikku untuk antrean, pasien, dan janji temu.'
})
</script>

<template>
  <UApp :locale="id">
    <NuxtPage />
  </UApp>
</template>
