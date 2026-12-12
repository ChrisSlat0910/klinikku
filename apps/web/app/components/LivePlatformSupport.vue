<script setup lang="ts">
import type { SupportPageMeta, SupportTicketDetail, SupportTicketRow } from '~/composables/useSupportApi'
import { platformActors, platformSections } from '~/utils/platform-preview'
import { auditEventLabels, isPlatformOperation, liveViews } from '~/utils/platform-operations'
import type { LiveOperator, PlatformView } from '~/utils/platform-operations'
import { statusTone } from '~/utils/status-tone'

type GrantAction = 'approve' | 'deny' | 'activate' | 'revoke'
type Grant = {
  id: number
  support_ticket_id: number
  requested_by: number
  approved_by: number | null
  reason: string
  status: 'requested' | 'approved' | 'active' | 'denied' | 'revoked' | 'expired'
  expires_at: string
}
type Audit = { id: number, operator_name: string, event: string, support_ticket_id: number | null, grant_id: number | null, subject_id: number | null, reason: string | null, created_at: string }
type Diagnostics = { clinic: { name: string, clinic_type: string, is_active: boolean }, notifications: { pending: number, failed: number, sent: number } }

const session = useSupportApi()
const { api, token, busy, error, run } = session
const operator = ref<LiveOperator | null>(null)
const email = ref('')
const password = ref('')
const view = ref<PlatformView>('tickets')
const touchItems = computed(() => operator.value ? liveViews[operator.value.role].map(id => ({ id, ...platformSections[id] })) : [])
const filter = ref('')
const tickets = ref<SupportTicketRow[]>([])
const grants = ref<Grant[]>([])
const audit = ref<Audit[]>([])
const meta = ref<SupportPageMeta | null>(null)
const selected = ref<SupportTicketDetail | null>(null)
const selectedGrant = ref<number>()
const diagnostics = ref<{ data: Diagnostics, grantId: number, expires: number }>()
const reply = ref('')
const internal = ref(false)
const status = ref('')
const statusReason = ref('')
const accessReason = ref('')
const action = ref<GrantAction | ''>('')
const grantReason = ref('')
const notice = ref('')
const clock = ref(0)
let interval: ReturnType<typeof setInterval>

const grantStatuses = { requested: 'Diminta', approved: 'Disetujui', active: 'Aktif', denied: 'Ditolak', revoked: 'Dicabut', expired: 'Kedaluwarsa' }
const grantActions = { approve: 'Setujui', deny: 'Tolak', activate: 'Aktifkan 15 menit', revoke: 'Cabut' }
const activeGrant = computed(() => grants.value.find(grant => grant.id === selectedGrant.value))
const canReadDiagnostics = computed(() => activeGrant.value && activeGrant.value.requested_by === operator.value?.id
  && grantStatus(activeGrant.value) === 'active')
const visibleDiagnostics = computed(() => {
  const snapshot = diagnostics.value
  return snapshot && canReadDiagnostics.value && snapshot.grantId === selectedGrant.value && snapshot.expires > clock.value
    ? snapshot.data
    : null
})

onMounted(() => {
  clock.value = Date.now()
  interval = setInterval(() => {
    clock.value = Date.now()
    if (diagnostics.value && diagnostics.value.expires <= clock.value) diagnostics.value = undefined
  }, 1000)
})
onUnmounted(() => clearInterval(interval))

function grantStatus(grant: Grant) {
  return ['requested', 'approved', 'active'].includes(grant.status) && Date.parse(grant.expires_at) <= clock.value ? 'expired' : grant.status
}

function choices(grant: Grant): GrantAction[] {
  if (!operator.value) return []
  const { id, role } = operator.value
  const current = grantStatus(grant)
  const allowed: GrantAction[] = []
  if (current === 'requested' && grant.requested_by !== id && ['owner', 'security'].includes(role)) allowed.push('approve', 'deny')
  if (current === 'approved' && grant.requested_by === id && liveViews[role].includes('tickets')) allowed.push('activate')
  if (['requested', 'approved', 'active'].includes(current) && ['owner', 'security', 'admin'].includes(role)) allowed.push('revoke')
  return allowed
}

