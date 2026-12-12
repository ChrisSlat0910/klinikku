<script setup lang="ts">
import type { Appointment, ConsultationRoom, Patient, QueueStatus, Visit } from '~/utils/front-desk'
import { appointmentStatus, statusText, matchesPatient } from '~/utils/front-desk'
import { clinicPreviewRoles, clinicRoleLabel } from '~/utils/clinic-preview'
import { workspaces } from '~/utils/staff-workspaces'
import { statusTone } from '~/utils/status-tone'

const desk = useFrontDesk()
const { staff, visits, doctors, directory, appointments, now } = desk
const route = useRoute()
const workspaceMounted = useMounted()
const compactWidth = useMediaQuery('(max-width: 699px), (max-width: 880px) and (max-height: 500px)')
const calendarWidth = useMediaQuery('(min-width: 1000px) and (min-height: 501px)')
const desktopWidth = useMediaQuery('(min-width: 1200px) and (pointer: fine), (min-width: 1441px)')
const compactWorkspace = computed(() => workspaceMounted.value && compactWidth.value)
const calendarFits = computed(() => !workspaceMounted.value || calendarWidth.value)
const queueSearch = ref('')
const patientSearch = ref('')
const appliedPatientSearch = ref('')
const patientPage = ref(1)
const doctorFilter = ref(0)
const statusFilter = ref<QueueStatus | ''>('')
const queueMode = ref<'table' | 'board'>('table')
const recentVisit = ref<{ id: number, version: number } | null>(null)
const reducedMotion = usePreferredReducedMotion()
const visibility = useDocumentVisibility()
const selectedId = ref<number | null>(desk.demo ? 25 : null)
const queueDetailOpen = ref(false)
const appointmentDate = ref(desk.clinicDate())
const appointmentDoctor = ref(0)
const preferredAppointmentView = ref<'list' | 'calendar'>()
const appointmentView = computed({
  get: () => calendarFits.value
    ? preferredAppointmentView.value ?? (!workspaceMounted.value || desktopWidth.value ? 'calendar' : 'list')
    : 'list',
  set: (value: 'list' | 'calendar') => { preferredAppointmentView.value = value }
})
const requestedVisitId = ref<number | null>(null)
const highlightedPatient = ref<Patient | null>(null)
const claimPatient = ref<Patient | null>(null)
const claimOpen = ref(false)
const patientCard = shallowRef<Patient>()
const patientCardOpen = ref(false)
const appointmentCardId = ref<number>()
const appointmentCardOpen = ref(false)
const modal = ref<'visit' | 'patient' | 'appointment' | null>(null)
const confirm = ref<{ type: 'complete' | 'cancel' | 'checkIn', id: number, name: string } | null>(null)
const roomOpen = ref(false)
const roomLoading = ref(false)
const roomError = ref('')
const rooms = ref<ConsultationRoom[]>([])
const roomChoice = ref<number | null>(null)
const roomVisit = ref<Visit>()
const transferDoctor = ref(0)
const transferring = ref(false)
const busy = ref(false)
const loading = ref(false)
const loadError = ref('')
const queueSyncError = ref(false)
const actionError = ref('')
const modalError = ref('')
const toast = useToast()
const email = ref('')
const password = ref('')
const loginError = ref('')

const canRegister = computed(() => desk.can('queue.register') && staff.value?.clinic.feature_flags.walk_in)
const displayPath = computed(() => !desk.demo && staff.value?.clinic.id && doctorFilter.value
  ? `/display/${staff.value.clinic.id}/${doctorFilter.value}`
  : undefined)
const navigation = computed(() => [
  { id: 'dashboard', label: 'Ringkasan', icon: 'i-lucide-layout-dashboard', group: '', enabled: true },
  { id: 'queue', label: 'Antrean', icon: 'i-lucide-list-ordered', group: 'Kunjungan', enabled: desk.can('queue.view') },
  { id: 'patients', label: 'Pasien', icon: 'i-lucide-contact-round', group: 'Kunjungan', enabled: desk.can('queue.register') },
  { id: 'appointments', label: 'Janji temu', icon: 'i-lucide-calendar-days', group: 'Kunjungan', enabled: desk.can('queue.view') && staff.value?.clinic.feature_flags.queue_appointment },
  ...workspaces.map(item => ({
    ...item,
    enabled: desk.can(item.permission) && (!('feature' in item) || staff.value?.clinic.feature_flags[item.feature])
  }))
].filter(item => item.enabled))
const navGroups = computed(() => [...new Set(navigation.value.map(item => item.group))]
  .map(label => ({ label, items: navigation.value.filter(item => item.group === label) })))
const touchItems = computed(() => navigation.value.map(item => ({
  ...item,
  to: { query: { ...(desk.demo ? { demo: desk.demoProfile.value } : {}), view: item.id } }
})))
const touchPriority = computed(() => {
  const roles = staff.value?.roles ?? []
  if (roles.includes('front_desk')) return ['queue', 'appointments', 'patients', 'cashier']
  if (roles.some(role => role === 'dokter' || role === 'dokter_pj')) return ['queue', 'clinical', 'prescriptions']
  if (roles.includes('apoteker')) return ['dashboard', 'prescriptions', 'inventory']
  if (roles.includes('perawat')) return ['queue', 'clinical', 'appointments']
  if (roles.includes('analis')) return ['dashboard', 'lab']
  return ['dashboard', 'reports', 'staff']
})
const section = computed(() => navigation.value.find(item => item.id === route.query.view)?.id ?? 'dashboard')
const tabletTabs = computed(() => {
  const roles = staff.value?.roles ?? []
  const workspace = roles.some(role => role === 'dokter' || role === 'dokter_pj')
    ? ['clinical', 'appointments', 'prescriptions', 'lab']
    : roles.includes('front_desk') ? ['patients', 'appointments', 'queue', 'cashier'] : touchPriority.value
  const preferred = [...new Set(['dashboard', ...workspace])]
  const visible = preferred.flatMap(id => touchItems.value.filter(item => item.id === id))
  const selected = touchItems.value.find(item => item.id === section.value)
  if (!selected || visible.some(item => item.id === selected.id)) return visible
  return [...visible.slice(0, 4), selected]
})
const workspaceScroll = ref<HTMLElement | null>(null)
const dashboardLinks = computed(() => navigation.value.filter(item => item.id !== 'dashboard')
  .map(({ id, label, icon }) => ({ view: id, label, icon })))
const activeNav = computed(() => navigation.value.find(item => item.id === section.value))
const selected = computed(() => visits.value.find(visit => visit.id === selectedId.value))
const lastCalled = computed(() => [...visits.value].filter(visit => visit.status === 'called')
  .sort((first, second) => (second.called_at ?? second.created_at).localeCompare(first.called_at ?? first.created_at))[0])
const filteredVisits = computed(() => {
  const term = queueSearch.value.trim().toLocaleLowerCase('id')
  return visits.value.filter(visit =>
    (!doctorFilter.value || visit.doctor_id === doctorFilter.value)
    && (!statusFilter.value || visit.status === statusFilter.value)
    && (!term || `${visit.patient_name} ${visit.queue_number}`.toLocaleLowerCase('id').includes(term))
  )
})
const summaries = computed(() => [
  { label: 'Menunggu', value: visits.value.filter(item => item.status === 'waiting').length, tone: 'waiting' },
  { label: 'Dipanggil', value: visits.value.filter(item => item.status === 'called').length, tone: 'called' },
  { label: 'Sedang dilayani', value: visits.value.filter(item => item.status === 'in_progress').length, tone: 'active' },
  { label: 'Selesai', value: visits.value.filter(item => item.status === 'done').length, tone: 'complete' }
])
const boardColumns = computed(() => (Object.keys(statusText) as QueueStatus[])
  .map(status => ({ status, label: statusText[status], visits: filteredVisits.value.filter(visit => visit.status === status) }))
  .filter(column => column.status !== 'skipped' || column.visits.length))
