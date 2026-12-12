<script setup lang="ts">
import type { Desk, Entry } from '~/utils/staff-workspaces'
import { money, relationName, textValue, workspaceError } from '~/utils/staff-workspaces'

interface Daily {
  total_patients: number
  completed_queues: number
  pending_queues: number
  revenue: number
  by_doctor: { doctor_id: number, doctor: { name: string }, total: number }[]
}
const props = defineProps<{ desk: Desk }>()
const date = ref(props.desk.clinicDate())
const start = ref(date.value.slice(0, 8) + '01')
const end = ref(date.value)
const month = ref(date.value.slice(0, 7))
const report = shallowRef<Daily>()
const busy = ref(false)
const error = ref('')
const exportBusy = ref(false)
const exportError = ref('')
const maxVisits = computed(() => Math.max(1, ...(report.value?.by_doctor ?? []).map(row => row.total)))
let request = 0

async function load() {
  const current = ++request
  const day = date.value
  report.value = undefined
  error.value = ''
  if (!day) {
    busy.value = false
    return
  }
  busy.value = true
  try {
    const { data } = await props.desk.api<Daily>('/reports/daily', { query: { date: day } })
    if (current === request) report.value = data
  } catch (failure) {
    if (current === request) error.value = workspaceError(failure)
  } finally {
    if (current === request) busy.value = false
  }
}

function download(filename: string, header: string[], rows: unknown[][]) {
  const escapeCell = (value: unknown) => {
    const plain = value == null ? '' : String(value)
    const safe = /^[\s]*[=+@-]|^[\t\r\n]/.test(plain) ? '\'' + plain : plain
    return '"' + safe.replaceAll('"', '""') + '"'
  }
  const csv = [header, ...rows].map(row => row.map(escapeCell).join(',')).join('\r\n')
  const url = URL.createObjectURL(new Blob(['\uFEFF', csv], { type: 'text/csv;charset=utf-8;' }))
  const link = document.createElement('a')
  link.href = url
  link.download = filename
  link.click()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}

async function exportReport(kind: 'billing' | 'bpjs') {
  if (exportBusy.value) return
  exportBusy.value = true
  exportError.value = ''
  try {
    if (kind === 'billing') {
      const { data } = await props.desk.api<{ invoices: Entry[] }>('/reports/export', { query: { start_date: start.value, end_date: end.value } })
      download(`pembayaran-${start.value}-${end.value}.csv`, ['Tagihan', 'Pasien', 'Tanggal bayar', 'Total', 'Metode'],
        data.invoices.map(row => [row.invoice_number, relationName(row.patient), row.paid_at, row.total, row.payment_method]))
    } else {
      const { data } = await props.desk.api<{ records: Entry[] }>('/reports/bpjs', { query: { month: month.value } })
      download(`bpjs-${month.value}.csv`, ['NIK', 'Pasien', 'Tanggal lahir', 'ICD-10', 'Diagnosis', 'Tanggal kunjungan'],
        data.records.map(row => [row.nik, row.patient_name, row.dob, row.icd10_code, row.diagnosis_name, row.visit_date]))
    }
  } catch (failure) {
    exportError.value = workspaceError(failure)
  } finally {
    exportBusy.value = false
  }
}

onMounted(load)
watch(date, load)
</script>

<template>
  <header class="desk-heading">
    <h1>Laporan klinik</h1>
  </header>
  <div class="desk-toolbar">
    <label class="desk-inline-field">Tanggal <input
      v-model="date"
      type="date"
      required
    ></label>
  </div>
  <p
    v-if="busy"
    class="staff-note"
    role="status"
  >
    Memuat laporan…
  </p>
  <p
    v-if="error"
    class="desk-error"
    role="alert"
  >
    {{ error }} <button
      type="button"
      class="desk-text-button"
      @click="load"
    >
      Coba lagi
    </button>
  </p>
  <template v-if="report">
    <dl class="staff-metrics">
      <div><dt>Total kunjungan</dt><dd>{{ report.total_patients }}</dd></div>
      <div><dt>Kunjungan selesai</dt><dd>{{ report.completed_queues }}</dd></div>
      <div><dt>Kunjungan belum selesai</dt><dd>{{ report.pending_queues }}</dd></div>
      <div><dt>Pendapatan</dt><dd>{{ money(report.revenue) }}</dd></div>
    </dl>
    <section class="staff-card">
      <h2>Kunjungan per dokter</h2>
      <p
        v-if="!report.by_doctor.length"
        class="staff-note"
      >
        Belum ada kunjungan pada tanggal ini.
      </p>
      <ul
        v-else
        class="staff-visit-bars"
      >
        <li
          v-for="doctor in report.by_doctor"
          :key="doctor.doctor_id"
        >
          <span>{{ textValue(doctor.doctor?.name) }}</span>
          <meter
            aria-hidden="true"
            :value="doctor.total"
            :max="maxVisits"
          />
          <strong>{{ doctor.total }}</strong>
        </li>
      </ul>
    </section>
  </template>
  <section
    v-if="desk.can('report.export')"
    class="staff-card"
  >
    <h2>Ekspor laporan</h2>
    <form
      class="staff-inline-form"
      @submit.prevent="exportReport('billing')"
    >
      <label class="desk-inline-field">Mulai <input
        v-model="start"
        type="date"
        required
        :max="end"
      ></label>
      <label class="desk-inline-field">Sampai <input
        v-model="end"
        type="date"
        required
        :min="start"
      ></label>
      <button
        type="submit"
        class="desk-button secondary"
        :disabled="exportBusy"
      >
        <UIcon name="i-lucide-download" /> Pembayaran CSV
      </button>
    </form>
    <form
      v-if="desk.staff.value?.clinic.feature_flags.bpjs_reporting"
      class="staff-inline-form"
      @submit.prevent="exportReport('bpjs')"
    >
      <label class="desk-inline-field">Bulan <input
        v-model="month"
        type="month"
        required
      ></label>
      <button
        type="submit"
        class="desk-button secondary"
        :disabled="exportBusy"
      >
        <UIcon name="i-lucide-download" /> BPJS CSV
      </button>
    </form>
    <p
      v-if="exportError"
      class="desk-error"
      role="alert"
    >
      {{ exportError }}
    </p>
  </section>
</template>
