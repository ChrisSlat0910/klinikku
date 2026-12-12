<script setup lang="ts">
import type { Appointment, ConsultationRoom, Visit } from '~/utils/front-desk'
import type { DashboardId, DashboardLink } from '~/utils/clinic-dashboard'
import type { Desk, Entry } from '~/utils/staff-workspaces'
import { appointmentStatus, statusText } from '~/utils/front-desk'
import { dashboardModesFor, formatDashboardTime } from '~/utils/clinic-dashboard'
import { money, relationName, statusLabels, textValue } from '~/utils/staff-workspaces'
import { statusTone } from '~/utils/status-tone'

type Metric = { label: string, value: string | number, link?: DashboardLink, tone?: string, icon?: string }
type Item = { id: string | number, title: string, reference?: string, subtitle?: string, status?: string, link?: DashboardLink, action?: DashboardLink }
type Activity = { id: number, name: string, open: number, done: number }
type Content = { metrics: Metric[], items: Item[], activity?: Activity[], schedule?: Appointment[] }
type Section = {
  id: string
  title: string
  link: DashboardLink
  empty: string
  load: () => Promise<Content>
}
type Report = {
  total_patients: number
  completed_queues: number
  revenue: number
  by_doctor: { doctor_id: number, doctor: { name: string } | null, total: number }[]
}

const props = defineProps<{ desk: Desk, navigation: DashboardLink[], todayLabel: string, canRegister: boolean }>()
defineEmits<{ register: [] }>()
const modes = computed(() => dashboardModesFor(props.desk, accessible))
const preferred = computed(() => modes.value.find(item => props.desk.staff.value?.roles.some(role => item.roles.some(assigned => role === assigned))) ?? modes.value[0])
const modeChoice = ref<DashboardId>()
const mode = computed(() => modes.value.find(item => item.id === modeChoice.value) ?? preferred.value)
const content = shallowRef<Partial<Record<string, Content>>>({})
const errors = ref<string[]>([])
const loading = ref(false)
const updatedAt = ref<number>()
const today = computed(() => props.desk.clinicDate())
const zone = computed(() => props.desk.staff.value?.clinic.timezone || 'Asia/Jakarta')
let revision = 0

function accessible(view: string) {
  return props.navigation.some(link => link.view === view)
}

function link(view: string, label: string, query?: Record<string, string>): DashboardLink {
  return { view, label, icon: props.navigation.find(item => item.view === view)?.icon ?? 'i-lucide-arrow-right', query }
}

function to(linkValue: DashboardLink) {
  return { query: { ...(props.desk.demo ? { demo: props.desk.demoProfile.value } : {}), view: linkValue.view, ...linkValue.query } }
}

function at(value: string | number) {
  return formatDashboardTime(value, zone.value)
}

function join(...items: (string | null | undefined)[]) {
  return items.filter(Boolean).join(' · ')
}

const defaultAction = computed(() => {
  if (mode.value?.id === 'consult' && accessible('clinical') && props.desk.can('rme.create')) {
    return content.value.queue?.items.find(item => item.action)?.action
      ?? link('clinical', 'Catat pemeriksaan')
  }
  const view = mode.value?.primary.find(accessible)
  return props.navigation.find(link => link.view === view) ?? props.navigation[0]
})
const quickLinks = computed(() => {
  const order: Record<DashboardId, string[]> = {
    management: ['reports', 'staff', 'roles', 'settings'],
    consult: ['clinical', 'queue', 'referrals', 'lab', 'prescriptions'],
    reception: ['queue', 'patients', 'appointments', 'cashier', 'clinical'],
    pharmacy: ['prescriptions', 'inventory'],
    lab: ['lab'],
    cashier: ['cashier', 'queue']
  }
  const organized = mode.value ? order[mode.value.id] : props.navigation.map(item => item.view)
  const displayed = new Set(sections.value.map(section => section.link.view))
  return organized.flatMap(view => props.navigation.filter(item => item.view === view && !displayed.has(view)))
})

