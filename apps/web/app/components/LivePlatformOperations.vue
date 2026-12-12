<script setup lang="ts">
import type { OperationField } from './PlatformOperationForm.vue'
import type { SupportPageMeta } from '~/composables/useSupportApi'
import { clinicTypes, liveViews, operationStatuses } from '~/utils/platform-operations'
import type { LiveOperator, OperatorRole, PlatformOperation, PlatformView } from '~/utils/platform-operations'
import { platformActors, platformSections } from '~/utils/platform-preview'
import { statusTone } from '~/utils/status-tone'

type Row = {
  id: number
  name?: string
  slug?: string
  title?: string
  email?: string
  role?: OperatorRole
  is_active?: boolean
  clinic_id?: number
  clinic_name?: string
  clinic_type?: keyof typeof clinicTypes
  timezone?: string
  status?: string
  owner_name?: string
  owner_email?: string
  invite_expires_at?: string | null
  severity?: string
  description?: string
  resolution?: string
  plan?: string
  period?: string
  due_on?: string
  amount?: number
  payment_reference?: string
}

const props = defineProps<{ view: PlatformOperation, operator: LiveOperator, session: ReturnType<typeof useSupportApi> }>()
const emit = defineEmits<{ navigate: [PlatformView] }>()
const { api, run, busy } = props.session
const rows = ref<Row[]>([])
const selectedId = ref<number>()
const selected = computed(() => rows.value.find(row => row.id === selectedId.value))
const meta = ref<SupportPageMeta | null>(null)
const search = ref('')
const notice = ref('')
const invite = ref('')
const settings = ref<boolean>()
const creating = ref(false)
const createKey = ref(0)
const counts = ref<{ clinics: number, tickets: number, onboarding: number, incidents: number }>()
const endpoint = computed(() => `/platform/${props.view === 'billing' ? 'subscriptions' : props.view}`)
const rupiah = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 })
const reason: OperationField = { key: 'reason', label: 'Alasan', max: 500 }
const writeIncident = computed(() => ['admin', 'engineering', 'security'].includes(props.operator.role))
const stats = [
  { key: 'clinics', label: 'Klinik aktif', action: 'Buka daftar klinik', tone: 'green' },
  { key: 'tickets', label: 'Tiket belum selesai', action: 'Buka daftar tiket', tone: 'blue' },
  { key: 'onboarding', label: 'Pendaftaran dalam proses', action: 'Buka pendaftaran', tone: 'violet' },
  { key: 'incidents', label: 'Insiden belum pulih', action: 'Buka daftar insiden', tone: 'rose' }
] as const

const createFields = computed<OperationField[]>(() => {
  if (props.view === 'onboarding') return [
    { key: 'name', label: 'Nama klinik', max: 160 },
    { key: 'slug', label: 'Slug klinik', max: 100, pattern: '[a-z0-9]+(?:-[a-z0-9]+)*' },
    { key: 'clinic_type', label: 'Jenis klinik', type: 'select', options: clinicTypes },
    { key: 'timezone', label: 'Zona waktu', type: 'select', options: { 'Asia/Jakarta': 'WIB', 'Asia/Makassar': 'WITA', 'Asia/Jayapura': 'WIT' } },
    { key: 'owner_name', label: 'Nama pemilik', max: 160 },
    { key: 'owner_email', label: 'Email pemilik', type: 'email', max: 255 }
  ]
  if (props.view === 'incidents' && writeIncident.value) return [
    { key: 'title', label: 'Judul', max: 160 },
    { key: 'description', label: 'Deskripsi', type: 'textarea', max: 4000 },
    { key: 'severity', label: 'Tingkat dampak', type: 'select', options: { minor: 'Ringan', major: 'Besar', critical: 'Kritis' } },
    { key: 'clinic_id', label: 'ID klinik (opsional)', type: 'number', required: false }
  ]
  if (props.view === 'billing') return [
    { key: 'clinic_id', label: 'ID klinik', type: 'number' },
    { key: 'plan', label: 'Paket langganan', max: 100 },
    { key: 'period', label: 'Periode tagihan', type: 'month' },
    { key: 'amount', label: 'Jumlah dalam rupiah', type: 'number' },
    { key: 'due_on', label: 'Jatuh tempo', type: 'date' }
  ]
  return []
})

const createTitle = computed(() => props.view === 'onboarding' ? 'Tambah pendaftaran' : props.view === 'billing' ? 'Buat tagihan' : 'Catat insiden')

