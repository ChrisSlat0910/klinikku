<script setup lang="ts">
import type { AccessRequest, PlatformActor, PlatformEntry, PlatformSection, PlatformTicket } from '~/utils/platform-preview'
import { isPlatformActor, platformActors, platformSections } from '~/utils/platform-preview'
import { statusTone } from '~/utils/status-tone'

const route = useRoute()
const demo = !useRuntimeConfig().public.apiBaseUrl
const store = usePlatformPreview()
const { data } = store
const actor = computed<PlatformActor>(() => isPlatformActor(route.query.role) ? route.query.role : 'admin')
const profile = computed(() => platformActors[actor.value])
const view = computed<PlatformSection>(() =>
  profile.value.views.find(section => section === route.query.view) ?? profile.value.home)
const touchItems = computed(() => profile.value.views.map(id => ({ id, ...platformSections[id], to: to(id) })))
const search = ref('')
const filter = ref('')
const selectedId = ref('')
const open = ref(false)
const action = ref('')
const reason = ref('')
const note = ref('')
const internal = ref(false)
const newName = ref('')
const error = ref('')
const toast = useToast()
const now = ref(Date.now())

useHead({ title: 'Panel platform | Klinikku', meta: [{ name: 'robots', content: 'noindex, nofollow' }] })

const entries = computed<PlatformEntry[]>(() => view.value === 'overview' ? [] : data.value[view.value])
const selected = computed(() => entries.value.find(row => row.id === selectedId.value))
const ticket = computed(() => view.value === 'tickets' ? selected.value as PlatformTicket | undefined : undefined)
const request = computed(() => view.value === 'access' ? selected.value as AccessRequest | undefined : undefined)
const statuses = computed(() => [...new Set(entries.value.map(statusFor))])
const filtered = computed(() => {
  const term = search.value.trim().toLowerCase()
  return entries.value.filter(row => (!filter.value || statusFor(row) === filter.value)
    && (!term || [row.id, row.title, row.summary, row.context].some(value => value.toLowerCase().includes(term))))
})
const canReply = computed(() => ['admin', 'cs', 'engineering'].includes(actor.value))
const canAdd = computed(() => (
  (view.value === 'onboarding' && ['admin', 'onboarding'].includes(actor.value))
  || (view.value === 'operators' && actor.value === 'owner')
  || (view.value === 'incidents' && ['admin', 'engineering', 'security'].includes(actor.value))
  || (view.value === 'tickets' && ['admin', 'cs'].includes(actor.value))
))
const newLabel = computed(() => ({ onboarding: 'Tambah calon klinik', operators: 'Tambah operator demo', incidents: 'Catat insiden', tickets: 'Buat tiket' })[view.value as 'onboarding' | 'operators' | 'incidents' | 'tickets'] ?? 'Tambah')
const choices = computed(() => {
  const row = selected.value
  if (!row) return []
  const role = actor.value
  if (view.value === 'tickets' && canReply.value) return ['Dalam penanganan', 'Dieskalasi', 'Selesai']
  if (view.value === 'incidents' && !row.id.startsWith('SVC') && ['admin', 'engineering', 'security'].includes(role)) return ['Investigasi', 'Pemulihan', 'Pulih']
  if (view.value === 'clinics' && role === 'admin') return ['Aktif', 'Ditangguhkan']
  if (view.value === 'onboarding' && ['admin', 'onboarding'].includes(role)) return ['Verifikasi', 'Siap aktivasi', 'Selesai']
  if (view.value === 'billing' && ['owner', 'billing'].includes(role)) return ['Terbuka', 'Lunas']
  if (view.value === 'operators' && role === 'owner') return ['Aktif', 'Nonaktif']
  if (view.value === 'configuration' && role === 'owner') return ['Aktif', 'Dijeda']
  if (request.value) {
    if (row.status === 'Diminta' && ['owner', 'security'].includes(role) && request.value.requestedBy !== role) return ['Disetujui', 'Ditolak']
    if (row.status === 'Disetujui' && ['admin', 'engineering', 'security'].includes(role)) return ['Aktif', 'Dicabut']
    if (statusFor(row) === 'Aktif' && ['owner', 'security', 'admin'].includes(role)) return ['Dicabut']
  }
  return []
})
const visibleChoices = computed(() => choices.value.filter(status => status !== selected.value?.status))
const showNotes = computed(() => !!ticket.value && ticket.value.status !== 'Selesai' && canReply.value)

function to(section: PlatformSection) {
  return { path: '/platform', query: { role: actor.value, view: section } }
}