function queueSection(doctor?: string): Section {
  const query: Record<string, string> = doctor ? { doctor } : {}
  return {
    id: 'queue', title: doctor ? 'Kunjungan saya' : 'Antrean aktif',
    link: link('queue', 'Buka antrean', query), empty: 'Tidak ada pasien dalam antrean aktif.',
    async load() {
      const visits = props.desk.demo
        ? props.desk.visits.value.filter(visit => !doctor || visit.doctor_id === Number(doctor))
        : await props.desk.pages<Visit>('/queue', doctor ? { doctor_id: doctor } : {})
      const statuses = ['waiting', 'called', 'in_progress'] as const
      const icons = { waiting: 'i-lucide-hourglass', called: 'i-lucide-bell-ring', in_progress: 'i-lucide-stethoscope' }
      const priority = { waiting: 2, called: 1, in_progress: 0, done: 3, skipped: 4 }
      const open = visits.filter(visit => !['done', 'skipped'].includes(visit.status))
      if (doctor) open.sort((first, second) => priority[first.status] - priority[second.status])
      const byDoctor = new Map<number, Activity>()
      for (const visit of visits) {
        if (visit.status === 'skipped') continue
        const name = visit.doctor?.name ?? props.desk.doctors.value.find(item => item.id === visit.doctor_id)?.name ?? 'Dokter'
        const tally = byDoctor.get(visit.doctor_id) ?? { id: visit.doctor_id, name, open: 0, done: 0 }
        if (visit.status === 'done') tally.done++
        else tally.open++
        byDoctor.set(visit.doctor_id, tally)
      }
      return {
        activity: [...byDoctor.values()],
        metrics: statuses.map(status => ({
          label: statusText[status],
          tone: statusTone(status),
          icon: icons[status],
          value: open.filter(visit => visit.status === status).length,
          link: link('queue', statusText[status], { ...query, status })
        })),
        items: open.slice(0, 5).map(visit => ({
          id: visit.id,
          title: visit.patient_name,
          reference: visit.queue_number,
          subtitle: join(visit.doctor?.name ?? props.desk.doctors.value.find(d => d.id === visit.doctor_id)?.name, visit.room?.name),
          status: statusText[visit.status],
          link: link('queue', 'Lihat kunjungan', { ...query, visit: String(visit.id) }),
          action: doctor && visit.patient_id && accessible('clinical') && props.desk.can('rme.create')
            ? link('clinical', 'Catat pemeriksaan', { visit: String(visit.id), action: 'record' })
            : undefined
        }))
      }
    }
  }
}

function appointmentsSection(doctor?: string): Section {
  return {
    id: 'appointments', title: 'Janji temu hari ini', link: link('appointments', 'Buka janji temu', doctor ? { doctor } : undefined),
    empty: 'Belum ada janji temu terkonfirmasi hari ini.',
    async load() {
      const query: Record<string, string> = { date: today.value }
      if (doctor) query.doctor_id = doctor
      const rows = props.desk.demo ? props.desk.appointments.value : await props.desk.pages<Appointment>('/appointments', query)
      const active = rows.filter(row => row.status === 'confirmed' && (!doctor || row.doctor?.id === Number(doctor))
        && props.desk.clinicDate(Date.parse(row.scheduled_at)) === today.value)
        .sort((first, second) => Date.parse(first.scheduled_at) - Date.parse(second.scheduled_at))
      return {
        metrics: [],
        schedule: active,
        items: active.slice(0, 5).map(row => ({
          id: row.id, title: row.patient?.name ?? 'Pasien', reference: at(row.scheduled_at), subtitle: row.doctor?.name,
          status: row.queue_item_id ? 'Sudah masuk antrean' : 'Terkonfirmasi',
          link: link('appointments', 'Lihat janji temu', doctor ? { doctor } : undefined)
        }))
      }
    }
  }
}

