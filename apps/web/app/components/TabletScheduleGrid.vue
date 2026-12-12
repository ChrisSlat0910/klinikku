<script setup lang="ts">
import type { Appointment } from '~/utils/front-desk'

const props = defineProps<{
  items: Appointment[]
  time: (value: string | number) => string
  status: (item: Appointment) => string
  loading?: boolean
}>()
defineEmits<{ inspect: [item: Appointment] }>()

const windowLength = 120
const lastStart = 24 * 60 - windowLength
const entries = computed(() => props.items.map((item) => {
  const [hour = 0, minute = 0] = props.time(item.scheduled_at).split(/[.:]/).map(Number)
  return { item, minute: hour * 60 + minute }
}).sort((a, b) => a.minute - b.minute))
const firstStart = computed(() => Math.min(lastStart, Math.floor((entries.value[0]?.minute ?? 480) / 30) * 30))
const requestedStart = ref<number>()
const start = computed(() => {
  const requested = requestedStart.value
  return requested !== undefined && entries.value.some(entry => entry.minute >= requested && entry.minute < requested + windowLength)
    ? requested
    : firstStart.value
})
const end = computed(() => start.value + windowLength)
const visible = computed(() => entries.value.filter(entry => entry.minute >= start.value && entry.minute < end.value))
const earlier = computed(() => entries.value.filter(entry => entry.minute < start.value).at(-1))
const later = computed(() => entries.value.find(entry => entry.minute >= end.value))
const ticks = computed(() => Array.from({ length: 4 }, (_, index) => start.value + index * 30))
watch(firstStart, () => {
  requestedStart.value = undefined
})

function show(minute: number) {
  requestedStart.value = Math.min(lastStart, Math.floor(minute / 30) * 30)
}

function clock(minute: number) {
  return `${String(Math.floor(minute / 60)).padStart(2, '0')}.${String(minute % 60).padStart(2, '0')}`
}
</script>

<template>
  <div
    v-if="visible.length"
    class="tablet-schedule-grid"
  >
    <div
      class="tablet-schedule-scale"
      aria-hidden="true"
    >
      <span><UIcon name="i-lucide-clock-3" /></span>
      <span
        v-for="tick in ticks"
        :key="tick"
      >{{ clock(tick) }}</span>
    </div>
    <ol class="tablet-schedule-lanes">
      <li
        v-for="{ item, minute } in visible"
        :key="item.id"
      >
        <time :datetime="item.scheduled_at">{{ time(item.scheduled_at) }}</time>
        <div class="tablet-schedule-track">
          <button
            type="button"
            class="tablet-schedule-event"
            :data-state="item.queue_item_id && item.status === 'confirmed' ? 'checked-in' : item.status"
            :style="{ '--slot-start': `${(minute - start) / windowLength * 100}%`, '--slot-duration': `${Math.min(item.duration_minutes, end - minute) / windowLength * 100}%` }"
            @click="$emit('inspect', item)"
          >
            <strong>{{ item.patient?.name || 'Pasien' }}</strong>
            <small>{{ item.doctor?.name || 'Dokter belum ditentukan' }}</small>
            <span>{{ status(item) }}</span>
          </button>
        </div>
      </li>
    </ol>
    <div
      v-if="earlier || later"
      class="tablet-schedule-pager"
    >
      <button
        type="button"
        class="desk-text-button"
        :disabled="!earlier"
        @click="earlier && show(earlier.minute)"
      >
        <UIcon name="i-lucide-chevron-left" /> Jadwal sebelumnya
      </button>
      <button
        type="button"
        class="desk-text-button"
        :disabled="!later"
        @click="later && show(later.minute)"
      >
        Jadwal berikutnya <UIcon name="i-lucide-chevron-right" />
      </button>
    </div>
  </div>
  <p
    v-else
    class="tablet-agenda-empty"
    role="status"
  >
    {{ loading ? 'Memuat jadwal…' : 'Belum ada janji temu pada tanggal ini.' }}
  </p>
</template>