const queueLanes = computed(() => (['in_progress', 'called', 'waiting', 'done', 'skipped'] as const)
  .flatMap(status => boardColumns.value.filter(column => column.status === status && column.visits.length)))
const visiblePatients = computed(() => desk.demo
  ? directory.value.filter(patient => matchesPatient(patient, appliedPatientSearch.value)).slice((patientPage.value - 1) * 20, patientPage.value * 20)
  : directory.value
)
const visibleAppointments = computed(() => appointments.value
  .filter(item => desk.clinicDate(Date.parse(item.scheduled_at)) === appointmentDate.value)
  .filter(item => !appointmentDoctor.value || item.doctor?.id === appointmentDoctor.value)
  .sort((first, second) => first.scheduled_at.localeCompare(second.scheduled_at))
)
const appointmentCard = computed(() => appointments.value.find(item => item.id === appointmentCardId.value))

function patientRecordLink(patient: Patient) {
  return { query: { ...(desk.demo ? { demo: desk.demoProfile.value } : {}), view: 'clinical', patient: patient.id } }
}

function inspectAppointment(item: Appointment) {
  appointmentCardId.value = item.id
  appointmentCardOpen.value = true
}

function confirmAppointment(item: Appointment, type: 'checkIn' | 'cancel') {
  appointmentCardOpen.value = false
  actionError.value = ''
  confirm.value = { type, id: item.id, name: item.patient?.name || 'pasien' }
}
const today = computed(() => formatDate(now.value, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }))
const clock = computed(() => clockTime(now.value))
const modalOpen = computed({
  get: () => modal.value !== null,
  set: (open) => {
    if (!open && !busy.value) modal.value = null
  }
})
const confirmOpen = computed({
  get: () => confirm.value !== null,
  set: (open) => {
    if (!open && !busy.value) confirm.value = null
  }
})
const confirmTitles = { complete: 'Selesaikan kunjungan?', cancel: 'Batalkan janji temu?', checkIn: 'Catat kedatangan pasien?' }
const confirmLabels = { complete: 'Selesaikan', cancel: 'Batalkan janji temu', checkIn: 'Masukkan ke antrean' }
const modalTitle = computed(() => modal.value === 'visit' ? 'Daftarkan kunjungan' : modal.value === 'patient' ? 'Buat profil pasien' : 'Buat janji temu')
const initials = computed(() => staff.value?.name.split(' ').slice(0, 2).map(word => word[0]).join('').toUpperCase())
const roleLabel = computed(() => desk.demo
  ? clinicPreviewRoles[desk.demoProfile.value].label
  : staff.value?.roles.map(clinicRoleLabel).join(', ') || 'Staf klinik')

function formatDate(value: string | number, options: Intl.DateTimeFormatOptions) {
  return new Intl.DateTimeFormat('id-ID', { timeZone: staff.value?.clinic.timezone || 'Asia/Jakarta', ...options }).format(new Date(value))
}

function clockTime(value: string | number) {
  return formatDate(value, { hour: '2-digit', minute: '2-digit', hour12: false })
}

function wait(visit: Visit) {
  const until = visit.status === 'waiting' ? now.value : Date.parse(visit.called_at ?? '')
  if (visit.status === 'skipped' || !Number.isFinite(until)) return '—'
  return `${Math.max(0, Math.floor((until - Date.parse(visit.created_at)) / 60_000))} mnt`
}

function doctorFor(visit: Visit) {
  return doctors.value.find(doctor => doctor.id === visit.doctor_id) ?? visit.doctor
}

function errorMessage(error: unknown, fallback: string) {
  if (error && typeof error === 'object' && 'data' in error) {
    const data = error.data as { error?: { code?: string }, errors?: Record<string, string[]> } | undefined
    if (data?.error?.code === 'PATIENT_EXISTS') return 'Pasien dengan NIK ini sudah terdaftar. Cari profilnya terlebih dahulu.'
    if (data?.error?.code === 'SLOT_NO_LONGER_AVAILABLE') return 'Slot sudah terisi. Pilih waktu lain.'
    if (data?.error?.code === 'CONFLICT') return 'Status sudah berubah. Muat ulang antrean dan coba lagi.'
  }
  return error instanceof Error && error.name === 'Error' ? error.message : fallback
}

let reloadRequested = false
function positiveId(value: unknown) {
  if (typeof value !== 'string' || !/^\d+$/.test(value)) return 0
  const id = Number(value)
  return Number.isSafeInteger(id) && id > 0 ? id : 0
}

async function refresh(background = false) {
  if (!['queue', 'clinical', 'patients', 'appointments'].includes(section.value)) return
  if (loading.value) {
    if (!background) reloadRequested = true
    return
  }
  loading.value = true
  if (!background) loadError.value = ''
  try {
    if (section.value === 'queue') await desk.loadQueue(!background)
    if (section.value === 'clinical') await desk.loadQueue()
    if (section.value === 'patients') await desk.listPatients(appliedPatientSearch.value, patientPage.value)
    if (section.value === 'appointments') await Promise.all([desk.loadQueue(), desk.listAppointments(appointmentDate.value)])
    if (!background && section.value === 'queue' && selectedId.value === null) selectedId.value = filteredVisits.value[0]?.id ?? null
    loadError.value = ''
    if (section.value === 'queue') queueSyncError.value = false
  } catch {
    if (background && visits.value.length) queueSyncError.value = true
    else loadError.value = 'Data belum bisa dimuat. Periksa koneksi lalu coba lagi.'
  } finally {
    loading.value = false
    if (reloadRequested) {
      reloadRequested = false
      void refresh()
    }
  }
}

async function login() {
  if (busy.value) return
  busy.value = true
  loginError.value = ''
  try {
    await desk.signIn(email.value, password.value)
    password.value = ''
    appointmentDate.value = desk.clinicDate()
  } catch {
    loginError.value = 'Gagal masuk. Periksa email, kata sandi, dan koneksi ke server.'
  } finally {
    busy.value = false
  }
}

async function logout() {
  try {
    await desk.signOut()
  } catch {
    toast.add({ title: 'Sesi lokal ditutup. Server belum mengonfirmasi logout.', color: 'warning' })
  }
  await navigateTo('/')
}

function openForm(mode: NonNullable<typeof modal.value>, patient: Patient | null = null) {
  highlightedPatient.value = patient
  modalError.value = ''
  modal.value = mode
  if (mode !== 'patient' && !doctors.value.length) {
    void desk.loadQueue().catch(() => {
      if (modal.value === mode) modalError.value = 'Daftar dokter belum bisa dimuat. Buka kembali formulir untuk mencoba lagi.'
    })
  }
}

