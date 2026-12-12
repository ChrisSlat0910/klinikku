<script setup lang="ts">
import type { Appointment } from '~/utils/front-desk'
import type { Desk } from '~/utils/staff-workspaces'
import { statusTone } from '~/utils/status-tone'

const props = defineProps<{ desk: Desk, date: string, doctor: number }>()
const emit = defineEmits<{ day: [date: string], list: [date: string] }>()
const selected = ref<Appointment>()
const open = ref(false)
const loading = ref(false)
const failed = ref(false)
const reload = ref(0)
const fetched = ref<Appointment[]>([])
const zone = computed(() => props.desk.staff.value?.clinic.timezone ?? 'Asia/Jakarta')
const today = computed(() => props.desk.clinicDate())
const scale = 1.15
const dayFormat = new Intl.DateTimeFormat('id-ID', { weekday: 'short', timeZone: 'UTC' })
const dateFormat = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' })
const localClock = computed(() => new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone: zone.value }))
const zoneLabels: Record<string, string> = { 'Asia/Jakarta': 'WIB', 'Asia/Makassar': 'WITA', 'Asia/Jayapura': 'WIT' }
const zoneLabel = computed(() => zoneLabels[zone.value] ?? zone.value)

function shift(day: string, amount: number) {
  const utc = new Date(`${day}T00:00:00Z`)
  utc.setUTCDate(utc.getUTCDate() + amount)
  return utc.toISOString().slice(0, 10)
}

const first = computed(() => {
  const day = props.date || today.value
  return shift(day, -((new Date(`${day}T00:00:00Z`).getUTCDay() + 6) % 7))
})
const days = computed(() => Array.from({ length: 7 }, (_, index) => shift(first.value, index)))
const rows = computed(() => (props.desk.demo ? props.desk.appointments.value : fetched.value)
  .filter(row => (!props.doctor || row.doctor?.id === props.doctor) && days.value.includes(props.desk.clinicDate(Date.parse(row.scheduled_at)))))

function minute(value: string | number) {
  const [hour = 0, min = 0] = localClock.value.format(new Date(value)).split(':').map(Number)
  return hour * 60 + min
}

const firstHour = computed(() => Math.min(8, ...rows.value.map(row => Math.floor(minute(row.scheduled_at) / 60))))
const endHour = computed(() => Math.min(24, Math.max(17, ...rows.value.map(row => Math.ceil((minute(row.scheduled_at) + row.duration_minutes) / 60)))))
const hours = computed(() => Array.from({ length: endHour.value - firstHour.value }, (_, index) => firstHour.value + index))
const nowTop = computed(() => (minute(props.desk.now.value) - firstHour.value * 60) * scale)
const gridHeight = computed(() => hours.value.length * 60 * scale)
const schedules = computed(() => days.value.map((day) => {
  const entries = rows.value.filter(row => props.desk.clinicDate(Date.parse(row.scheduled_at)) === day)
    .sort((a, b) => Date.parse(a.scheduled_at) - Date.parse(b.scheduled_at))
  const laneEnds: number[] = []
  return entries.map((row) => {
    const top = (minute(row.scheduled_at) - firstHour.value * 60) * scale
    const height = Math.min(Math.max(34, row.duration_minutes * scale), gridHeight.value - top)
    const available = laneEnds.findIndex(end => end <= top)
    const lane = available < 0 ? laneEnds.length : available
    laneEnds[lane] = top + height
    return { row, top, height, lane, lanes: laneEnds }
  })
}))

watch([first, () => props.doctor, reload], async ([, doctor], _, onCleanup) => {
  if (props.desk.demo) return
  let stale = false
  onCleanup(() => {
    stale = true
  })
  loading.value = true
  failed.value = false
  try {
    const results = await Promise.all(days.value.map(date => props.desk.pages<Appointment>('/appointments', {
      date, ...(doctor ? { doctor_id: doctor } : {})
    })))
    if (!stale) fetched.value = results.flat()
  } catch {
    if (!stale) failed.value = true
  } finally {
    if (!stale) loading.value = false
  }
}, { immediate: true })

function status(row: Appointment) {
  if (row.queue_item_id && row.status === 'confirmed') return 'Sudah masuk antrean'
  return { confirmed: 'Terkonfirmasi', completed: 'Selesai', cancelled: 'Dibatalkan', no_show: 'Tidak hadir' }[row.status]
}

function time(row: Appointment) {
  return `${localClock.value.format(new Date(row.scheduled_at))}–${localClock.value.format(new Date(Date.parse(row.scheduled_at) + row.duration_minutes * 60000))}`
}
</script>

