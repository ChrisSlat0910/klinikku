<script setup lang="ts">
import type { Appointment } from '~/utils/front-desk'

const props = defineProps<{
  items: Appointment[]
  date: string
  loading: boolean
  time: (value: string | number) => string
  status: (item: Appointment) => string
}>()
defineEmits<{ inspect: [item: Appointment] }>()

const dateLabel = computed(() => {
  return new Intl.DateTimeFormat('id-ID', { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'UTC' })
    .format(new Date(`${props.date}T00:00:00Z`))
})
const waiting = computed(() => props.items.filter(item => item.status === 'confirmed' && !item.queue_item_id))
const queued = computed(() => props.items.filter(item => item.queue_item_id).length)
const metrics = computed(() => [
  { label: 'Janji temu', value: props.items.length, icon: 'i-lucide-calendar-days', tone: 'blue' },
  { label: 'Belum check-in', value: waiting.value.length, icon: 'i-lucide-hourglass', tone: 'amber' },
  { label: 'Masuk antrean', value: queued.value, icon: 'i-lucide-list-checks', tone: 'green' }
])
</script>

<template>
  <div
    class="tablet-agenda-board"
    :aria-busy="loading"
  >
    <dl class="tablet-agenda-metrics">
      <div
        v-for="metric in metrics"
        :key="metric.label"
      >
        <dt>
          <span
            class="tablet-section-icon"
            :data-tone="metric.tone"
            aria-hidden="true"
          ><UIcon :name="metric.icon" /></span>{{ metric.label }}
        </dt>
        <dd>{{ metric.value }}</dd>
      </div>
    </dl>
    <section
      class="tablet-surface tablet-agenda-schedule"
      aria-label="Agenda harian"
    >
      <header class="tablet-panel-heading">
        <span
          class="tablet-section-icon"
          aria-hidden="true"
        ><UIcon name="i-lucide-calendar-days" /></span>
        <div><h2>Agenda harian</h2><p>{{ dateLabel }}</p></div>
      </header>
      <TabletScheduleGrid
        :items="items"
        :time="time"
        :status="status"
        :loading="loading"
        @inspect="$emit('inspect', $event)"
      />
    </section>
    <section
      class="tablet-surface tablet-agenda-attention"
      aria-label="Daftar belum check-in"
    >
      <header class="tablet-panel-heading">
        <span
          class="tablet-section-icon"
          data-tone="amber"
          aria-hidden="true"
        ><UIcon name="i-lucide-bell-ring" /></span>
        <div><h2>Perlu check-in</h2><p>{{ waiting.length }} janji temu terkonfirmasi</p></div>
      </header>
      <ul
        v-if="waiting.length"
        class="tablet-attention-list"
      >
        <li
          v-for="item in waiting"
          :key="item.id"
        >
          <button
            type="button"
            @click="$emit('inspect', item)"
          >
            <span><strong>{{ item.patient?.name || 'Pasien' }}</strong><small>{{ time(item.scheduled_at) }} · {{ item.doctor?.name || '—' }}</small></span>
            <UIcon
              name="i-lucide-arrow-up-right"
              aria-hidden="true"
            />
          </button>
        </li>
      </ul>
      <p
        v-else
        class="tablet-agenda-empty"
      >
        {{ loading ? 'Memuat daftar…' : 'Tidak ada janji temu yang menunggu check-in.' }}
      </p>
    </section>
  </div>
</template>