const editFields = computed<OperationField[]>(() => {
  const row = selected.value
  if (!row) return []
  if (props.view === 'onboarding') {
    const canActivate = ['owner', 'admin'].includes(props.operator.role)
    const action: Record<string, string> | null = row.status === 'pending'
      ? { verify: 'Verifikasi kontak dan data' }
      : canActivate && row.status === 'verified'
        ? { activate: 'Aktifkan klinik' }
        : canActivate && row.invite_expires_at ? { reissue: 'Terbitkan ulang kode pemilik' } : null
    return action ? [{ key: 'action', label: 'Tindakan', type: 'select', options: action, default: Object.keys(action)[0] }, reason] : []
  }
  if (props.view === 'incidents' && writeIncident.value) return [
    { key: 'status', label: 'Status baru', type: 'select', default: row.status, options: { investigating: 'Investigasi', monitoring: 'Pemantauan', resolved: 'Pulih' } }, reason
  ]
  if (props.view === 'billing' && row.status === 'open') return [{ key: 'reference', label: 'Referensi pembayaran yang sudah diterima', max: 120 }]
  if (props.view === 'operators' && row.role !== 'owner') return [
    { key: 'role', label: 'Peran', type: 'select', default: row.role,
      options: Object.fromEntries(Object.entries(platformActors).filter(([role]) => role !== 'owner').map(([role, profile]) => [role, profile.label])) },
    { key: 'is_active', label: 'Status akun', type: 'select', default: String(Boolean(row.is_active)), options: { true: 'Aktif', false: 'Nonaktif' } }, reason
  ]
  return []
})

const configurationFields = computed<OperationField[]>(() => [
  { key: 'onboarding_enabled', label: 'Penerimaan pendaftaran baru', type: 'select', default: String(settings.value), options: { true: 'Dibuka', false: 'Dijeda' } }, reason
])

function rowTitle(row: Row) {
  return row.title ?? row.name ?? row.clinic_name ?? `Klinik #${row.clinic_id}`
}

function rowStatus(row: Row) {
  if (row.status) return operationStatuses[row.status]
  return row.is_active ? 'Aktif' : 'Nonaktif'
}

function rowSummary(row: Row) {
  switch (props.view) {
    case 'clinics': return `${row.clinic_type ? clinicTypes[row.clinic_type] : ''} · ${row.slug}`
    case 'onboarding': return row.owner_email
    case 'incidents': return `${operationStatuses[row.severity ?? '']} · ${row.clinic_name ?? (row.clinic_id ? `Klinik #${row.clinic_id}` : 'Layanan platform')}`
    case 'billing': return `${row.period} · ${row.plan} · ${rupiah.format(row.amount ?? 0)}`
    case 'operators': return row.role ? platformActors[row.role].label : row.email
  }
}

async function load(page = 1) {
  if (props.view === 'overview') {
    counts.value = (await api<NonNullable<typeof counts.value>>(endpoint.value)).data
    return
  }
  if (props.view === 'configuration') {
    settings.value = (await api<{ onboarding_enabled: boolean }>(endpoint.value)).data.onboarding_enabled
    return
  }
  const query: Record<string, string | number> = { page }
  if (search.value.trim() && props.view === 'clinics') query.q = search.value.trim()
  const response = await api<Row[]>(endpoint.value, { query })
  rows.value = response.data
  meta.value = response.meta
}

function create(body: Record<string, string | number | null>) {
  return run(async () => {
    const response = await api<Row>(endpoint.value, { method: 'POST', body })
    creating.value = false
    createKey.value++
    notice.value = 'Data tersimpan.'
    await load()
    selectedId.value = response.data.id
  })
}

function update(values: Record<string, string | number | null>, id?: number) {
  return run(async () => {
    const body: Record<string, unknown> = { ...values }
    for (const key of ['onboarding_enabled', 'is_active']) {
      if (key in body) body[key] = body[key] === 'true'
    }
    invite.value = ''
    const response = await api<{ invite_code?: string }>(id ? `${endpoint.value}/${id}` : endpoint.value, { method: 'PATCH', body })
    invite.value = response.data.invite_code ?? ''
    notice.value = 'Perubahan tersimpan.'
    await load(meta.value?.current_page)
  })
}

function closePanel() {
  creating.value = false
  selectedId.value = undefined
  invite.value = ''
  createKey.value++
}

function selectRow(id: number) {
  if (selectedId.value !== id) {
    invite.value = ''
    notice.value = ''
  }
  selectedId.value = id
}

onMounted(() => run(() => load()))
</script>