async function load(page = 1) {
  const query = { page, ...(view.value === 'tickets' && filter.value ? { status: filter.value } : {}) }
  switch (view.value) {
    case 'tickets': {
      const response = await api<SupportTicketRow[]>('/platform/tickets', { query })
      tickets.value = response.data
      meta.value = response.meta
      break
    }
    case 'access': {
      const response = await api<Grant[]>('/platform/access', { query })
      grants.value = response.data
      meta.value = response.meta
      if (!activeGrant.value || !canReadDiagnostics.value) diagnostics.value = undefined
      break
    }
    case 'audit': {
      const response = await api<Audit[]>('/platform/audit', { query })
      audit.value = response.data
      meta.value = response.meta
    }
  }
}

async function signIn() {
  let account: LiveOperator | undefined
  await run(async () => {
    const pass = password.value
    password.value = ''
    const { data } = await api<{ operator: LiveOperator, token: string }>('/platform/login', {
      method: 'POST', body: { email: email.value, password: pass }
    })
    account = data.operator
    token.value = data.token
  })
  if (!account) return
  operator.value = account
  await switchView(liveViews[account.role][0]!)
}

function signOut() {
  return run(async () => {
    await api('/platform/logout', { method: 'POST' })
    token.value = ''
  })
}

function switchView(target: PlatformView) {
  if (!operator.value || !liveViews[operator.value.role].includes(target) || busy.value) return
  view.value = target
  meta.value = null
  selected.value = null
  notice.value = ''
  error.value = ''
  inspectGrant()
  if (!isPlatformOperation(target)) return run(() => load())
}

async function showTicket(id: number, page = 1) {
  const { data } = await api<SupportTicketDetail>(`/platform/tickets/${id}`, { query: { message_page: page } })
  if (selected.value?.id !== id) {
    reply.value = ''
    statusReason.value = ''
    accessReason.value = ''
    notice.value = ''
    internal.value = operator.value?.role === 'engineering'
  }
  selected.value = data
  status.value = data.status
}

function postReply(id: number) {
  return run(async () => {
    await api(`/platform/tickets/${id}/messages`, { method: 'POST', body: { message: reply.value, internal: internal.value } })
    reply.value = ''
    notice.value = internal.value ? 'Catatan internal disimpan.' : 'Balasan dikirim ke pelapor.'
    await showTicket(id)
    await load(meta.value?.current_page)
  })
}

function updateStatus(id: number) {
  return run(async () => {
    const { data } = await api<SupportTicketDetail>(`/platform/tickets/${id}`, { method: 'PATCH', body: { status: status.value, reason: statusReason.value } })
    selected.value = data
    statusReason.value = ''
    notice.value = 'Status tiket diperbarui.'
    await load(meta.value?.current_page)
  })
}

function requestAccess(id: number) {
  return run(async () => {
    const { data } = await api<Grant>(`/platform/tickets/${id}/access`, { method: 'POST', body: { reason: accessReason.value } })
    accessReason.value = ''
    notice.value = `Permintaan #${data.id} dikirim ke peninjau.`
  })
}

function inspectGrant(id?: number) {
  selectedGrant.value = id
  diagnostics.value = undefined
  action.value = ''
  grantReason.value = ''
}

function updateGrant(id: number) {
  return run(async () => {
    const { data } = await api<Grant>(`/platform/access/${id}`, { method: 'PATCH', body: { action: action.value, reason: grantReason.value } })
    diagnostics.value = undefined
    action.value = ''
    grantReason.value = ''
    grants.value = grants.value.map(item => item.id === data.id ? data : item)
    notice.value = `Akses #${id} · ${grantStatuses[data.status]}.`
  })
}

function readDiagnostics(grant: Grant) {
  return run(async () => {
    diagnostics.value = undefined
    const { data } = await api<Diagnostics>(`/platform/access/${grant.id}/diagnostics`)
    diagnostics.value = { data, grantId: grant.id, expires: Date.parse(grant.expires_at) }
  })
}

function refresh() {
  return run(async () => {
    await load(meta.value?.current_page)
    if (view.value === 'tickets' && selected.value) await showTicket(selected.value.id)
  })
}

watch(token, (value) => {
  if (value) return
  operator.value = null
  tickets.value = []
  grants.value = []
  audit.value = []
  selected.value = null
  meta.value = null
  reply.value = ''
  statusReason.value = ''
  accessReason.value = ''
  notice.value = ''
  filter.value = ''
  inspectGrant()
})
</script>

