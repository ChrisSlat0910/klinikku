<script setup lang="ts">
import type { ApiResponse } from '~/utils/front-desk'
import { statusLabels } from '~/utils/staff-workspaces'

interface Verification {
  digital_code: string
  referring_clinic: { name: string } | null
  destination_facility: string
  destination_specialty: string
  urgency: string
  expires_at: string | null
}
const route = useRoute()
const baseURL = useRuntimeConfig().public.apiBaseUrl
const code = String(route.params.code)
useHead({ title: 'Verifikasi rujukan | Klinikku', meta: [
  { name: 'robots', content: 'noindex, nofollow' },
  { name: 'referrer', content: 'no-referrer' }
] })
const { data, error, status } = await useAsyncData('referral-verification', () =>
  $fetch<ApiResponse<Verification>>(`/api/public/referral/verify/${encodeURIComponent(code)}`, {
    baseURL, headers: { Accept: 'application/json' }
  }), { server: false, immediate: !!baseURL })
const example: Verification = { digital_code: 'RJK-CONTOH', referring_clinic: { name: 'Klinik Pratama Melati' }, destination_facility: 'Klinik Rujukan Demo', destination_specialty: 'Poli Umum', urgency: 'routine', expires_at: null }
const referral = computed(() => !baseURL && code === example.digital_code ? example : data.value?.data)
const message = computed(() => {
  if (!baseURL) return referral.value ? '' : 'Kode rujukan contoh tidak ditemukan.'
  if (error.value?.statusCode === 410) return 'Rujukan ini sudah kedaluwarsa.'
  if (error.value?.statusCode === 409) return 'Rujukan ini sudah digunakan.'
  if (error.value?.statusCode === 404) return 'Kode rujukan tidak ditemukan.'
  return error.value ? 'Verifikasi tidak dapat dimuat. Muat ulang halaman untuk mencoba lagi.' : ''
})
</script>

<template>
  <main class="staff-public public-tracking">
    <h1>Verifikasi rujukan</h1>
    <p
      v-if="!baseURL"
      class="staff-note"
    >
      Demo · Data contoh
    </p>
    <p
      v-if="status === 'pending'"
      role="status"
    >
      Memeriksa kode…
    </p>
    <p
      v-if="message"
      role="alert"
    >
      {{ message }}
    </p>
    <template v-if="referral">
      <p class="staff-note">
        Kode rujukan valid.
      </p>
      <dl class="desk-details staff-record-details">
        <div><dt>Kode rujukan</dt><dd>{{ referral.digital_code }}</dd></div>
        <div><dt>Perujuk</dt><dd>{{ referral.referring_clinic?.name ?? '—' }}</dd></div>
        <div><dt>Tujuan</dt><dd>{{ referral.destination_facility }}</dd></div>
        <div><dt>Layanan tujuan</dt><dd>{{ referral.destination_specialty }}</dd></div>
        <div><dt>Urgensi</dt><dd>{{ statusLabels[referral.urgency] ?? referral.urgency }}</dd></div>
      </dl>
    </template>
    <NuxtLink
      to="/verifikasi"
      class="desk-text-button"
    >Periksa kode lain</NuxtLink>
  </main>
</template>