function statusFor(row: PlatformEntry) {
  return view.value === 'access' && row.status === 'Aktif' && (row as AccessRequest).expires && (row as AccessRequest).expires! <= now.value
    ? 'Kedaluwarsa'
    : row.status
}

function inspect(row?: PlatformEntry) {
  selectedId.value = row?.id ?? ''
  action.value = ''
  reason.value = ''
  note.value = ''
  internal.value = actor.value === 'engineering'
  newName.value = ''
  error.value = ''
  open.value = true
}

function sendNote() {
  if (!ticket.value || !showNotes.value || !note.value.trim()) return
  store.reply(ticket.value, profile.value.label, note.value.trim(), internal.value || actor.value === 'engineering')
  note.value = ''
  toast.add({ title: 'Pesan demo dicatat.', color: 'success' })
}

function askAccess() {
  if (!ticket.value || !['cs', 'admin', 'engineering'].includes(actor.value) || !reason.value.trim()) return
  const current = ticket.value
  const exists = data.value.access.some(item => item.ticket === current.id && ['Diminta', 'Disetujui', 'Aktif'].includes(item.status)
    && (item.expires === undefined || item.expires > Date.now()))
  if (exists) {
    error.value = 'Tiket ini masih memiliki permintaan atau akses aktif.'
    return
  }
  const record: AccessRequest = {
    id: store.next('AKS'), title: 'Diagnostik tiket', summary: reason.value.trim(), context: current.context,
    status: 'Diminta', ticket: current.id, requestedBy: actor.value
  }
  data.value.access.unshift(record)
  store.log(profile.value.label, record, 'Akses diminta', current.id)
  reason.value = ''
  error.value = ''
  toast.add({ title: 'Permintaan akses demo dicatat.', color: 'success' })
}

function save() {
  error.value = ''
  const message = reason.value.trim()
  if (!message) return
  if (selected.value && visibleChoices.value.includes(action.value)) {
    if (action.value === 'Aktif' && request.value) request.value.expires = Date.now() + 15 * 60 * 1000
    store.change(actor.value, selected.value, action.value, message)
  } else if (!selected.value && canAdd.value && newName.value.trim()) {
    const title = newName.value.trim()
    if (view.value === 'tickets') store.createTicket('clinic', title, message, 'Klinik demo')
    else if (view.value === 'onboarding' || view.value === 'incidents' || view.value === 'operators') {
      const settings = { onboarding: ['ON', 'Verifikasi'], incidents: ['INC', 'Investigasi'], operators: ['OP', 'Nonaktif'] }[view.value]
      const entry = { id: store.next(settings[0]!), title, summary: message, status: settings[1]!, context: profile.value.label }
      data.value[view.value].unshift(entry)
      store.log(profile.value.label, entry, 'Dibuat', message)
    }
  } else return
  open.value = false
  toast.add({ title: 'Perubahan demo tersimpan.', color: 'success' })
}

function downloadAudit() {
  if (view.value !== 'audit' || !profile.value.views.some(section => section === 'audit')) return
  const url = URL.createObjectURL(new Blob([JSON.stringify(filtered.value, null, 2)], { type: 'application/json' }))
  const link = document.createElement('a')
  link.href = url
  link.download = 'audit-klinikku-demo.json'
  link.click()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}

watch([view, actor], () => {
  search.value = ''
  filter.value = ''
  open.value = false
})
useIntervalFn(() => {
  now.value = Date.now()
}, 15_000)
</script>