<template>
  <main
    v-if="!operator"
    class="staff-public public-tracking support-portal"
  >
    <NuxtLink
      to="/"
      class="desk-wordmark"
    ><span class="desk-mark"><UIcon name="i-lucide-cross" /></span>Klinikku</NuxtLink>
    <h1>Panel platform</h1>
    <p
      v-if="error"
      class="desk-error"
      role="alert"
    >
      {{ error }}
    </p>
    <form
      class="desk-form staff-card"
      @submit.prevent="signIn"
    >
      <h2>Masuk sebagai operator</h2>
      <label>Email<input
        v-model.trim="email"
        type="email"
        autocomplete="username"
        required
      ></label>
      <label>Kata sandi<input
        v-model="password"
        type="password"
        autocomplete="current-password"
        required
      ></label>
      <button
        class="desk-button primary"
        :disabled="busy"
      >
        Masuk
      </button>
    </form>
  </main>
  <div
    v-else
    class="desk-shell platform-shell"
  >
    <aside class="desk-sidebar">
      <NuxtLink
        to="/"
        class="desk-wordmark"
        aria-label="Klinikku"
      ><span class="desk-mark"><UIcon name="i-lucide-cross" /></span><span class="workspace-wordmark-label">Klinikku</span></NuxtLink>
      <p class="desk-clinic">
        <UIcon name="i-lucide-building-2" /> Platform
      </p>
      <nav
        class="desk-nav"
        aria-label="Menu operator"
      >
        <button
          v-for="item in liveViews[operator.role]"
          :key="item"
          type="button"
          :class="{ current: view === item }"
          :aria-current="view === item ? 'page' : undefined"
          :disabled="busy"
          @click="switchView(item)"
        >
          <UIcon :name="platformSections[item].icon" />
          <span>{{ platformSections[item].label }}</span>
        </button>
      </nav>
      <div class="desk-sidebar-end">
        <p><strong>{{ operator.name }}</strong></p>
        <p class="staff-note">
          {{ platformActors[operator.role].label }}
        </p>
        <button
          type="button"
          class="desk-text-button"
          :disabled="busy"
          @click="signOut"
        >
          Keluar
        </button>
      </div>
    </aside>
    <WorkspaceTouchNav
      :items="touchItems"
      :priority="operator.role === 'cs' ? ['tickets', 'clinics'] : ['overview', 'clinics', 'tickets']"
      :active="view"
      :busy="busy"
      @select="switchView($event as PlatformView)"
    >
      <template #secondary>
        <p class="staff-note touch-menu-account">
          {{ operator.name }} · {{ platformActors[operator.role].label }}
        </p>
        <button
          type="button"
          class="touch-menu-item"
          :disabled="busy"
          @click="signOut"
        >
          <UIcon name="i-lucide-log-out" /><span>Keluar</span>
        </button>
      </template>
    </WorkspaceTouchNav>
    <main class="support-platform">
      <header
        class="support-heading desk-banner"
        :data-mode="view"
      >
        <h1
          :key="view"
          class="desk-arrival"
        >
          {{ view === 'overview' ? 'Ringkasan platform' : platformSections[view].label }}
        </h1>
        <button
          v-if="!isPlatformOperation(view)"
          type="button"
          class="desk-button secondary"
          :disabled="busy"
          @click="refresh"
        >
          Muat ulang
        </button>
      </header>
      <p
        v-if="error"
        class="desk-error"
        role="alert"
      >
        {{ error }}
      </p>
      <p
        v-if="notice"
        class="staff-note"
        role="status"
      >
        {{ notice }}
      </p>
      <LivePlatformOperations
        v-if="isPlatformOperation(view)"
        :key="view"
        :view="view"
        :operator="operator"
        :session="session"
        @navigate="switchView"
      />
      <div
        v-else-if="view === 'tickets'"
      >
        <section
          class="staff-card support-index"
          aria-label="Daftar tiket"
        >
          <label class="desk-form">Status tiket
            <select
              v-model="filter"
              :disabled="busy"
              @change="run(() => load())"
            >
              <option value="">Semua status</option>
              <option
                v-for="(label, key) in supportStatuses"
                :key="key"
                :value="key"
              >{{ label }}</option>
            </select>
          </label>
          <p
            v-if="!tickets.length"
            class="staff-note"
          >
            {{ busy ? 'Memuat tiket…' : 'Tidak ada tiket.' }}
          </p>
          <ul
            v-else
            class="support-rows"
          >
            <li
              v-for="row in tickets"
              :key="row.id"
            >
              <button
                type="button"
                class="support-row"
                :aria-pressed="selected?.id === row.id"
                :disabled="busy"
                @click="run(() => showTicket(row.id))"
              >
                <span>#{{ row.id }} {{ row.title }}<small>{{ row.reporter_type === 'patient' ? 'Pasien' : 'Staf' }} · {{ row.clinic?.name ?? `Klinik #${row.clinic_id}` }}</small></span>
                <small
                  class="clinic-dashboard-status"
                  :data-tone="statusTone(row.status)"
                >{{ supportStatuses[row.status] }}</small>
              </button>
            </li>
          </ul>
          <SupportPagination
            :meta="meta"
            :busy="busy"
            label="Halaman tiket"
            @page="run(() => load($event))"
          />
        </section>
        <UModal
          :open="!!selected"
          title="Detail tiket"
          :dismissible="!busy"
          :close="!busy"
          :ui="{ body: 'support-dialog', content: 'workspace-panel-screen' }"
          @update:open="!$event && (selected = null)"
        >
          <template #body>
            <p
              v-if="error || notice"
              :class="error ? 'desk-error' : 'staff-note'"
              :role="error ? 'alert' : 'status'"
            >
              {{ error || notice }}
            </p>
            <section
              v-if="selected"
              :key="selected.id"
              aria-label="Detail tiket"
            >
              <SupportThread
                :ticket="selected"
                :busy="busy"
                @page="run(() => showTicket(selected!.id, $event))"
              />
              <form
                v-if="selected.status !== 'resolved'"
                class="desk-form staff-card"
                @submit.prevent="postReply(selected.id)"
              >
                <label>Pesan<textarea
                  v-model.trim="reply"
                  rows="3"
                  maxlength="4000"
                  required
                /></label>
                <label class="support-checkbox"><input
                  v-model="internal"
                  type="checkbox"
                > Catatan internal</label>
                <button
                  class="desk-button primary"
                  :disabled="busy"
                >
                  {{ internal ? 'Simpan catatan internal' : 'Kirim balasan' }}
                </button>
              </form>
              <form
                class="desk-form staff-card"
                @submit.prevent="updateStatus(selected.id)"
              >
                <h2>Ubah status tiket</h2>
                <label>Status baru
                  <select
                    v-model="status"
                    required
                  >
                    <option
                      v-for="(label, key) in supportStatuses"
                      :key="key"
                      :value="key"
                    >{{ label }}</option>
                  </select>
                </label>
                <label>Alasan perubahan<input
                  v-model.trim="statusReason"
                  maxlength="500"
                  required
                ></label>
                <button
                  class="desk-button secondary"
                  :disabled="busy || status === selected.status"
                >
                  Simpan status
                </button>
              </form>
              <form
                v-if="selected.status !== 'resolved'"
                class="desk-form staff-card"
                @submit.prevent="requestAccess(selected.id)"
              >
                <h2>Minta akses diagnostik</h2>
                <label>Alasan akses<input
                  v-model.trim="accessReason"
                  maxlength="500"
                  required
                ></label>
                <button
                  class="desk-button secondary"
                  :disabled="busy"
                >
                  Kirim permintaan
                </button>
              </form>
            </section>
          </template>
        </UModal>
      </div>
      <div
        v-else-if="view === 'access'"
      >
        <section
          class="staff-card support-index"
          aria-label="Daftar akses diagnostik"
        >
          <p
            v-if="!grants.length"
            class="staff-note"
          >
            {{ busy ? 'Memuat permintaan…' : 'Belum ada permintaan akses.' }}
          </p>
          <ul
            v-else
            class="support-rows"
          >
            <li
              v-for="grant in grants"
              :key="grant.id"
            >
              <button
                type="button"
                class="support-row"
                :aria-pressed="grant.id === selectedGrant"
                :disabled="busy"
                @click="inspectGrant(grant.id)"
              >
                <span>Akses #{{ grant.id }}<small>Tiket #{{ grant.support_ticket_id }} · Operator #{{ grant.requested_by }}</small></span>
                <small>{{ grantStatuses[grantStatus(grant)] }}</small>
              </button>
            </li>
          </ul>
          <SupportPagination
            :meta="meta"
            :busy="busy"
            label="Halaman akses diagnostik"
            @page="run(() => load($event))"
          />
        </section>
        <UModal
          :open="!!activeGrant"
          title="Detail akses diagnostik"
          :dismissible="!busy"
          :close="!busy"
          :ui="{ body: 'support-dialog', content: 'workspace-panel-screen' }"
          @update:open="!$event && inspectGrant()"
        >
          <template #body>
            <p
              v-if="error || notice"
              :class="error ? 'desk-error' : 'staff-note'"
              :role="error ? 'alert' : 'status'"
            >
              {{ error || notice }}
            </p>
            <section
              v-if="activeGrant"
              :key="activeGrant.id"
              class="staff-card"
              aria-label="Detail akses diagnostik"
            >
              <h2>Akses #{{ activeGrant.id }} · Tiket #{{ activeGrant.support_ticket_id }}</h2>
              <p>{{ activeGrant.reason }}</p>
              <p class="staff-note">
                {{ grantStatuses[grantStatus(activeGrant)] }} · Tenggat {{ supportDate(activeGrant.expires_at) }}
              </p>
              <form
                v-if="choices(activeGrant).length"
                class="desk-form"
                @submit.prevent="updateGrant(activeGrant.id)"
              >
                <label>Tindakan
                  <select
                    v-model="action"
                    required
                  >
                    <option
                      value=""
                      disabled
                    >Pilih tindakan</option>
                    <option
                      v-for="item in choices(activeGrant)"
                      :key="item"
                      :value="item"
                    >{{ grantActions[item] }}</option>
                  </select>
                </label>
                <label>Alasan keputusan<input
                  v-model.trim="grantReason"
                  maxlength="500"
                  required
                ></label>
                <button
                  class="desk-button secondary"
                  :disabled="busy"
                >
                  Simpan keputusan
                </button>
              </form>
              <button
                v-if="canReadDiagnostics"
                type="button"
                class="desk-button primary"
                :disabled="busy"
                @click="readDiagnostics(activeGrant)"
              >
                Buka diagnostik
              </button>
              <dl
                v-if="visibleDiagnostics"
                class="support-diagnostics"
                aria-label="Diagnostik klinik"
              >
                <dt>Klinik</dt><dd>{{ visibleDiagnostics.clinic.name }}</dd>
                <dt>Jenis</dt><dd>{{ visibleDiagnostics.clinic.clinic_type.replaceAll('_', ' ') }}</dd>
                <dt>Status</dt><dd>{{ visibleDiagnostics.clinic.is_active ? 'Aktif' : 'Nonaktif' }}</dd>
                <dt>WhatsApp · 24 jam</dt><dd>{{ visibleDiagnostics.notifications.sent }} terkirim · {{ visibleDiagnostics.notifications.pending }} tertunda · {{ visibleDiagnostics.notifications.failed }} gagal</dd>
              </dl>
            </section>
          </template>
        </UModal>
      </div>
      <section
        v-else
        class="staff-card support-audit"
        aria-label="Aktivitas audit"
      >
        <p
          v-if="!audit.length"
          class="staff-note"
        >
          {{ busy ? 'Memuat audit…' : 'Belum ada aktivitas audit.' }}
        </p>
        <ul
          v-else
          class="support-rows"
        >
          <li
            v-for="item in audit"
            :key="item.id"
            class="support-message"
          >
            <strong>{{ auditEventLabels[item.event] ?? item.event }}</strong>
            <p class="staff-note">
              {{ item.operator_name }} · {{ supportDate(item.created_at) }}<span v-if="item.support_ticket_id"> · Tiket #{{ item.support_ticket_id }}</span><span v-if="item.grant_id"> · Akses #{{ item.grant_id }}</span><span v-if="item.subject_id"> · ID #{{ item.subject_id }}</span>
            </p>
            <p v-if="item.reason">
              {{ item.reason }}
            </p>
          </li>
        </ul>
        <SupportPagination
          :meta="meta"
          :busy="busy"
          label="Halaman audit"
          @page="run(() => load($event))"
        />
      </section>
    </main>
  </div>
</template>