async function submitForm(payload: { patient: Patient | null, identity: { name: string, phone: string, nik: string }, doctorId: number, complaint: string, datetime: string }) {
  if (busy.value || !modal.value) return
  busy.value = true
  modalError.value = ''
  try {
    if (modal.value !== 'patient' && !payload.doctorId) {
      modalError.value = 'Pilih dokter terlebih dahulu.'
      return
    }
    if (modal.value === 'appointment' && !payload.datetime) {
      modalError.value = 'Pilih jam kunjungan yang tersedia.'
      return
    }
    const patient = payload.patient ?? await desk.createPatient(payload.identity)
    highlightedPatient.value = patient
    if (modal.value === 'visit') {
      const visit = await desk.register(patient, payload.doctorId, payload.complaint)
      queueSearch.value = ''
      doctorFilter.value = 0
      statusFilter.value = ''
      selectedId.value = visit.id
      toast.add({ title: `Nomor antrean ${visit.queue_number} terbit.`, color: 'success' })
      if (section.value !== 'queue') await navigateTo({ query: { view: 'queue' } })
      markVisitChanged(visit.id)
    } else if (modal.value === 'appointment') {
      await desk.book(patient, payload.doctorId, payload.datetime, payload.complaint)
      appointmentDate.value = desk.clinicDate(Date.parse(payload.datetime))
      toast.add({ title: 'Janji temu tersimpan.', color: 'success' })
    } else {
      toast.add({ title: `Profil ${patient.name} tersimpan.`, color: 'success' })
      await refresh()
    }
    modal.value = null
  } catch (error) {
    modalError.value = errorMessage(error, 'Data belum tersimpan. Periksa isian dan coba lagi.')
  } finally {
    busy.value = false
  }
}

function markVisitChanged(id: number) {
  recentVisit.value = { id, version: (recentVisit.value?.version ?? 0) + 1 }
}

function chooseVisit(visit: Visit) {
  selectedId.value = visit.id
  transferring.value = false
  transferDoctor.value = 0
  actionError.value = ''
  queueDetailOpen.value = true
}

async function changeVisit(visit: Visit, action: 'call' | 'complete' | 'transfer') {
  if (busy.value) return
  busy.value = true
  actionError.value = ''
  try {
    await desk.updateVisit(visit, action, action === 'transfer' ? transferDoctor.value : undefined)
    markVisitChanged(visit.id)
    transferring.value = false
    confirm.value = null
    toast.add({ title: action === 'call' ? `Antrean ${visit.queue_number} dipanggil.` : action === 'transfer' ? 'Dokter tujuan diperbarui.' : 'Kunjungan selesai.', color: 'success' })
  } catch (error) {
    actionError.value = errorMessage(error, 'Tindakan belum berhasil. Coba lagi.')
  } finally {
    busy.value = false
  }
}

async function confirmAction() {
  if (!confirm.value || busy.value) return
  const decision = confirm.value
  if (decision.type === 'complete') {
    const visit = visits.value.find(item => item.id === decision.id)
    if (visit) await changeVisit(visit, 'complete')
    return
  }
  busy.value = true
  actionError.value = ''
  try {
    if (decision.type === 'checkIn') {
      const booking = appointments.value.find(item => item.id === decision.id)
      if (!booking) return
      const visit = await desk.checkInAppointment(booking)
      toast.add({ title: `Pasien masuk antrean ${visit.queue_number}.`, color: 'success' })
    } else {
      await desk.cancelAppointment(decision.id)
      toast.add({ title: 'Janji temu dibatalkan.', color: 'success' })
    }
    confirm.value = null
  } catch (error) {
    actionError.value = httpConflict(error)
      ? 'Status atau tanggal janji temu sudah berubah. Muat ulang daftar sebelum mencoba lagi.'
      : 'Perubahan janji temu belum tersimpan. Coba lagi.'
  } finally {
    busy.value = false
  }
}

function httpConflict(error: unknown) {
  return !!error && typeof error === 'object' && 'statusCode' in error && error.statusCode === 409
}

async function openRoomPicker(visit: Visit) {
  roomVisit.value = visit
  roomChoice.value = visit.room_id ?? null
  rooms.value = []
  roomOpen.value = true
  await refreshRooms()
}

async function refreshRooms() {
  roomLoading.value = true
  roomError.value = ''
  try {
    rooms.value = await desk.listRooms()
  } catch {
    roomError.value = 'Daftar ruang belum bisa dimuat. Coba lagi.'
  } finally {
    roomLoading.value = false
  }
}

async function saveRoomAssignment() {
  const visit = roomVisit.value
  if (!visit || busy.value || roomLoading.value) return
  roomError.value = ''
  busy.value = true
  try {
    await desk.assignRoom(visit, roomChoice.value)
    roomOpen.value = false
    markVisitChanged(visit.id)
    toast.add({ title: roomChoice.value === null ? 'Ruang dilepaskan dari kunjungan.' : 'Ruang pemeriksaan ditetapkan.', color: 'success' })
  } catch (error) {
    if (httpConflict(error)) {
      await refreshRooms()
      roomError.value = 'Ruang sudah digunakan atau status kunjungan berubah. Pilih ruang yang tersedia atau muat ulang antrean.'
    } else {
      roomError.value = 'Penempatan ruang belum tersimpan. Coba lagi.'
    }
  } finally {
    busy.value = false
  }
}

async function openCheckedInVisit(id: number) {
  const visit = visits.value.find(item => item.id === id)
  if (!visit) return
  queueSearch.value = ''
  doctorFilter.value = 0
  statusFilter.value = ''
  await navigateTo({ query: { view: 'queue' } })
  chooseVisit(visit)
}

function searchDirectory() {
  patientPage.value = 1
  appliedPatientSearch.value = patientSearch.value.trim()
  void refresh()
}

function changePatientPage(page: number) {
  patientPage.value = page
  void refresh()
}

let interval: ReturnType<typeof setInterval> | undefined
let queueInterval: ReturnType<typeof setInterval> | undefined
onMounted(() => {
  now.value = Date.now()
  appointmentDate.value = desk.clinicDate()
  interval = setInterval(() => {
    now.value = Date.now()
  }, 30_000)
  if (!desk.demo) {
    queueInterval = setInterval(() => {
      if (visibility.value === 'visible' && section.value === 'queue' && !busy.value && !modal.value && !confirm.value && !roomOpen.value) void refresh(true)
    }, 15_000)
  }
  void refresh()
})
onUnmounted(() => {
  clearInterval(interval)
  clearInterval(queueInterval)
})
watch(section, () => {
  queueDetailOpen.value = false
  if (compactWorkspace.value) window.scrollTo({ top: 0, behavior: 'instant' })
  if (workspaceScroll.value) workspaceScroll.value.scrollTop = 0
}, { flush: 'post' })
watch([section, staff], () => {
  void refresh()
})
watch(() => [route.query.view, route.query.status, route.query.doctor, route.query.visit, route.query.appointment], () => {
  if (route.query.view === 'queue') {
    doctorFilter.value = positiveId(route.query.doctor)
    const status = route.query.status
    statusFilter.value = typeof status === 'string' && Object.hasOwn(statusText, status) ? status as QueueStatus : ''
    requestedVisitId.value = positiveId(route.query.visit) || null
    if (requestedVisitId.value || statusFilter.value || doctorFilter.value) {
      queueSearch.value = ''
      if (!requestedVisitId.value) selectedId.value = filteredVisits.value[0]?.id ?? null
    }
  }
  if (route.query.view === 'appointments') {
    appointmentDoctor.value = positiveId(route.query.doctor)
    if (positiveId(route.query.appointment)) {
      appointmentDate.value = desk.clinicDate()
      appointmentView.value = 'list'
    }
  }
}, { immediate: true })
let inspectedAppointment: number | undefined
watch([section, () => route.query.appointment, appointments], ([workspace, requested, rows]) => {
  const id = workspace === 'appointments' ? positiveId(requested) : 0
  if (!id) {
    inspectedAppointment = undefined
    return
  }
  if (inspectedAppointment === id) return
  const item = rows.find(row => row.id === id)
  if (item) {
    inspectedAppointment = id
    inspectAppointment(item)
  }
}, { immediate: true })
watch([requestedVisitId, visits, section], ([id, items, workspace]) => {
  if (!id || workspace !== 'queue') return
  const entry = items.find(visit => visit.id === id)
  if (entry) {
    chooseVisit(entry)
    requestedVisitId.value = null
  }
}, { immediate: true })
watch(staff, (account) => {
  if (account) return
  modal.value = null
  confirm.value = null
  claimOpen.value = false
  roomOpen.value = false
  roomVisit.value = undefined
  rooms.value = []
  claimPatient.value = null
  highlightedPatient.value = null
  selectedId.value = null
  requestedVisitId.value = null
  queueDetailOpen.value = false
  queueSearch.value = ''
  patientSearch.value = ''
  appliedPatientSearch.value = ''
  patientPage.value = 1
  doctorFilter.value = 0
  appointmentDoctor.value = 0
  statusFilter.value = ''
})
watch([appointmentDate, appointmentView], () => {
  if (section.value === 'appointments' && appointmentView.value === 'list') void refresh()
})
watch(recentVisit, (change) => {
  if (!change || reducedMotion.value === 'reduce') return
  const entry = [...document.querySelectorAll<HTMLElement>(`[data-queue-entry="${change.id}"]`)].find(element => element.getClientRects().length)
  const targets = entry?.tagName === 'TR' ? entry.querySelectorAll('td') : entry ? [entry] : []
  for (const element of targets) {
    element.getAnimations().forEach(animation => animation.cancel())
    element.animate([{ backgroundColor: '#bdebe1' }, {}], {
      duration: 280,
      easing: 'cubic-bezier(0.23, 1, 0.32, 1)'
    })
  }
}, { flush: 'post' })
</script>