<template>
  <LivePlatformSupport v-if="!demo" />
  <div
    v-else
    class="desk-shell platform-shell"
  >
    <aside class="desk-sidebar">
      <NuxtLink
        to="/preview"
        class="desk-wordmark"
        aria-label="Klinikku"
      ><span class="desk-mark"><UIcon name="i-lucide-cross" /></span><span class="workspace-wordmark-label">Klinikku</span></NuxtLink>
      <p class="desk-clinic">
        <UIcon name="i-lucide-building-2" /> Panel platform
      </p>
      <nav
        class="desk-nav"
        aria-label="Navigasi platform"
      >
        <NuxtLink
          v-for="section in profile.views"
          :key="section"
          :to="to(section)"
          :class="{ current: view === section }"
          :aria-current="view === section ? 'page' : undefined"
        >
          <UIcon :name="platformSections[section].icon" /><span>{{ platformSections[section].label }}</span>
        </NuxtLink>
      </nav>
      <div class="desk-sidebar-end">
        <NuxtLink
          to="/preview"
          class="desk-text-button"
        >Pilih demo</NuxtLink>
      </div>
    </aside>
    <main class="desk-main">
      <div class="desk-topline">
        <div class="clinic-breadcrumb">
          <UIcon :name="platformSections[view].icon" /> {{ platformSections[view].label }}
        </div>
        <label class="desk-inline-field">Peran demo
          <select
            :value="actor"
            class="clinic-dashboard-select"
            @change="navigateTo({ path: '/platform', query: { role: ($event.target as HTMLSelectElement).value } })"
          >
            <option
              v-for="(item, key) in platformActors"
              :key="key"
              :value="key"
            >{{ item.label }}</option>
          </select>
        </label>
      </div>
      <section class="desk-content">
        <header
          class="desk-heading desk-banner"
          :data-mode="view"
        >
          <h1
            :key="view"
            class="desk-arrival"
          >
            {{ view === 'overview' ? 'Ringkasan platform' : platformSections[view].label }}
          </h1>
          <button
            v-if="canAdd"
            type="button"
            class="desk-button primary"
            @click="inspect()"
          >
            <UIcon name="i-lucide-plus" /> {{ newLabel }}
          </button>
          <button
            v-else-if="view === 'audit'"
            type="button"
            class="desk-button secondary"
            :disabled="!filtered.length"
            @click="downloadAudit"
          >
            <UIcon name="i-lucide-download" /> Unduh audit
          </button>
        </header>
        <div
          v-if="view === 'overview'"
          class="platform-overview"
        >
          <dl class="clinic-dashboard-metrics clinic-metric-cards">
            <div data-tone="green">
              <dt>Klinik aktif</dt><dd>{{ data.clinics.filter(row => row.status === 'Aktif').length }}</dd>
            </div>
            <div
              v-if="profile.views.some(section => section === 'tickets')"
              data-tone="blue"
            >
              <dt>Tiket terbuka</dt><dd>{{ data.tickets.filter(row => row.status !== 'Selesai').length }}</dd>
            </div>
            <div
              v-if="profile.views.some(section => section === 'incidents')"
              data-tone="rose"
            >
              <dt>Insiden terbuka</dt><dd>{{ data.incidents.filter(row => !['Pulih', 'Normal'].includes(row.status)).length }}</dd>
            </div>
            <div data-tone="violet">
              <dt>Permintaan akses</dt><dd>{{ data.access.filter(row => row.status === 'Diminta').length }}</dd>
            </div>
          </dl>
          <div class="clinic-dashboard-grid platform-overview-grid">
            <section class="clinic-dashboard-panel">
              <div class="clinic-dashboard-panel-header">
                <h2>Klinik</h2><NuxtLink
                  :to="to('clinics')"
                  class="desk-text-button"
                >Buka daftar</NuxtLink>
              </div>
              <ul class="clinic-dashboard-list">
                <li
                  v-for="row in data.clinics"
                  :key="row.id"
                >
                  <div><strong>{{ row.title }}</strong><small>{{ row.summary }}</small></div><span class="clinic-dashboard-status">{{ row.status }}</span>
                </li>
              </ul>
            </section>
            <section class="clinic-dashboard-panel">
              <div class="clinic-dashboard-panel-header">
                <h2>Akses cepat</h2>
              </div>
              <ul class="clinic-dashboard-list clinic-dashboard-links">
                <li
                  v-for="section in profile.views.filter(item => item !== 'overview')"
                  :key="section"
                >
                  <NuxtLink :to="to(section)"><UIcon :name="platformSections[section].icon" /> {{ platformSections[section].label }} <UIcon name="i-lucide-chevron-right" /></NuxtLink>
                </li>
              </ul>
            </section>
          </div>
        </div>
        <template v-else>
          <div class="desk-toolbar">
            <label class="desk-search"><UIcon name="i-lucide-search" /><input
              v-model="search"
              type="search"
              aria-label="Cari daftar"
              placeholder="Cari nama, ID, atau konteks"
            ></label>
            <select
              v-model="filter"
              aria-label="Filter status"
            >
              <option value="">
                Semua status
              </option><option
                v-for="status in statuses"
                :key="status"
              >
                {{ status }}
              </option>
            </select>
          </div>
          <div class="mobile-workspace">
            <ul
              v-if="filtered.length"
              class="mobile-work-stack mobile-work-grid"
            >
              <li
                v-for="row in filtered"
                :key="row.id"
              >
                <MobileWorkCard
                  :title="row.title"
                  :description="[row.id, row.context].filter(Boolean).join(' · ')"
                  :status="statusFor(row)"
                  :tone="statusTone(statusFor(row))"
                  :icon="platformSections[view].icon"
                  @click="inspect(row)"
                />
              </li>
            </ul>
            <p
              v-else
              class="mobile-work-empty"
            >
              Tidak ada data yang cocok dengan filter.
            </p>
          </div>
          <div class="desk-table-frame desktop-workspace">
            <table class="desk-table platform-table">
              <thead>
                <tr>
                  <th scope="col">
                    ID
                  </th><th scope="col">
                    Nama atau subjek
                  </th><th scope="col">
                    Konteks
                  </th><th scope="col">
                    Status
                  </th><th scope="col">
                    <span class="sr-only">Tindakan</span>
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="row in filtered"
                  :key="row.id"
                >
                  <td class="visit-number">
                    {{ row.id }}
                  </td>
                  <td><strong>{{ row.title }}</strong><small class="staff-note block">{{ row.summary }}</small></td>
                  <td data-label="Konteks">
                    {{ row.context }}
                  </td><td>
                    <span
                      class="clinic-dashboard-status"
                      :data-tone="statusTone(statusFor(row))"
                    >{{ statusFor(row) }}</span>
                  </td>
                  <td>
                    <button
                      type="button"
                      class="desk-text-button"
                      :aria-label="`Buka ${row.id}`"
                      @click="inspect(row)"
                    >
                      Buka <UIcon name="i-lucide-chevron-right" />
                    </button>
                  </td>
                </tr>
                <tr v-if="!filtered.length">
                  <td
                    colspan="5"
                    class="desk-empty"
                  >
                    Tidak ada data yang cocok dengan filter.
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>
      </section>
    </main>
    <WorkspaceTouchNav
      :items="touchItems"
      :priority="actor === 'cs' ? ['tickets', 'clinics'] : ['overview', 'clinics', 'tickets']"
      :active="view"
    >
      <template #secondary>
        <NuxtLink
          to="/preview"
          class="touch-menu-item"
        >
          <UIcon name="i-lucide-layout-grid" /><span>Pilih demo</span>
        </NuxtLink>
      </template>
    </WorkspaceTouchNav>
    <StaffActionPanel
      v-model:open="open"
      :title="selected?.title ?? newLabel"
      :subtitle="selected?.id"
      :action="(selected && action) || (!selected && canAdd) ? 'Simpan perubahan' : undefined"
      :error="error"
      @submit="save"
    >
      <template v-if="selected">
        <p>{{ selected.summary }}</p><p class="staff-note">
          {{ selected.context }} · {{ statusFor(selected) }}
        </p>
        <p
          v-if="request"
          class="staff-note"
        >
          Tiket {{ request.ticket }} · {{ platformActors[request.requestedBy].label }}<template v-if="request.expires">
            · Berakhir {{ new Date(request.expires).toLocaleTimeString('id-ID') }}
          </template>
        </p>
      </template>
      <template v-if="ticket">
        <h3 class="font-semibold">
          Percakapan
        </h3>
        <ul class="staff-detail-list">
          <li
            v-for="message in ticket.messages"
            :key="message.id"
          >
            <div><strong>{{ message.author }}</strong> <small v-if="message.internal">· Internal</small><p>{{ message.text }}</p></div>
          </li>
        </ul>
        <label
          v-if="showNotes"
          class="desk-field"
        >Pesan <textarea
          v-model.trim="note"
          maxlength="1200"
          rows="3"
        /></label>
        <label
          v-if="showNotes && actor !== 'engineering'"
          class="staff-inline-form"
        ><input
          v-model="internal"
          type="checkbox"
        > Catatan internal</label>
        <button
          v-if="showNotes"
          type="button"
          class="desk-button secondary"
          :disabled="!note.trim()"
          @click="sendNote"
        >
          Catat pesan
        </button>
      </template>
      <label
        v-if="!selected"
        class="desk-field"
      >Nama atau subjek <input
        v-model.trim="newName"
        required
        maxlength="120"
      ></label>
      <label
        v-if="visibleChoices.length"
        class="desk-field"
      >Ubah status
        <select v-model="action"><option value="">Pilih status</option><option
          v-for="choice in visibleChoices"
          :key="choice"
        >{{ choice }}</option></select>
      </label>
      <label
        v-if="!selected || action || (ticket && showNotes)"
        class="desk-field"
      >
        {{ selected ? 'Alasan perubahan atau tujuan akses' : 'Keterangan' }} <textarea
          v-model.trim="reason"
          :required="!selected || !!action"
          maxlength="1200"
          rows="3"
        />
      </label>
      <button
        v-if="ticket && showNotes"
        type="button"
        class="desk-button secondary"
        :disabled="!reason.trim()"
        @click="askAccess"
      >
        Minta akses diagnostik
      </button>
    </StaffActionPanel>
  </div>
</template>
