<script setup lang="ts">
import type { ApiResponse, QueueStatus } from '~/utils/front-desk'
import { statusText } from '~/utils/front-desk'

type Tracking = { queue_number: string, clinic_name: string, doctor_name: string, status: QueueStatus, waiting_ahead: number, estimated_wait_minutes: number }
const route = useRoute()
const baseURL = useRuntimeConfig().public.apiBaseUrl
const token = computed(() => String(route.params.token ?? ''))
const visibility = useDocumentVisibility()
const tracking = shallowRef<Tracking>()
const state = ref<'loading' | 'ready' | 'invalid' | 'closed' | 'offline'>('loading')
const busy = ref(false)
let revision = 0

useHead({ title: 'Status antrean | Klinikku', meta: [
  { name: 'robots', content: 'noindex, nofollow' },
  { name: 'referrer', content: 'no-referrer' }
] })

async function refresh() {
  if (busy.value) return
  const key = token.value
  if (!/^[a-zA-Z0-9-]{1,40}$/.test(key)) {
    state.value = 'invalid'
    return
  }
  if (!baseURL) {
    if (key === 'contoh') {
      tracking.value = { queue_number: 'A-025', clinic_name: 'Klinik Pratama Melati', doctor_name: 'dr. Maya Prameswari', status: 'waiting', waiting_ahead: 2, estimated_wait_minutes: 20 }
      state.value = 'ready'
    } else state.value = key === 'selesai' ? 'closed' : 'invalid'
    return
  }
  busy.value = true
  const request = ++revision
  try {
    const { data } = await $fetch<ApiResponse<Tracking>>(`/api/public/queue/${encodeURIComponent(key)}`, {
      baseURL, headers: { Accept: 'application/json' }, timeout: 8000, retry: 0
    })
    if (request !== revision) return
    tracking.value = data
    state.value = 'ready'
  } catch (error) {
    if (request !== revision) return
    const status = error && typeof error === 'object' && 'statusCode' in error ? error.statusCode : undefined
    state.value = status === 410 ? 'closed' : status === 404 ? 'invalid' : 'offline'
    if (state.value !== 'offline') tracking.value = undefined
  } finally {
    if (request === revision) busy.value = false
  }
}

const { pause, resume } = useIntervalFn(() => {
  if (state.value !== 'closed' && state.value !== 'invalid') void refresh()
}, 10_000, { immediate: false })
onMounted(() => {
  void refresh()
  if (baseURL && visibility.value === 'visible') resume()
})
watch(visibility, (value) => {
  if (baseURL && value === 'visible') {
    void refresh()
    resume()
  } else pause()
})
watch(token, () => {
  revision++
  busy.value = false
  state.value = 'loading'
  tracking.value = undefined
  void refresh()
})
</script>

<template>
  <main class="staff-public public-tracking">
    <div class="desk-wordmark">
      <span class="desk-mark"><UIcon name="i-lucide-cross" /></span> Klinikku
    </div>
    <h1>Status antrean</h1>
    <p
      v-if="!baseURL"
      class="staff-note"
    >
      Demo · Data contoh
    </p>
    <p
      v-if="state === 'loading'"
      role="status"
    >
      Memuat status antrean…
    </p>
    <p
      v-else-if="state === 'invalid'"
      role="status"
    >
      Tautan antrean tidak ditemukan. Periksa kembali tautan dari klinik.
    </p>
    <p
      v-else-if="state === 'closed'"
      role="status"
    >
      Antrean ini telah ditutup. Hubungi klinik bila masih membutuhkan bantuan.
    </p>
    <p
      v-else-if="state === 'offline'"
      class="desk-error"
      role="status"
    >
      Koneksi terganggu. {{ tracking ? 'Menampilkan status terakhir.' : 'Status belum bisa dimuat.' }}
    </p>
    <section
      v-if="tracking"
      class="public-ticket"
      :data-tone="statusTone(tracking.status)"
      aria-live="polite"
    >
      <p>{{ tracking.clinic_name }} · {{ tracking.doctor_name }}</p>
      <strong>{{ tracking.queue_number }}</strong>
      <p>{{ statusText[tracking.status] }}</p>
      <dl v-if="tracking.status === 'waiting'">
        <div><dt>Antrean di depan</dt><dd>{{ tracking.waiting_ahead }}</dd></div>
        <div><dt>Perkiraan tunggu</dt><dd>{{ tracking.estimated_wait_minutes }} menit</dd></div>
      </dl>
      <p v-if="tracking.status === 'called'">
        Silakan menuju area pemeriksaan.
      </p>
    </section>
    <button
      v-if="baseURL && (tracking || state === 'offline')"
      type="button"
      class="desk-button secondary"
      :disabled="busy"
      @click="refresh"
    >
      <UIcon name="i-lucide-refresh-cw" /> Muat ulang
    </button>
  </main>
</template>
