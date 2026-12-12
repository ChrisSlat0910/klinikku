<script setup lang="ts">
import type { Desk } from '~/utils/staff-workspaces'
import { workspaceError } from '~/utils/staff-workspaces'

const props = defineProps<{ desk: Desk }>()
const task = ref<'reminder-draft' | 'daily-report'>('daily-report')
const scheduledAt = ref('')
const context = reactive({ total_patients: 0, completed_queues: 0, revenue: 0 })
const busy = ref(false)
const error = ref('')
const draft = ref('')

async function generate() {
  if (busy.value) return
  busy.value = true
  error.value = ''
  draft.value = ''
  try {
    const result = await props.desk.api<{ draft: string }>('/ai/generate', {
      method: 'POST',
      body: { task: task.value, context: task.value === 'daily-report' ? context : { scheduled_at: scheduledAt.value.replace('T', ' ') } }
    })
    draft.value = result.data.draft
  } catch (failure) {
    error.value = workspaceError(failure)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <header class="desk-heading">
    <h1>Asisten klinik</h1>
  </header>
  <form
    class="desk-form staff-card staff-form-narrow"
    @submit.prevent="generate"
  >
    <label class="desk-field">Jenis draf
      <select v-model="task"><option value="daily-report">Ringkasan harian</option><option value="reminder-draft">Pengingat janji temu</option></select>
    </label>
    <template v-if="task === 'daily-report'">
      <label class="desk-field">Jumlah kunjungan <input
        v-model.number="context.total_patients"
        required
        type="number"
        min="0"
      ></label>
      <label class="desk-field">Kunjungan selesai <input
        v-model.number="context.completed_queues"
        required
        type="number"
        min="0"
        :max="context.total_patients"
      ></label>
      <label class="desk-field">Pendapatan (Rp) <input
        v-model.number="context.revenue"
        required
        type="number"
        min="0"
        step="0.01"
      ></label>
    </template>
    <label
      v-else
      class="desk-field"
    >Jadwal kunjungan <input
      v-model="scheduledAt"
      type="datetime-local"
      required
    ></label>
    <button
      type="submit"
      class="desk-button primary"
      :disabled="busy"
    >
      {{ busy ? 'Membuat draf…' : 'Buat draf' }}
    </button>
    <p
      v-if="error"
      class="desk-error"
      role="alert"
    >
      {{ error }}
    </p>
  </form>
  <section
    v-if="draft"
    class="staff-card"
  >
    <h2>Draf</h2>
    <p class="staff-note">
      Tinjau draf sebelum digunakan.
    </p>
    <p class="staff-generated-draft">
      {{ draft }}
    </p>
  </section>
</template>