<template>
  <section
    class="appointment-calendar desk-reveal"
    aria-label="Kalender janji temu"
    :aria-busy="loading"
  >
    <header class="appointment-calendar-toolbar">
      <div class="appointment-calendar-pager">
        <button
          type="button"
          class="desk-icon-button"
          aria-label="Pekan sebelumnya"
          @click="emit('day', shift(first, -7))"
        >
          <UIcon name="i-lucide-chevron-left" />
        </button>
        <strong>{{ dateFormat.formatRange(new Date(days[0]! + 'T00:00:00Z'), new Date(days[6]! + 'T00:00:00Z')) }}</strong>
        <button
          type="button"
          class="desk-icon-button"
          aria-label="Pekan berikutnya"
          @click="emit('day', shift(first, 7))"
        >
          <UIcon name="i-lucide-chevron-right" />
        </button>
      </div>
      <p class="staff-note">
        {{ loading ? 'Memuat janji temu…' : `${rows.length} janji temu pekan ini` }}
      </p>
      <div class="appointment-calendar-pager">
        <button
          type="button"
          class="desk-button secondary"
          @click="emit('day', today)"
        >
          Hari ini
        </button>
        <button
          type="button"
          class="desk-icon-button refresh"
          aria-label="Muat ulang kalender"
          :disabled="loading"
          @click="reload++"
        >
          <UIcon name="i-lucide-refresh-cw" />
        </button>
      </div>
    </header>
    <p
      v-if="failed"
      class="desk-error appointment-calendar-message"
      role="alert"
    >
      Kalender gagal dimuat. Gunakan tombol muat ulang untuk mencoba lagi.
    </p>
    <div
      class="appointment-calendar-scroll"
      tabindex="0"
      aria-label="Jadwal tujuh hari"
    >
      <div
        class="appointment-calendar-grid"
        :style="{ '--hour-size': `${scale * 60}px`, '--grid-height': `${gridHeight}px` }"
      >
        <div class="appointment-calendar-day">
          {{ zoneLabel }}
        </div>
        <div
          v-for="day in days"
          :key="day"
          class="appointment-calendar-day"
          :data-today="day === today"
        >
          <span>{{ dayFormat.format(new Date(day + 'T00:00:00Z')) }}</span>
          <strong>{{ Number(day.slice(-2)) }}</strong>
        </div>
        <div class="appointment-calendar-axis">
          <span
            v-for="hour in hours"
            :key="hour"
          >{{ String(hour).padStart(2, '0') }}.00</span>
        </div>
        <div
          v-for="(day, index) in days"
          :key="`schedule-${day}`"
          class="appointment-calendar-column"
          :data-today="day === today"
        >
          <span
            v-if="day === today && nowTop >= 0 && nowTop < gridHeight"
            class="appointment-calendar-now"
            :style="{ top: `${nowTop}px` }"
            aria-hidden="true"
          />
          <button
            v-for="{ row, top, height, lane, lanes } in schedules[index]"
            :key="row.id"
            type="button"
            class="appointment-calendar-event"
            :data-tone="statusTone(row.status)"
            :style="{ top: `${top}px`, height: `${height}px`, left: `calc(${100 * lane / lanes.length}% + 3px)`, width: `calc(${100 / lanes.length}% - 6px)` }"
            :aria-label="`${time(row)}, ${row.patient?.name ?? 'Pasien'}, ${status(row)}`"
            @click="selected = row; open = true"
          >
            <span>{{ time(row) }}</span>
            <strong>{{ row.patient?.name ?? 'Pasien' }}</strong>
            <span
              v-if="height >= 49"
              class="appointment-event-status"
            >{{ status(row) }}</span>
          </button>
        </div>
      </div>
    </div>
  </section>
  <StaffActionPanel
    v-if="selected"
    v-model:open="open"
    :title="selected.patient?.name ?? 'Janji temu'"
  >
    <dl class="desk-details staff-record-details">
      <div><dt>Waktu</dt><dd>{{ time(selected) }} {{ zoneLabel }}</dd></div>
      <div><dt>Dokter</dt><dd>{{ selected.doctor?.name ?? '—' }}</dd></div>
      <div><dt>Status</dt><dd>{{ status(selected) }}</dd></div>
    </dl>
    <button
      type="button"
      class="desk-button secondary"
      @click="open = false; emit('list', desk.clinicDate(Date.parse(selected!.scheduled_at)))"
    >
      Buka daftar pada tanggal ini
    </button>
  </StaffActionPanel>
</template>
