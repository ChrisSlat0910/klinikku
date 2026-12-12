<script setup lang="ts">
import type { ApiResponse } from '~/utils/front-desk'

interface DisplayQueue {
  doctor_name: string
  now_serving: { queue_number: string } | null
  next_queue: { queue_number: string, position: number }[]
}

const route = useRoute()
const baseURL = useRuntimeConfig().public.apiBaseUrl
const visibility = useDocumentVisibility()
const result = shallowRef<DisplayQueue | undefined>(!baseURL && route.params.clinic === 'demo' && route.params.doctor === '1'
  ? {
      doctor_name: 'dr. Maya Prameswari', now_serving: { queue_number: 'A-024' },
      next_queue: [{ queue_number: 'A-025', position: 1 }, { queue_number: 'A-028', position: 2 }]
    }
  : undefined)
const failed = ref(false)
const busy = ref(false)
const request = `/api/public/display/${encodeURIComponent(String(route.params.clinic))}/${encodeURIComponent(String(route.params.doctor))}`

useHead({ title: 'Layar antrean | Klinikku', meta: [{ name: 'robots', content: 'noindex, nofollow' }] })

async function refresh() {
  if (!baseURL || busy.value) return
  busy.value = true
  try {
    const response = await $fetch<ApiResponse<DisplayQueue>>(request, { baseURL, headers: { Accept: 'application/json' }, timeout: 8000 })
    result.value = response.data
    failed.value = false
  } catch {
    failed.value = true
  } finally {
    busy.value = false
  }
}

const { pause, resume } = useIntervalFn(refresh, 10_000, { immediate: false, immediateCallback: true })
onMounted(() => {
  if (visibility.value === 'visible') resume()
})
watch(visibility, state => state === 'visible' ? resume() : pause())
</script>

<template>
  <main class="staff-display">
    <header>
      <div class="desk-wordmark">
        <span class="desk-mark"><UIcon name="i-lucide-cross" /></span> Klinikku
      </div>
      <h1>Layar antrean</h1>
      <p v-if="result">
        {{ result.doctor_name }}
      </p>
    </header>
    <p
      v-if="!baseURL"
      class="staff-note"
    >
      {{ result ? 'Demo · Data contoh' : 'Layar antrean tidak ditemukan.' }}
    </p>
    <p
      v-else-if="failed"
      role="status"
    >
      Koneksi terganggu. {{ result ? 'Menampilkan data terakhir.' : 'Mencoba menyambung kembali.' }}
    </p>
    <p
      v-else-if="!result"
      role="status"
    >
      Memuat antrean…
    </p>
    <div
      v-if="result"
      class="staff-display-grid"
    >
      <section aria-live="polite">
        <h2>Sedang dipanggil</h2>
        <strong>{{ result.now_serving?.queue_number ?? '—' }}</strong>
      </section>
      <section>
        <h2>Berikutnya</h2>
        <ol v-if="result.next_queue.length">
          <li
            v-for="item in result.next_queue"
            :key="item.position"
          >
            {{ item.queue_number }}
          </li>
        </ol>
        <p v-else>
          Belum ada antrean.
        </p>
      </section>
    </div>
  </main>
</template>
