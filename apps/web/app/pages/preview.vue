<script setup lang="ts">
import { platformActors } from '~/utils/platform-preview'
import { clinicPreviewRoles } from '~/utils/clinic-preview'

const demo = !useRuntimeConfig().public.apiBaseUrl
const publicViews = [
  { to: '/q/contoh', label: 'Pelacakan antrean', icon: 'i-lucide-ticket' },
  { to: '/display/demo/1', label: 'Layar panggilan', icon: 'i-lucide-monitor' },
  { to: '/verifikasi/RJK-CONTOH', label: 'Verifikasi rujukan', icon: 'i-lucide-file-check' },
  { to: '/bantuan?sebagai=klinik', label: 'Bantuan untuk klinik', icon: 'i-lucide-life-buoy' },
  { to: '/bantuan?sebagai=pasien', label: 'Bantuan untuk pasien', icon: 'i-lucide-message-square-text' }
]
useHead({ title: 'Demo Klinikku', meta: [{ name: 'robots', content: 'noindex, nofollow' }] })
</script>

<template>
  <main class="preview-web">
    <header>
      <NuxtLink
        to="/"
        class="desk-wordmark"
      ><span class="desk-mark"><UIcon name="i-lucide-cross" /></span> Klinikku</NuxtLink>
      <NuxtLink
        v-if="!demo"
        to="/"
        class="desk-button secondary"
      >Masuk sebagai staf</NuxtLink>
    </header>
    <div class="preview-intro desk-banner">
      <h1 class="desk-arrival">
        Demo Klinikku
      </h1>
      <p
        v-if="demo"
        class="staff-note"
      >
        Pilih peran atau halaman. Demo memakai data contoh dan bisa dibuka tanpa login.
      </p>
      <p v-else>
        Versi ini terhubung ke data klinik. Masuk dengan akun staf untuk melanjutkan.
      </p>
    </div>
    <div
      v-if="demo"
      class="preview-grid"
    >
      <section class="clinic-dashboard-panel">
        <div class="clinic-dashboard-panel-header">
          <h2>Web staf klinik</h2>
        </div>
        <ul class="clinic-dashboard-list clinic-dashboard-links">
          <li
            v-for="(item, role) in clinicPreviewRoles"
            :key="role"
          >
            <NuxtLink :to="{ path: '/', query: { demo: role } }"><UIcon :name="item.icon" /> {{ item.label }} <UIcon name="i-lucide-chevron-right" /></NuxtLink>
          </li>
        </ul>
      </section>
      <section class="clinic-dashboard-panel">
        <div class="clinic-dashboard-panel-header">
          <h2>Panel platform</h2>
        </div>
        <ul class="clinic-dashboard-list clinic-dashboard-links">
          <li
            v-for="(item, role) in platformActors"
            :key="role"
          >
            <NuxtLink :to="{ path: '/platform', query: { role } }"><UIcon name="i-lucide-briefcase-business" /> {{ item.label }} <UIcon name="i-lucide-chevron-right" /></NuxtLink>
          </li>
        </ul>
      </section>
      <section class="clinic-dashboard-panel">
        <div class="clinic-dashboard-panel-header">
          <h2>Halaman publik</h2>
        </div>
        <ul class="clinic-dashboard-list clinic-dashboard-links">
          <li
            v-for="item in publicViews"
            :key="item.to"
          >
            <NuxtLink :to="item.to"><UIcon :name="item.icon" /> {{ item.label }} <UIcon name="i-lucide-chevron-right" /></NuxtLink>
          </li>
        </ul>
      </section>
    </div>
    <NuxtLink
      v-else
      to="/verifikasi"
      class="desk-text-button"
    >Verifikasi rujukan</NuxtLink>
  </main>
</template>