<template>
  <div
    v-if="!staff"
    class="desk-sign-in"
  >
    <div class="desk-sign-card">
      <div class="desk-wordmark">
        <span class="desk-mark"><UIcon name="i-lucide-cross" /></span> Klinikku
      </div>
      <h1>Masuk ke Klinikku</h1>
      <p>Ruang kerja staf klinik</p>
      <form
        class="desk-form"
        @submit.prevent="login"
      >
        <label class="desk-field">Email staf <input
          v-model="email"
          type="email"
          autocomplete="username"
          required
        ></label>
        <label class="desk-field">Kata sandi <input
          v-model="password"
          type="password"
          autocomplete="current-password"
          required
        ></label>
        <p
          v-if="loginError"
          class="desk-error"
          role="alert"
        >
          {{ loginError }}
        </p>
        <button
          class="desk-button primary"
          :disabled="busy"
        >
          {{ busy ? 'Memeriksa akun…' : 'Masuk' }}
        </button>
      </form>
    </div>
  </div>

  <div
    v-else
    class="desk-shell clinic-workspace"
  >
    <a
      href="#desk-content"
      class="desk-skip"
    >Lewati ke konten</a>
    <aside class="desk-sidebar">
      <NuxtLink
        to="/"
        class="desk-wordmark"
        aria-label="Klinikku"
      ><span class="desk-mark"><UIcon name="i-lucide-cross" /></span><span class="workspace-wordmark-label">Klinikku</span></NuxtLink>
      <nav
        class="desk-nav"
        aria-label="Navigasi staf"
      >
        <div
          v-for="group in navGroups"
          :key="group.label"
          class="desk-nav-group"
        >
          <p v-if="group.label">
            {{ group.label }}
          </p>
          <NuxtLink
            v-for="item in group.items"
            :key="item.id"
            :to="{ query: { ...(desk.demo ? { demo: desk.demoProfile.value } : {}), view: item.id } }"
            :class="{ current: section === item.id }"
            :aria-current="section === item.id ? 'page' : undefined"
            :aria-label="item.label"
            :title="item.label"
          >
            <UIcon :name="item.icon" /><span>{{ item.label }}</span>
          </NuxtLink>
        </div>
      </nav>
      <div class="desk-sidebar-end">
        <NuxtLink
          v-if="!desk.demo"
          to="/bantuan?sebagai=klinik"
          class="desk-text-button desk-help-link"
          aria-label="Bantuan"
          title="Bantuan"
        >
          <UIcon name="i-lucide-circle-help" /> <span>Bantuan</span>
        </NuxtLink>
        <NuxtLink
          v-if="desk.demo"
          class="desk-demo"
          to="/preview"
          aria-label="Pilih demo"
          title="Pilih demo"
        >
          <UIcon name="i-lucide-layout-grid" /> <span>Pilih demo</span>
        </NuxtLink>
        <div class="clinic-identity">
          <UIcon name="i-lucide-building-2" />
          <strong>{{ staff.clinic.name }}</strong>
        </div>
      </div>
    </aside>

    <main class="desk-main">
      <div class="desk-topline">
        <div
          class="clinic-breadcrumb"
          :title="staff.clinic.name"
        >
          <span
            class="workspace-compact-brand"
            aria-hidden="true"
          ><UIcon name="i-lucide-cross" /></span>
          <UIcon
            v-if="activeNav"
            :name="activeNav.icon"
          />
          <span>{{ activeNav?.label ?? 'Ruang kerja staf' }}</span>
        </div>
        <NuxtLink
          class="tablet-workspace-brand"
          :to="touchItems[0]?.to ?? '/'"
          aria-label="Klinikku, Ringkasan"
        >
          <span class="desk-mark"><UIcon name="i-lucide-cross" /></span> Klinikku
        </NuxtLink>
        <nav
          class="tablet-workspace-tabs"
          aria-label="Navigasi tablet"
        >
          <NuxtLink
            v-for="item in tabletTabs"
            :key="item.id"
            :to="item.to"
            :aria-current="section === item.id ? 'page' : undefined"
          >{{ item.label }}</NuxtLink>
        </nav>
        <div class="clinic-top-actions">
          <ClinicPageFinder :links="dashboardLinks" />
          <select
            v-if="desk.demo"
            :value="desk.demoProfile.value"
            aria-label="Peran demo klinik"
            class="clinic-dashboard-select staff-preview-select"
            @change="navigateTo({ path: '/', query: { demo: ($event.target as HTMLSelectElement).value } })"
          >
            <option
              v-for="(item, role) in clinicPreviewRoles"
              :key="role"
              :value="role"
            >
              {{ item.label }}
            </option>
          </select>
          <template v-else>
            <UIcon name="i-lucide-clock-3" /> <time>{{ clock }}</time>
          </template>
          <div class="desk-user">
            <span
              class="desk-avatar"
              aria-hidden="true"
            >{{ initials }}</span>
            <span class="desk-user-copy"><strong>{{ staff.name }}</strong><small>{{ roleLabel }}</small></span>
            <button
              v-if="!desk.demo"
              class="desk-icon-button"
              type="button"
              aria-label="Keluar"
              title="Keluar"
              @click="logout"
            >
              <UIcon name="i-lucide-log-out" />
            </button>
          </div>
        </div>
      </div>
      <div
        ref="workspaceScroll"
        class="desk-workspace"
      >
        <section
          id="desk-content"
          class="desk-content"
          tabindex="-1"
        >
          <ClinicDashboard
            v-if="section === 'dashboard'"
            :desk="desk"
            :navigation="dashboardLinks"
            :today-label="today"
            :can-register="!!canRegister"
            @register="openForm('visit')"
          />

          <template v-else-if="section === 'queue'">
            <header
              class="desk-heading desk-banner"
              data-mode="consult"
            >
              <div>
                <h1 class="desk-arrival">
                  Antrean hari ini
                </h1><p>{{ today }}</p>
              </div>
              <button
                v-if="canRegister"
                class="desk-button primary"
                type="button"
                @click="openForm('visit')"
              >
                <UIcon name="i-lucide-plus" /> Daftarkan pasien
              </button>
            </header>
            <div class="clinic-queue-overview">
              <div
                class="desk-current"
                :class="{ quiet: !lastCalled }"
              >
                <span class="desk-call-icon"><UIcon name="i-lucide-volume-2" /></span>
                <div>
                  <span>{{ lastCalled ? 'Sedang dipanggil' : 'Belum ada panggilan' }}</span><strong
                    v-if="lastCalled"
                    :key="lastCalled.id"
                    class="desk-arrival"
                  >{{ lastCalled.queue_number }}</strong>
                </div>
                <button
                  v-if="lastCalled"
                  class="desk-text-button"
                  type="button"
                  @click="chooseVisit(lastCalled)"
                >
                  Lihat detail <UIcon name="i-lucide-chevron-right" />
                </button>
              </div>
              <div
                class="desk-summary"
                aria-label="Ringkasan antrean hari ini"
              >
                <div
                  v-for="summary in summaries"
                  :key="summary.label"
                >
                  <span
                    class="desk-dot"
                    :data-tone="summary.tone"
                  /><strong>{{ summary.value }}</strong><span>{{ summary.label }}</span>
                </div>
              </div>
            </div>
            <section
              class="clinic-queue-worklist"
              aria-labelledby="clinic-queue-heading"
            >
              <div class="desk-table-heading">
                <h2 id="clinic-queue-heading">
                  Daftar antrean
                </h2>
                <NuxtLink
                  v-if="displayPath"
                  :to="displayPath"
                  target="_blank"
                  class="desk-text-button"
                >
                  <UIcon name="i-lucide-monitor" /> Layar panggilan
                </NuxtLink>
                <span v-else>{{ filteredVisits.length }} kunjungan</span>
              </div>
              <div class="desk-toolbar">
                <label class="desk-search"><UIcon name="i-lucide-search" /><input
                  v-model="queueSearch"
                  type="search"
                  aria-label="Cari antrean"
                  placeholder="Cari nama atau nomor antrean"
                ></label>
                <select
                  v-model.number="doctorFilter"
                  aria-label="Filter dokter"
                >
                  <option :value="0">
                    Semua dokter
                  </option>
                  <option
                    v-for="doctor in doctors"
                    :key="doctor.id"
                    :value="doctor.id"
                  >
                    {{ doctor.position || doctor.name }}{{ doctors.filter(item => item.position === doctor.position).length > 1 ? ` · ${doctor.name}` : '' }}
                  </option>
                </select>
                <select
                  v-model="statusFilter"
                  aria-label="Filter status"
                >
                  <option value="">
                    Semua status
                  </option>
                  <option
                    v-for="(label, key) in statusText"
                    :key="key"
                    :value="key"
                  >
                    {{ label }}
                  </option>
                </select>
                <div
                  class="desk-view-toggle desktop-workspace"
                  aria-label="Tampilan antrean"
                >
                  <button
                    type="button"
                    :aria-pressed="queueMode === 'table'"
                    @click="queueMode = 'table'"
                  >
                    Tabel
                  </button>
                  <button
                    v-if="!compactWorkspace"
                    type="button"
                    :aria-pressed="queueMode === 'board'"
                    @click="queueMode = 'board'"
                  >
                    Papan
                  </button>
                </div>
                <button
                  class="desk-icon-button refresh"
                  type="button"
                  :disabled="loading"
                  aria-label="Muat ulang antrean"
                  title="Muat ulang antrean"
                  @click="refresh()"
                >
                  <UIcon name="i-lucide-refresh-cw" />
                </button>
              </div>
              <p
                v-if="queueSyncError && !loadError"
                class="staff-note"
                role="status"
              >
                Antrean belum diperbarui. Menampilkan data terakhir.
              </p>
              <div
                v-if="loadError"
                class="desk-empty"
                role="alert"
              >
                {{ loadError }} <button
                  class="desk-text-button"
                  type="button"
                  @click="refresh()"
                >
                  Coba lagi
                </button>
              </div>
              <div
                v-else-if="loading && !visits.length"
                class="desk-empty"
                role="status"
              >
                Memuat antrean…
              </div>
              <template v-else>
                <div class="mobile-workspace mobile-queue-lanes">
                  <section
                    v-for="lane in queueLanes"
                    :key="lane.status"
                    class="mobile-queue-lane"
                    :data-lane="lane.status"
                  >
                    <h2><span :data-tone="statusTone(lane.status)">{{ lane.label }}</span> <small>{{ lane.visits.length }}</small></h2>
                    <ul class="mobile-work-stack">
                      <li
                        v-for="visit in lane.visits"
                        :key="visit.id"
                      >
                        <MobileWorkCard
                          :title="visit.patient_name"
                          :marker="visit.queue_number"
                          :description="[doctorFor(visit)?.position || doctorFor(visit)?.name, visit.room?.name].filter(Boolean).join(' · ')"
                          :status="visit.status === 'waiting' && wait(visit) !== '—' ? wait(visit) : undefined"
                          :tone="statusTone(visit.status)"
                          :current="queueDetailOpen && selectedId === visit.id"
                          :data-queue-entry="visit.id"
                          :data-queue-visit="visit.id"
                          @click="chooseVisit(visit)"
                        />
                      </li>
                    </ul>
                  </section>
                  <p
                    v-if="!queueLanes.length"
                    class="mobile-work-empty"
                  >
                    Tidak ada kunjungan yang cocok.
                  </p>
                </div>
                <div
                  v-if="queueMode === 'table'"
                  class="desk-table-frame desktop-workspace"
                >
                  <table class="desk-table desk-queue-table">
                    <thead>
                      <tr>
                        <th scope="col">
                          Nomor
                        </th><th scope="col">
                          Pasien
                        </th><th scope="col">
                          Poli
                        </th><th scope="col">
                          Waktu tunggu
                        </th><th scope="col">
                          Status
                        </th><th scope="col">
                          <span class="sr-only">Detail</span>
                        </th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr
                        v-for="visit in filteredVisits"
                        :key="visit.id"
                        :data-queue-entry="visit.id"
                        :class="{ chosen: selectedId === visit.id }"
                        @click="chooseVisit(visit)"
                      >
                        <td
                          class="visit-number"
                          data-label="Nomor"
                        >
                          {{ visit.queue_number }}
                        </td>
                        <td>
                          <button
                            :data-queue-visit="visit.id"
                            class="desk-row-button"
                            type="button"
                            :aria-label="`Detail ${visit.patient_name}, nomor ${visit.queue_number}`"
                            @click.stop="chooseVisit(visit)"
                          >
                            {{ visit.patient_name }}
                          </button>
                          <small
                            v-if="visit.room"
                            class="staff-note block"
                          >{{ visit.room.name }}</small>
                        </td>
                        <td
                          class="visit-poli"
                          data-label="Poli"
                        >
                          {{ doctorFor(visit)?.position || doctorFor(visit)?.name || '—' }}
                        </td>
                        <td
                          class="visit-time"
                          data-label="Waktu tunggu"
                        >
                          {{ wait(visit) }}
                        </td>
                        <td>
                          <span
                            class="desk-status"
                            :data-status="visit.status"
                          ><span />{{ statusText[visit.status] }}</span>
                        </td>
                        <td class="desk-row-arrow">
                          <UIcon name="i-lucide-chevron-right" />
                        </td>
                      </tr>
                      <tr v-if="!filteredVisits.length">
                        <td
                          colspan="6"
                          class="desk-empty"
                        >
                          Tidak ada kunjungan yang cocok.
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
                <div
                  v-else
                  class="desk-board desktop-workspace"
                >
                  <section
                    v-for="column in boardColumns"
                    :key="column.status"
                    class="desk-board-column"
                  >
                    <h3>
                      <span
                        class="desk-status"
                        :data-status="column.status"
                      ><span />{{ column.label }}</span>
                      <span>{{ column.visits.length }}</span>
                    </h3>
                    <button
                      v-for="visit in column.visits"
                      :key="visit.id"
                      type="button"
                      class="desk-board-card"
                      :data-queue-entry="visit.id"
                      :data-queue-visit="visit.id"
                      :aria-pressed="selectedId === visit.id"
                      @click="chooseVisit(visit)"
                    >
                      <strong class="visit-number">{{ visit.queue_number }}</strong>
                      <strong>{{ visit.patient_name }}</strong>
                      <small>{{ doctorFor(visit)?.name || 'Dokter belum tersedia' }} · {{ wait(visit) }}</small>
                      <small v-if="visit.room">{{ visit.room.name }}</small>
                    </button>
                    <p v-if="!column.visits.length">
                      Tidak ada kunjungan.
                    </p>
                  </section>
                </div>
              </template>
            </section>
          </template>

          <template v-else-if="section === 'patients'">
            <header class="desk-heading">
              <div><h1>Daftar pasien</h1><p>Cari profil sebelum membuat kunjungan.</p></div><button
                class="desk-button primary"
                type="button"
                @click="openForm('patient')"
              >
                <UIcon name="i-lucide-plus" /> Pasien baru
              </button>
            </header>
            <form
              class="desk-toolbar directory-search"
              @submit.prevent="searchDirectory"
            >
              <label class="desk-search"><UIcon name="i-lucide-search" /><input
                v-model="patientSearch"
                type="search"
                aria-label="Cari pasien"
                placeholder="Cari nama, NIK, atau nomor telepon"
              ></label>
              <button
                class="desk-button secondary"
                :disabled="loading"
              >
                Cari pasien
              </button>
            </form>
            <p
              v-if="loadError"
              class="desk-empty"
              role="alert"
            >
              {{ loadError }} <button
                class="desk-text-button"
                type="button"
                @click="refresh()"
              >
                Coba lagi
              </button>
            </p>
            <template v-else>
              <div class="mobile-workspace">
                <ul
                  v-if="visiblePatients.length"
                  class="mobile-work-stack mobile-work-grid"
                >
                  <li
                    v-for="patient in visiblePatients"
                    :key="patient.id"
                    class="mobile-patient-card"
                  >
                    <MobileWorkCard
                      :title="patient.name"
                      :description="patient.phone || undefined"
                      icon="i-lucide-user-round"
                      @click="patientCard = patient; patientCardOpen = true"
                    />
                    <button
                      v-if="canRegister"
                      type="button"
                      class="mobile-card-action"
                      @click="openForm('visit', patient)"
                    >
                      <UIcon name="i-lucide-plus" /> Daftarkan kunjungan
                    </button>
                  </li>
                </ul>
                <p
                  v-else
                  class="mobile-work-empty"
                >
                  {{ loading ? 'Memuat pasien…' : 'Pasien tidak ditemukan.' }}
                </p>
              </div>
              <div class="desk-table-frame desktop-workspace">
                <table class="desk-table">
                  <thead>
                    <tr>
                      <th scope="col">
                        Nama pasien
                      </th><th scope="col">
                        Nomor telepon
                      </th><th scope="col">
                        NIK
                      </th><th scope="col">
                        Tindakan
                      </th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr
                      v-for="patient in visiblePatients"
                      :key="patient.id"
                    >
                      <td><strong>{{ patient.name }}</strong></td><td data-label="Telepon">
                        {{ patient.phone }}
                      </td><td data-label="NIK">
                        {{ patient.nik ? `•••• ${patient.nik.slice(-4)}` : '—' }}
                      </td>
                      <td>
                        <button
                          v-if="canRegister"
                          class="desk-text-button"
                          type="button"
                          @click="openForm('visit', patient)"
                        >
                          Daftarkan kunjungan
                        </button>
                        <NuxtLink
                          v-if="desk.can('rme.view')"
                          class="desk-text-button"
                          :to="patientRecordLink(patient)"
                        >Rekam medis</NuxtLink>
                        <button
                          type="button"
                          class="desk-text-button"
                          @click="claimPatient = patient; claimOpen = true"
                        >
                          Aktivasi akun
                        </button>
                      </td>
                    </tr>
                    <tr v-if="!visiblePatients.length">
                      <td
                        colspan="4"
                        class="desk-empty"
                      >
                        {{ loading ? 'Memuat pasien…' : 'Pasien tidak ditemukan.' }}
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </template>
            <div
              class="desk-pagination"
              aria-label="Halaman daftar pasien"
            >
              <span>{{ desk.directoryTotal.value }} pasien</span>
              <button
                class="desk-button secondary"
                type="button"
                :disabled="patientPage === 1 || loading"
                @click="changePatientPage(patientPage - 1)"
              >
                Sebelumnya
              </button>
              <button
                class="desk-button secondary"
                type="button"
                :disabled="patientPage * 20 >= desk.directoryTotal.value || loading"
                @click="changePatientPage(patientPage + 1)"
              >
                Berikutnya
              </button>
            </div>
          </template>

          <template v-else-if="section === 'appointments'">
            <header class="desk-heading">
              <h1>Janji temu</h1><button
                v-if="desk.can('queue.register')"
                class="desk-button primary"
                type="button"
                @click="openForm('appointment')"
              >
                <UIcon name="i-lucide-plus" /> Buat janji temu
              </button>
            </header>
            <div class="desk-toolbar appointment-controls">
              <div
                v-if="calendarFits"
                class="desk-view-toggle"
                role="group"
                aria-label="Tampilan janji temu"
              >
                <button
                  type="button"
                  :aria-pressed="appointmentView === 'list'"
                  @click="appointmentView = 'list'"
                >
                  <UIcon name="i-lucide-list" /> Agenda
                </button>
                <button
                  type="button"
                  :aria-pressed="appointmentView === 'calendar'"
                  @click="appointmentView = 'calendar'"
                >
                  <UIcon name="i-lucide-calendar-days" /> Kalender
                </button>
              </div>
              <label
                v-if="appointmentView === 'list'"
                class="desk-inline-field"
              >Tanggal <input
                v-model="appointmentDate"
                type="date"
              ></label>
              <select
                v-model.number="appointmentDoctor"
                aria-label="Filter dokter janji temu"
              >
                <option :value="0">
                  Semua dokter
                </option>
                <option
                  v-for="doctor in doctors"
                  :key="doctor.id"
                  :value="doctor.id"
                >
                  {{ doctor.name }}
                </option>
              </select>
              <button
                v-if="appointmentView === 'list'"
                class="desk-icon-button refresh"
                type="button"
                aria-label="Muat ulang janji temu"
                :disabled="loading"
                @click="refresh()"
              >
                <UIcon name="i-lucide-refresh-cw" />
              </button>
            </div>
            <AppointmentCalendar
              v-if="appointmentView === 'calendar'"
              :desk="desk"
              :date="appointmentDate"
              :doctor="appointmentDoctor"
              @day="appointmentDate = $event"
              @list="appointmentDate = $event; appointmentView = 'list'"
            />
            <p
              v-else-if="loadError"
              class="desk-empty"
              role="alert"
            >
              {{ loadError }} <button
                class="desk-text-button"
                type="button"
                @click="refresh()"
              >
                Coba lagi
              </button>
            </p>
            <template v-else>
              <TabletClinicAgenda
                v-if="appointmentDate"
                :items="visibleAppointments"
                :date="appointmentDate"
                :loading="loading"
                :time="clockTime"
                :status="appointmentStatus"
                @inspect="inspectAppointment"
              />
              <div class="mobile-workspace tablet-agenda-fallback">
                <ol
                  v-if="visibleAppointments.length"
                  class="mobile-agenda"
                >
                  <li
                    v-for="item in visibleAppointments"
                    :key="item.id"
                  >
                    <time :datetime="item.scheduled_at">{{ clockTime(item.scheduled_at) }}</time>
                    <MobileWorkCard
                      :title="item.patient?.name || 'Pasien'"
                      :description="item.doctor?.name"
                      :status="appointmentStatus(item)"
                      :tone="statusTone(item.status)"
                      @click="inspectAppointment(item)"
                    />
                  </li>
                </ol>
                <p
                  v-else
                  class="mobile-work-empty"
                >
                  {{ loading ? 'Memuat janji temu…' : 'Belum ada janji temu untuk tanggal ini.' }}
                </p>
              </div>
              <div class="desk-table-frame desktop-workspace tablet-agenda-fallback">
                <table class="desk-table">
                  <thead>
                    <tr>
                      <th scope="col">
                        Jam
                      </th><th scope="col">
                        Pasien
                      </th><th scope="col">
                        Dokter
                      </th><th scope="col">
                        Status
                      </th><th scope="col">
                        Tindakan
                      </th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr
                      v-for="item in visibleAppointments"
                      :key="item.id"
                    >
                      <td class="visit-number">
                        {{ clockTime(item.scheduled_at) }}
                      </td><td><strong>{{ item.patient?.name || '—' }}</strong></td><td data-label="Dokter">
                        {{ item.doctor?.name || '—' }}
                      </td>
                      <td>
                        <span
                          class="desk-status"
                          :data-status="item.status"
                        ><span />{{ appointmentStatus(item) }}</span>
                      </td>
                      <td>
                        <button
                          v-if="item.status === 'confirmed' && !item.queue_item_id && appointmentDate === desk.clinicDate() && desk.can('queue.register')"
                          class="desk-button secondary"
                          type="button"
                          @click="confirmAppointment(item, 'checkIn')"
                        >
                          Masukkan ke antrean
                        </button>
                        <button
                          v-if="item.queue_item_id && visits.some(visit => visit.id === item.queue_item_id)"
                          class="desk-text-button"
                          type="button"
                          @click="openCheckedInVisit(item.queue_item_id)"
                        >
                          Lihat antrean
                        </button>
                        <button
                          v-if="item.status === 'confirmed' && !item.queue_item_id && desk.can('queue.register')"
                          class="desk-text-button"
                          type="button"
                          @click="confirmAppointment(item, 'cancel')"
                        >
                          Batalkan
                        </button>
                      </td>
                    </tr>
                    <tr v-if="!visibleAppointments.length">
                      <td
                        colspan="5"
                        class="desk-empty"
                      >
                        {{ loading ? 'Memuat janji temu…' : 'Belum ada janji temu untuk tanggal ini.' }}
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </template>
          </template>

          <StaffClinical
            v-else-if="section === 'clinical'"
            :desk="desk"
            :queue-loading="loading"
            :queue-error="loadError"
            @refresh="refresh()"
          />
          <StaffAdministration
            v-else-if="section === 'staff' || section === 'roles'"
            :key="section"
            :section="section"
            :desk="desk"
          />
          <ClinicSettings
            v-else-if="section === 'settings'"
            :desk="desk"
          />
          <StaffReports
            v-else-if="section === 'reports'"
            :desk="desk"
          />
          <StaffAssistant
            v-else-if="section === 'assistant'"
            :desk="desk"
          />
          <StaffOperations
            v-else-if="section === 'referrals' || section === 'prescriptions' || section === 'inventory' || section === 'lab' || section === 'cashier'"
            :key="section"
            :section="section"
            :desk="desk"
          />
          <template v-else>
            <header class="desk-heading">
              <div><h1>Ruang kerja staf</h1><p>Akun ini belum memiliki akses ke modul klinik.</p></div>
            </header>
          </template>
        </section>
      </div>
    </main>

    <WorkspaceTouchNav
      :items="touchItems"
      :priority="touchPriority"
      :active="section"
    >
      <template #secondary>
        <p class="touch-menu-account">
          <strong>{{ staff.name }}</strong><br>
          <span>{{ staff.clinic.name }} · {{ roleLabel }}</span>
        </p>
        <NuxtLink
          v-if="desk.demo"
          to="/preview"
          class="touch-menu-item"
        >
          <UIcon name="i-lucide-layout-grid" /> <span>Pilih demo</span>
        </NuxtLink>
        <NuxtLink
          v-else
          to="/bantuan?sebagai=klinik"
          class="touch-menu-item"
        >
          <UIcon name="i-lucide-circle-help" /> <span>Bantuan</span>
        </NuxtLink>
        <button
          v-if="!desk.demo"
          type="button"
          class="touch-menu-item"
          @click="logout"
        >
          <UIcon name="i-lucide-log-out" /> <span>Keluar</span>
        </button>
      </template>
    </WorkspaceTouchNav>

    <UModal
      v-if="section === 'queue' && selected"
      v-model:open="queueDetailOpen"
      title="Detail antrean"
      :ui="{ content: 'workspace-panel-screen' }"
      :dismissible="!busy"
      :transition="reducedMotion !== 'reduce'"
      :close="!busy"
    >
      <template #body>
        <div class="desk-detail-identity">
          <span class="desk-ticket">{{ selected.queue_number }}</span>
          <h3>{{ selected.patient_name }}</h3>
          <span
            class="desk-status"
            :data-status="selected.status"
          ><span />{{ statusText[selected.status] }}</span>
        </div>
        <dl class="desk-details">
          <div><dt>Poli</dt><dd>{{ doctorFor(selected)?.position || '—' }}</dd></div>
          <div><dt>Dokter</dt><dd>{{ doctorFor(selected)?.name || '—' }}</dd></div>
          <div><dt>Ruang</dt><dd>{{ selected.room?.name || '—' }}</dd></div>
          <div><dt>Terdaftar</dt><dd>{{ clockTime(selected.created_at) }}</dd></div>
        </dl>
        <div
          v-if="selected.chief_complaint"
          class="desk-complaint"
        >
          <h3>Keluhan singkat</h3><p>{{ selected.chief_complaint }}</p>
        </div>
        <div class="desk-detail-actions">
          <button
            v-if="desk.can('queue.call') && ['waiting', 'called', 'in_progress'].includes(selected.status)"
            type="button"
            class="desk-button secondary"
            @click="openRoomPicker(selected)"
          >
            <UIcon name="i-lucide-door-open" /> {{ selected.room_id ? 'Ubah ruang' : 'Tetapkan ruang' }}
          </button>
          <NuxtLink
            v-if="selected.patient_id && desk.can('rme.view')"
            class="desk-button secondary"
            :to="{ query: { ...(desk.demo ? { demo: desk.demoProfile.value } : {}), view: 'clinical', visit: selected.id, patient: selected.patient_id } }"
            @click="queueDetailOpen = false"
          >
            <UIcon name="i-lucide-clipboard-plus" /> Buka rekam medis
          </NuxtLink>
          <button
            v-if="selected.status === 'waiting' && desk.can('queue.call')"
            class="desk-button primary"
            type="button"
            :disabled="busy"
            @click="changeVisit(selected, 'call')"
          >
            <UIcon name="i-lucide-volume-2" /> Panggil {{ selected.queue_number }}
          </button>
          <button
            v-if="['called', 'in_progress'].includes(selected.status) && desk.can('queue.complete')"
            class="desk-button primary"
            type="button"
            @click="actionError = ''; confirm = { type: 'complete', id: selected.id, name: selected.patient_name }"
          >
            <UIcon name="i-lucide-check" /> Selesaikan kunjungan
          </button>
          <button
            v-if="!['skipped', 'done'].includes(selected.status) && desk.can('queue.transfer') && !transferring"
            class="desk-button secondary"
            type="button"
            @click="transferring = true"
          >
            <UIcon name="i-lucide-arrow-left-right" /> Pindah dokter
          </button>
          <form
            v-if="transferring"
            class="desk-form"
            @submit.prevent="changeVisit(selected, 'transfer')"
          >
            <label class="desk-field">Dokter tujuan
              <select
                v-model.number="transferDoctor"
                required
              ><option
                :value="0"
                disabled
              >Pilih dokter</option><option
                v-for="doctor in doctors.filter(item => item.id !== selected?.doctor_id)"
                :key="doctor.id"
                :value="doctor.id"
              >{{ doctor.name }}</option></select>
            </label>
            <button
              class="desk-button primary"
              :disabled="!transferDoctor || busy"
            >
              Simpan perubahan
            </button>
            <button
              class="desk-text-button"
              type="button"
              @click="transferring = false"
            >
              Batal
            </button>
          </form>
          <p
            v-if="actionError && !confirm"
            class="desk-error"
            role="alert"
          >
            {{ actionError }}
          </p>
        </div>
      </template>
    </UModal>

    <StaffActionPanel
      v-model:open="roomOpen"
      title="Ruang pemeriksaan"
      :subtitle="roomVisit?.patient_name"
      :busy="busy"
      :error="roomError"
      :action="!roomLoading && (rooms.length || roomVisit?.room_id) ? 'Simpan penempatan' : undefined"
      @submit="saveRoomAssignment"
    >
      <p
        v-if="roomLoading"
        class="staff-note"
        role="status"
      >
        Memuat ruang…
      </p>
      <p
        v-else-if="!rooms.length && !roomError"
        class="staff-note"
      >
        Belum ada ruang aktif. Ruang dapat ditambahkan di pengaturan klinik.
      </p>
      <label
        v-if="rooms.length || roomVisit?.room_id"
        class="desk-field"
      >
        Ruang
        <select
          v-model="roomChoice"
          :disabled="busy || roomLoading"
        >
          <option :value="null">Tanpa ruang</option>
          <option
            v-for="room in rooms"
            :key="room.id"
            :value="room.id"
            :disabled="room.occupied && room.id !== roomVisit?.room_id"
          >
            {{ room.name }}{{ room.occupied && room.id !== roomVisit?.room_id ? ' · Digunakan' : '' }}
          </option>
        </select>
      </label>
      <button
        v-if="roomError && !roomLoading"
        type="button"
        class="desk-text-button"
        :disabled="busy"
        @click="refreshRooms"
      >
        Muat ulang daftar ruang
      </button>
    </StaffActionPanel>

    <StaffActionPanel
      v-model:open="patientCardOpen"
      :title="patientCard?.name ?? 'Detail pasien'"
    >
      <template v-if="patientCard">
        <dl class="desk-details">
          <div><dt>Telepon</dt><dd>{{ patientCard.phone || '—' }}</dd></div>
          <div><dt>NIK</dt><dd>{{ patientCard.nik ? `•••• ${patientCard.nik.slice(-4)}` : '—' }}</dd></div>
        </dl>
        <div class="staff-action-row">
          <NuxtLink
            v-if="desk.can('rme.view')"
            :to="patientRecordLink(patientCard)"
            class="desk-button secondary"
            @click="patientCardOpen = false"
          >
            Rekam medis
          </NuxtLink>
          <button
            type="button"
            class="desk-button secondary"
            @click="patientCardOpen = false; claimPatient = patientCard; claimOpen = true"
          >
            Aktivasi akun
          </button>
        </div>
      </template>
    </StaffActionPanel>

    <StaffActionPanel
      v-model:open="appointmentCardOpen"
      title="Detail janji temu"
      :subtitle="appointmentCard?.patient?.name"
    >
      <template v-if="appointmentCard">
        <dl class="desk-details">
          <div><dt>Jam</dt><dd>{{ clockTime(appointmentCard.scheduled_at) }} · {{ appointmentCard.duration_minutes }} menit</dd></div>
          <div><dt>Dokter</dt><dd>{{ appointmentCard.doctor?.name || '—' }}</dd></div>
          <div><dt>Status</dt><dd>{{ appointmentStatus(appointmentCard) }}</dd></div>
          <div v-if="appointmentCard.notes">
            <dt>Catatan</dt><dd>{{ appointmentCard.notes }}</dd>
          </div>
        </dl>
        <div class="staff-action-row">
          <button
            v-if="appointmentCard.status === 'confirmed' && !appointmentCard.queue_item_id && appointmentDate === desk.clinicDate() && desk.can('queue.register')"
            type="button"
            class="desk-button primary"
            @click="confirmAppointment(appointmentCard, 'checkIn')"
          >
            Masukkan ke antrean
          </button>
          <button
            v-if="appointmentCard.queue_item_id && visits.some(visit => visit.id === appointmentCard?.queue_item_id)"
            type="button"
            class="desk-button secondary"
            @click="appointmentCardOpen = false; openCheckedInVisit(appointmentCard.queue_item_id)"
          >
            Lihat antrean
          </button>
          <button
            v-if="appointmentCard.status === 'confirmed' && !appointmentCard.queue_item_id && desk.can('queue.register')"
            type="button"
            class="desk-button secondary"
            @click="confirmAppointment(appointmentCard, 'cancel')"
          >
            Batalkan janji temu
          </button>
        </div>
      </template>
    </StaffActionPanel>

    <PatientAccountPanel
      v-model:open="claimOpen"
      :patient="claimPatient"
      :desk="desk"
    />

    <UModal
      v-model:open="modalOpen"
      :title="modalTitle"
      :dismissible="!busy"
      :transition="reducedMotion !== 'reduce'"
      :close="!busy"
      :ui="{ content: 'sm:max-w-lg workspace-panel-screen' }"
    >
      <template #body>
        <FrontDeskForm
          v-if="modal"
          :key="modal"
          :mode="modal"
          :doctors="doctors"
          :date="desk.clinicDate()"
          :initial-patient="highlightedPatient"
          :search-patients="desk.searchPatients"
          :get-slots="desk.slots"
          @submit="submitForm"
        />
        <p
          v-if="modalError"
          class="desk-error"
          role="alert"
        >
          {{ modalError }}
        </p>
      </template>
      <template #footer>
        <button
          type="button"
          class="desk-button secondary"
          :disabled="busy"
          @click="modal = null"
        >
          Batal
        </button>
        <button
          class="desk-button primary"
          form="front-desk-form"
          :disabled="busy"
        >
          {{ busy ? 'Menyimpan…' : modalTitle }}
        </button>
      </template>
    </UModal>

    <UModal
      v-model:open="confirmOpen"
      :title="confirm ? confirmTitles[confirm.type] : ''"
      :dismissible="!busy"
    >
      <template #body>
        <p>{{ confirm?.name }}</p>
        <p
          v-if="actionError"
          class="desk-error"
          role="alert"
        >
          {{ actionError }}
        </p>
      </template>
      <template #footer>
        <button
          class="desk-button secondary"
          type="button"
          :disabled="busy"
          @click="confirm = null"
        >
          Kembali
        </button>
        <button
          class="desk-button primary"
          type="button"
          :disabled="busy"
          @click="confirmAction"
        >
          {{ confirm ? confirmLabels[confirm.type] : '' }}
        </button>
      </template>
    </UModal>
  </div>
</template>