function reportSection(): Section {
  return {
    id: 'report', title: 'Kunjungan per dokter', link: link('reports', 'Buka laporan'),
    empty: 'Belum ada kunjungan yang tercatat hari ini.',
    async load() {
      const { data } = await props.desk.api<Report>('/reports/daily', { query: { date: today.value } })
      return {
        metrics: [
          { label: 'Total kunjungan', value: data.total_patients },
          { label: 'Selesai', value: data.completed_queues },
          { label: 'Pendapatan', value: money(data.revenue) }
        ],
        items: [...data.by_doctor].sort((a, b) => b.total - a.total).slice(0, 6)
          .map(row => ({ id: row.doctor_id, title: row.doctor?.name ?? 'Dokter', status: `${row.total} kunjungan` }))
      }
    }
  }
}

function roomsSection(): Section {
  return {
    id: 'rooms', title: 'Ruang pemeriksaan', link: accessible('settings') ? link('settings', 'Kelola ruang') : link('queue', 'Buka antrean'),
    empty: 'Belum ada ruang pemeriksaan yang aktif.',
    async load() {
      const data = accessible('settings')
        ? (await props.desk.api<ConsultationRoom[]>('/clinic/rooms')).data
        : await props.desk.listRooms()
      const active = data.filter(room => room.is_active)
      return {
        metrics: [],
        items: active.slice(0, 6).map(room => ({ id: room.id, title: room.name, status: room.occupied ? 'Digunakan' : 'Tersedia' }))
      }
    }
  }
}

function listSection(options: {
  id: string
  title: string
  path: string
  link: DashboardLink
  count: string
  query?: Record<string, string | number>
  empty: string
  item: (row: Entry) => Item
}): Section {
  return {
    ...options,
    async load() {
      const { data, meta } = await props.desk.api<Entry[]>(options.path, { query: options.query })
      return {
        metrics: [{ label: options.count, value: meta?.total ?? data.length, link: options.link }],
        items: data.slice(0, 5).map(options.item)
      }
    }
  }
}

const sections = computed<Section[]>(() => {
  const current = mode.value?.id
  const staffId = props.desk.staff.value?.id
  const doctor = current === 'consult' && staffId ? String(staffId) : undefined
  if (current === 'reception' || current === 'consult') {
    return [
      ...(accessible('queue') ? [queueSection(doctor)] : []),
      ...(accessible('appointments') ? [appointmentsSection(doctor)] : [])
    ]
  }
  if (current === 'management') {
    return [
      ...(accessible('reports') ? [reportSection()] : []),
      ...(accessible('settings') || accessible('queue') ? [roomsSection()] : []),
      ...(accessible('staff')
        ? [listSection({
            id: 'staff', title: 'Staf aktif', path: '/staff', link: link('staff', 'Buka daftar staf', { status: 'active' }),
            count: 'Staf aktif', query: { status: 'active' }, empty: 'Belum ada staf yang aktif.',
            item: row => ({ id: row.id, title: textValue(row.name), subtitle: textValue(row.position) })
          })]
        : [])
    ]
  }
  if (current === 'pharmacy') {
    return [
      ...(accessible('prescriptions')
        ? [listSection({
            id: 'rx', title: 'Resep aktif', path: '/pharmacy/prescriptions', link: link('prescriptions', 'Buka resep'),
            count: 'Resep aktif', empty: 'Semua resep yang masuk sudah ditangani.',
            item: row => ({ id: row.id, title: relationName(row.patient), subtitle: relationName(row.doctor), status: statusLabels[textValue(row.status)] })
          })]
        : []),
      ...(accessible('inventory')
        ? [listSection({
            id: 'stock', title: 'Stok menipis', path: '/pharmacy/drugs', link: link('inventory', 'Lihat stok menipis', { stock: 'low' }),
            count: 'Stok menipis', query: { low_stock: 1 }, empty: 'Tidak ada obat pada atau di bawah batas stok minimum.',
            item: row => ({ id: row.id, title: textValue(row.name), status: `${textValue(row.stock)} ${textValue(row.unit)}` })
          })]
        : [])
    ]
  }
  if (current === 'lab') {
    return (['pending', 'processing'] as const).map(status => listSection({
      id: status, title: status === 'pending' ? 'Menunggu pemeriksaan' : 'Sedang diproses', path: '/lab/orders',
      link: link('lab', 'Buka pesanan', { status }), count: status === 'pending' ? 'Menunggu pemeriksaan' : 'Sedang diproses',
      query: { status }, empty: 'Tidak ada pesanan pada status ini.',
      item: row => ({ id: row.id, title: relationName(row.patient), subtitle: Array.isArray(row.tests_requested) ? row.tests_requested.join(', ') : undefined })
    }))
  }
  if (current === 'cashier') {
    return [listSection({
      id: 'billing', title: 'Tagihan belum dibayar', path: '/billing/pending', link: link('cashier', 'Buka daftar tagihan'),
      count: 'Belum dibayar', empty: 'Tidak ada tagihan yang menunggu pembayaran.',
      item: row => ({ id: row.id, title: textValue(row.patient_name), subtitle: relationName(row.doctor), status: textValue(row.queue_number) })
    })]
  }
  return []
})