<template>
  <div
    v-if="view === 'overview'"
    class="support-overview"
  >
    <button
      type="button"
      class="desk-button secondary"
      :disabled="busy"
      @click="run(() => load())"
    >
      Muat ulang
    </button>
    <dl
      v-if="counts"
      class="support-summary clinic-dashboard-metrics clinic-metric-cards"
    >
      <div
        v-for="item in stats"
        :key="item.key"
        :data-tone="item.tone"
      >
        <dt>{{ item.label }}</dt>
        <dd>{{ counts[item.key] }}</dd>
        <span
          class="clinic-metric-icon"
          aria-hidden="true"
        ><UIcon :name="platformSections[item.key].icon" /></span>
        <button
          v-if="liveViews[operator.role].includes(item.key)"
          type="button"
          class="desk-text-button"
          @click="emit('navigate', item.key)"
        >
          {{ item.action }}
        </button>
      </div>
    </dl>
  </div>
  <template v-else-if="view === 'configuration'">
    <p
      v-if="notice"
      class="staff-note"
      role="status"
    >
      {{ notice }}
    </p>
    <PlatformOperationForm
      v-if="settings !== undefined"
      class="support-config"
      :fields="configurationFields"
      heading="Onboarding klinik"
      submit-label="Simpan konfigurasi"
      :busy="busy"
      @submit="update($event)"
    />
    <button
      v-else
      type="button"
      class="desk-button secondary"
      :disabled="busy"
      @click="run(() => load())"
    >
      Muat konfigurasi
    </button>
  </template>
  <template v-else>
    <header class="support-heading support-operation-actions">
      <p
        v-if="notice"
        class="staff-note"
        role="status"
      >
        {{ notice }}
      </p>
      <div class="staff-action-row">
        <button
          type="button"
          class="desk-button secondary"
          :disabled="busy"
          @click="run(() => load(meta?.current_page))"
        >
          Muat ulang
        </button>
        <button
          v-if="createFields.length"
          type="button"
          class="desk-button primary"
          :aria-expanded="creating"
          :disabled="busy"
          @click="creating = !creating"
        >
          {{ creating ? 'Tutup formulir' : createTitle }}
        </button>
      </div>
    </header>
    <div>
      <section
        class="staff-card support-index"
        aria-label="Daftar data platform"
      >
        <form
          v-if="view === 'clinics'"
          class="desk-form"
          @submit.prevent="run(() => load())"
        >
          <label>Cari nama atau slug<input
            v-model.trim="search"
            type="search"
            maxlength="100"
          ></label>
          <button
            class="desk-button secondary"
            :disabled="busy"
          >
            Cari klinik
          </button>
        </form>
        <p
          v-if="!rows.length"
          class="staff-note"
        >
          {{ busy ? 'Memuat data…' : 'Belum ada data.' }}
        </p>
        <ul
          v-else
          class="support-rows"
        >
          <li
            v-for="row in rows"
            :key="row.id"
          >
            <button
              type="button"
              class="support-row"
              :aria-pressed="selectedId === row.id"
              :disabled="busy"
              @click="selectRow(row.id)"
            >
              <span>{{ rowTitle(row) }}<small>#{{ row.id }} · {{ rowSummary(row) }}</small></span>
              <small
                class="clinic-dashboard-status"
                :data-tone="statusTone(row.status ?? rowStatus(row))"
              >{{ rowStatus(row) }}</small>
            </button>
          </li>
        </ul>
        <SupportPagination
          :meta="meta"
          :busy="busy"
          label="Halaman data platform"
          @page="run(() => load($event))"
        />
      </section>
      <UModal
        :open="creating || !!selected"
        :title="creating ? createTitle : 'Detail data platform'"
        :dismissible="!busy"
        :close="!busy"
        :ui="{ body: 'support-dialog' }"
        @update:open="!$event && closePanel()"
      >
        <template #body>
          <PlatformOperationForm
            v-if="creating"
            :key="`create-${createKey}`"
            :fields="createFields"
            :heading="createTitle"
            submit-label="Simpan"
            :busy="busy"
            @submit="create"
          />
          <div
            v-else-if="selected"
            :key="selected.id"
          >
            <section
              class="staff-card"
              aria-label="Detail data platform"
            >
              <h2>{{ rowTitle(selected) }}</h2>
              <p class="staff-note">
                #{{ selected.id }} · {{ rowStatus(selected) }}
              </p>
              <p v-if="view === 'clinics'">
                {{ rowSummary(selected) }} · {{ selected.timezone }}
              </p>
              <p v-if="selected.owner_name">
                {{ selected.owner_name }} · {{ selected.owner_email }}
              </p>
              <p v-if="selected.clinic_id">
                Klinik #{{ selected.clinic_id }}
              </p>
              <p v-if="selected.invite_expires_at">
                Kode pemilik belum digunakan.
              </p>
              <p
                v-if="selected.description"
                class="support-message"
              >
                {{ selected.description }}
              </p>
              <p v-if="selected.resolution">
                Penyelesaian · {{ selected.resolution }}
              </p>
              <p v-if="selected.due_on">
                Jatuh tempo · {{ selected.due_on }}
              </p>
              <p v-if="selected.payment_reference">
                Referensi pembayaran · {{ selected.payment_reference }}
              </p>
              <p v-if="selected.email">
                {{ selected.email }}
              </p>
            </section>
            <section
              v-if="invite"
              class="staff-card"
            >
              <h2>Kode aktivasi pemilik</h2>
              <p class="staff-note">
                Berlaku 24 jam dan hanya dapat dipakai sekali. Sampaikan kode kepada pemilik yang sudah diverifikasi.
              </p>
              <label class="desk-field">Kode aktivasi<input
                :value="invite"
                readonly
                autocomplete="off"
              ></label>
              <NuxtLink
                class="desk-text-button"
                to="/aktivasi-pemilik"
                target="_blank"
              >Buka halaman aktivasi pemilik</NuxtLink>
            </section>
            <PlatformOperationForm
              v-if="editFields.length"
              :fields="editFields"
              heading="Tindakan"
              :submit-label="view === 'billing' ? 'Catat pembayaran' : 'Simpan perubahan'"
              :busy="busy"
              @submit="update($event, selected.id)"
            />
          </div>
        </template>
      </UModal>
    </div>
  </template>
</template>