const metrics = computed(() => sections.value.flatMap(section => content.value[section.id]?.metrics ?? []))
const tabletOverview = computed(() => sections.value.some(section => section.id === 'queue')
  && sections.value.some(section => section.id === 'appointments'))
const schedule = computed(() => content.value.appointments?.schedule ?? [])
const tabletMetrics = computed<Metric[]>(() => [
  ...metrics.value.slice(0, 3),
  ...(content.value.appointments
    ? [{
        label: 'Janji temu',
        value: schedule.value.length,
        icon: 'i-lucide-calendar-days',
        link: link('appointments', 'Buka janji temu')
      }]
    : [])
])
const attention = computed(() => schedule.value.filter(item => !item.queue_item_id).slice(0, 3))
const worklist = computed(() => content.value.queue?.items ?? [])
const appointmentsLink = computed(() => sections.value.find(section => section.id === 'appointments')?.link
  ?? link('appointments', 'Buka janji temu'))
const activity = computed(() => content.value.queue?.activity ?? [])
const activityTotal = computed(() => activity.value.reduce((total, row) => total + row.open + row.done, 0))
const activityStep = computed(() => Math.max(1, Math.ceil(Math.max(0, ...activity.value.map(row => Math.max(row.open, row.done))) / 4)))
const activityTicks = computed(() => [4, 3, 2, 1, 0].map(tick => tick * activityStep.value))

function appointmentTarget(item: Appointment) {
  return to({ ...appointmentsLink.value, query: { ...appointmentsLink.value.query, appointment: String(item.id) } })
}

function barHeight(value: number) {
  return (value / (activityStep.value * 4)) * 100
}

async function refresh() {
  const current = ++revision
  const tasks = sections.value
  loading.value = true
  errors.value = []
  const result = await Promise.allSettled(tasks.map(section => section.load()))
  if (revision !== current) return
  const next = { ...content.value }
  const failed: string[] = []
  result.forEach((item, index) => {
    const section = tasks[index]!
    if (item.status === 'fulfilled') next[section.id] = item.value
    else failed.push(section.id)
  })
  content.value = next
  errors.value = failed
  if (tasks.length && failed.length < tasks.length) updatedAt.value = Date.now()
  loading.value = false
}

onMounted(() => {
  watch([() => mode.value?.id, today], () => {
    content.value = {}
    updatedAt.value = undefined
    void refresh()
  }, { immediate: true })
})
onUnmounted(() => {
  revision++
})
</script>

<template>
  <header
    class="desk-heading clinic-dashboard-header"
    :data-mode="mode?.id"
  >
    <div>
      <h1
        :key="mode?.id"
        class="desk-arrival"
      >
        <span class="clinic-standard-heading">{{ mode?.title ?? 'Ringkasan klinik' }}</span>
        <span class="clinic-tablet-heading">Halo, {{ desk.staff.value?.name }}</span>
      </h1>
      <p>
        <UIcon
          name="i-lucide-calendar-days"
          aria-hidden="true"
        /> {{ todayLabel }}
      </p>
    </div>
    <div class="clinic-dashboard-actions">
      <select
        v-if="modes.length > 1"
        aria-label="Jenis ringkasan"
        class="clinic-dashboard-select"
        :value="mode?.id"
        @change="modeChoice = ($event.target as HTMLSelectElement).value as DashboardId"
      >
        <option
          v-for="item in modes"
          :key="item.id"
          :value="item.id"
        >
          {{ item.label }}
        </option>
      </select>
      <button
        v-if="sections.length"
        type="button"
        class="desk-icon-button refresh"
        :disabled="loading"
        aria-label="Muat ulang ringkasan"
        :title="updatedAt ? `Diperbarui pukul ${at(updatedAt)}. Muat ulang ringkasan` : 'Muat ulang ringkasan'"
        @click="refresh"
      >
        <UIcon name="i-lucide-refresh-cw" />
      </button>
      <button
        v-if="mode?.id === 'reception' && canRegister"
        type="button"
        class="desk-button primary"
        @click="$emit('register')"
      >
        <UIcon name="i-lucide-plus" /> Daftarkan pasien
      </button>
      <NuxtLink
        v-else-if="defaultAction"
        :to="to(defaultAction)"
        class="desk-button primary"
      >
        <UIcon :name="defaultAction.icon" /> {{ defaultAction.label }}
      </NuxtLink>
    </div>
  </header>

  <div
    v-if="tabletOverview"
    class="tablet-overview-grid"
    :aria-busy="loading"
  >
    <div class="tablet-overview-summary">
      <section
        class="tablet-surface tablet-metric-panel"
        aria-label="Ringkasan kunjungan"
      >
        <dl
          v-if="tabletMetrics.length"
          class="tablet-overview-metrics"
        >
          <div
            v-for="metric in tabletMetrics"
            :key="metric.label"
          >
            <dt>
              <span
                class="tablet-section-icon"
                :data-tone="metric.tone"
                aria-hidden="true"
              ><UIcon :name="metric.icon || 'i-lucide-activity'" /></span>{{ metric.label }}
            </dt>
            <dd>
              <NuxtLink
                v-if="metric.link"
                :to="to(metric.link)"
                :aria-label="`${metric.label}, ${metric.value}`"
              >{{ metric.value }}</NuxtLink>
              <span v-else>{{ metric.value }}</span>
            </dd>
          </div>
        </dl>
        <p
          v-else
          class="tablet-agenda-empty"
        >
          {{ loading ? 'Memuat ringkasan…' : 'Ringkasan belum tersedia.' }}
        </p>
      </section>
      <section
        v-if="quickLinks.length"
        class="tablet-surface tablet-overview-links"
      >
        <header class="tablet-panel-heading">
          <h2>Akses cepat</h2>
        </header>
        <ul class="tablet-attention-list">
          <li
            v-for="item in quickLinks"
            :key="item.view"
          >
            <NuxtLink :to="to(item)"><UIcon :name="item.icon" /><strong>{{ item.label }}</strong><UIcon name="i-lucide-arrow-up-right" /></NuxtLink>
          </li>
        </ul>
      </section>
    </div>
    <section
      class="tablet-surface tablet-overview-schedule"
      aria-label="Jadwal hari ini"
    >
      <header class="tablet-panel-heading">
        <div><h2>Jadwal hari ini</h2><p>Janji temu terkonfirmasi</p></div>
        <NuxtLink
          :to="to(appointmentsLink)"
          class="tablet-panel-action"
          aria-label="Buka janji temu"
          title="Buka janji temu"
        >
          <UIcon name="i-lucide-arrow-up-right" />
        </NuxtLink>
      </header>
      <p
        v-if="errors.includes('appointments')"
        class="tablet-agenda-empty"
        role="status"
      >
        Jadwal belum dapat diperbarui. <button
          type="button"
          class="desk-text-button"
          @click="refresh"
        >
          Coba lagi
        </button>
      </p>
      <TabletScheduleGrid
        v-if="!errors.includes('appointments') || schedule.length"
        :items="schedule"
        :time="at"
        :status="appointmentStatus"
        :loading="loading"
        @inspect="navigateTo(appointmentTarget($event))"
      />
    </section>
    <section
      class="tablet-surface tablet-overview-attention"
      aria-label="Perlu perhatian"
    >
      <header class="tablet-panel-heading">
        <h2>Perlu perhatian</h2>
      </header>
      <ul
        v-if="attention.length"
        class="tablet-alerts"
      >
        <li
          v-for="item in attention"
          :key="item.id"
        >
          <span
            class="tablet-section-icon"
            data-tone="amber"
            aria-hidden="true"
          ><UIcon name="i-lucide-calendar-clock" /></span>
          <div><strong>{{ item.patient?.name || 'Pasien' }}</strong><p>{{ at(item.scheduled_at) }} · Belum check-in</p></div>
          <NuxtLink :to="appointmentTarget(item)">Buka janji temu <UIcon name="i-lucide-arrow-right" /></NuxtLink>
        </li>
      </ul>
      <p
        v-else
        class="tablet-agenda-empty"
      >
        {{ loading ? 'Memuat tindak lanjut…' : errors.includes('appointments') ? 'Status check-in belum dapat dimuat.' : 'Tidak ada janji temu yang menunggu check-in.' }}
      </p>
    </section>
    <section
      class="tablet-surface tablet-overview-worklist"
      aria-label="Daftar antrean"
    >
      <header class="tablet-panel-heading">
        <h2>{{ mode?.id === 'consult' ? 'Kunjungan saya' : 'Antrean aktif' }}</h2>
        <NuxtLink
          v-if="accessible('queue')"
          :to="to(sections.find(section => section.id === 'queue')!.link)"
          class="desk-text-button"
        >
          Buka antrean <UIcon name="i-lucide-chevron-right" />
        </NuxtLink>
      </header>
      <div
        v-if="worklist.length"
        class="tablet-worklist"
      >
        <table>
          <thead>
            <tr>
              <th scope="col">
                Antrean
              </th><th scope="col">
                Pasien
              </th><th scope="col">
                Status
              </th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="item in worklist"
              :key="item.id"
            >
              <td>{{ item.reference }}</td>
              <td>
                <NuxtLink
                  v-if="item.link"
                  :to="to(item.link)"
                >{{ item.title }}</NuxtLink>
              </td>
              <td>
                <span
                  class="clinic-dashboard-status"
                  :data-tone="statusTone(item.status)"
                >{{ item.status }}</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <p
        v-else
        class="tablet-agenda-empty"
      >
        {{ loading ? 'Memuat antrean…' : errors.includes('queue') ? 'Antrean belum dapat dimuat.' : 'Tidak ada pasien dalam antrean aktif.' }}
      </p>
    </section>
  </div>
  <div
    class="clinic-dashboard-grid"
    :class="{ 'with-activity': sections.some(section => section.id === 'queue'), 'with-metrics': metrics.length }"
  >
    <dl
      v-if="metrics.length"
      class="clinic-dashboard-metrics clinic-metric-cards"
    >
      <div
        v-for="metric in metrics"
        :key="metric.label"
        :data-tone="metric.tone"
      >
        <dt>{{ metric.label }}</dt>
        <dd>
          <NuxtLink
            v-if="metric.link"
            :to="to(metric.link)"
            :aria-label="`${metric.label}, ${metric.value}`"
          >{{ metric.value }}</NuxtLink>
          <template v-else>
            {{ metric.value }}
          </template>
        </dd>
        <span
          v-if="metric.icon || metric.link"
          class="clinic-metric-icon"
          aria-hidden="true"
        >
          <UIcon :name="metric.icon ?? metric.link?.icon ?? 'i-lucide-activity'" />
        </span>
      </div>
    </dl>
    <section
      v-if="activity.length"
      class="clinic-dashboard-panel clinic-activity desk-reveal"
      aria-label="Aktivitas kunjungan"
    >
      <div class="clinic-dashboard-panel-header">
        <h2>
          <UIcon
            name="i-lucide-chart-no-axes-column"
            aria-hidden="true"
          /> Aktivitas kunjungan
        </h2>
        <span class="staff-note">Hari ini</span>
      </div>
      <div class="clinic-activity-body">
        <div class="tablet-activity-total">
          <strong>{{ activityTotal }}</strong>
          <span>Kunjungan tercatat</span>
        </div>
        <ul class="clinic-activity-legend">
          <li><span /> Belum selesai</li>
          <li><span /> Selesai</li>
        </ul>
        <div class="clinic-plot-scroll">
          <div
            class="clinic-plot"
            :style="{ '--plot-columns': activity.length }"
          >
            <ul
              class="clinic-plot-ticks"
              aria-hidden="true"
            >
              <li
                v-for="tick in activityTicks"
                :key="tick"
              >
                <span>{{ tick }}</span>
              </li>
            </ul>
            <ul class="clinic-plot-series">
              <li
                v-for="row in activity"
                :key="row.id"
              >
                <div class="clinic-plot-bars">
                  <span
                    class="clinic-plot-bar"
                    :style="{ height: `${barHeight(row.open)}%` }"
                  >
                    <span class="sr-only">Belum selesai: {{ row.open }}</span>
                    <span
                      v-if="row.open"
                      class="clinic-plot-value"
                      aria-hidden="true"
                    >{{ row.open }}</span>
                  </span>
                  <span
                    class="clinic-plot-bar"
                    :style="{ height: `${barHeight(row.done)}%` }"
                  >
                    <span class="sr-only">Selesai: {{ row.done }}</span>
                    <span
                      v-if="row.done"
                      class="clinic-plot-value"
                      aria-hidden="true"
                    >{{ row.done }}</span>
                  </span>
                </div>
                <strong>{{ row.name }}</strong>
              </li>
            </ul>
          </div>
        </div>
      </div>
    </section>
    <section
      v-for="section in sections"
      :key="section.id"
      class="clinic-dashboard-panel desk-reveal"
      :data-section="section.id"
      :aria-busy="loading"
    >
      <div class="clinic-dashboard-panel-header">
        <h2>
          <UIcon
            :name="section.link.icon"
            aria-hidden="true"
          /> {{ section.title }}
        </h2>
        <NuxtLink
          class="desk-text-button"
          :to="to(section.link)"
        >{{ section.link.label }} <UIcon name="i-lucide-chevron-right" /></NuxtLink>
      </div>
      <div
        v-if="loading && !content[section.id]"
        class="clinic-dashboard-skeleton"
        role="status"
      >
        <span class="sr-only">Memuat {{ section.title }}</span><div /><div /><div />
      </div>
      <p
        v-if="errors.includes(section.id)"
        class="desk-error"
        role="status"
      >
        {{ content[section.id] ? 'Pembaruan gagal. Menampilkan data terakhir.' : 'Data belum dapat dimuat.' }}
        <button
          type="button"
          class="desk-text-button"
          @click="refresh"
        >
          Coba lagi
        </button>
      </p>
      <template v-if="section.id === 'queue' && content.queue?.items.length">
        <ul class="mobile-workspace mobile-work-stack mobile-dashboard-queue">
          <li
            v-for="item in content.queue.items"
            :key="item.id"
          >
            <MobileWorkCard
              v-if="item.link"
              :to="to(item.link)"
              :title="item.title"
              :marker="item.reference"
              :description="item.subtitle"
              :status="item.status"
              :tone="statusTone(item.status)"
            />
          </li>
        </ul>
        <div class="clinic-overview-table desktop-workspace">
          <table>
            <thead>
              <tr>
                <th scope="col">
                  Pasien
                </th>
                <th scope="col">
                  No. antrean
                </th>
                <th scope="col">
                  Dokter dan ruang
                </th>
                <th scope="col">
                  Status
                </th>
                <th scope="col">
                  <span class="sr-only">Tindakan</span>
                </th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="item in content.queue.items"
                :key="item.id"
              >
                <td>
                  <NuxtLink
                    v-if="item.link"
                    :to="to(item.link)"
                    class="clinic-table-patient"
                  >
                    <span class="clinic-person-icon"><UIcon name="i-lucide-user-round" /></span>{{ item.title }}
                  </NuxtLink>
                </td>
                <td
                  class="clinic-table-reference"
                  data-label="Antrean"
                >
                  {{ item.reference }}
                </td>
                <td data-label="Dokter dan ruang">
                  {{ item.subtitle || '—' }}
                </td>
                <td>
                  <span
                    class="clinic-dashboard-status"
                    :data-tone="statusTone(item.status ?? '')"
                  >{{ item.status }}</span>
                </td>
                <td>
                  <NuxtLink
                    v-if="item.action"
                    :to="to(item.action)"
                    class="desk-text-button"
                  >{{ item.action.label }}</NuxtLink>
                  <NuxtLink
                    v-else-if="item.link"
                    :to="to(item.link)"
                    class="desk-icon-button"
                    :aria-label="`Lihat kunjungan ${item.title}`"
                  >
                    <UIcon name="i-lucide-arrow-up-right" />
                  </NuxtLink>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </template>
      <ul
        v-else-if="content[section.id]?.items.length"
        class="clinic-dashboard-list"
      >
        <li
          v-for="item in content[section.id]?.items ?? []"
          :key="item.id"
        >
          <time
            v-if="section.id === 'appointments'"
            class="clinic-appointment-time"
          >{{ item.reference }}</time>
          <div class="clinic-dashboard-item-copy">
            <NuxtLink
              v-if="item.link"
              :to="to(item.link)"
              class="clinic-dashboard-item-title"
            >{{ item.title }}</NuxtLink>
            <strong
              v-else
              class="clinic-dashboard-item-title"
            >{{ item.title }}</strong>
            <small v-if="item.subtitle && item.subtitle !== '—'">{{ item.subtitle }}</small>
          </div>
          <div class="clinic-dashboard-row-actions">
            <span
              v-if="item.status"
              class="clinic-dashboard-status"
              :data-tone="statusTone(item.status)"
            >{{ item.status }}</span>
            <NuxtLink
              v-if="item.action"
              :to="to(item.action)"
              :aria-label="`Catat pemeriksaan ${item.title}`"
              class="desk-text-button"
            >{{ item.action.label }} <UIcon name="i-lucide-chevron-right" /></NuxtLink>
          </div>
        </li>
      </ul>
      <p
        v-else-if="content[section.id]"
        class="staff-note clinic-dashboard-empty"
      >
        {{ section.empty }}
      </p>
    </section>
    <section
      v-if="quickLinks.length"
      class="clinic-dashboard-panel clinic-dashboard-shortcuts"
    >
      <div class="clinic-dashboard-panel-header">
        <h2>Akses cepat</h2>
      </div>
      <ul class="clinic-dashboard-list clinic-dashboard-links">
        <li
          v-for="item in quickLinks"
          :key="item.view"
        >
          <NuxtLink :to="to(item)">
            <UIcon :name="item.icon" /> {{ item.label }} <UIcon name="i-lucide-chevron-right" />
          </NuxtLink>
        </li>
      </ul>
    </section>
  </div>
  <p
    v-if="!navigation.length"
    class="staff-note"
  >
    Akun ini belum memiliki akses ke ruang kerja klinik.
  </p>
</template>
