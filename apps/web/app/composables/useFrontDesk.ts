import type { ApiResponse, Appointment, ConsultationRoom, Doctor, Patient, Staff, Visit } from '~/utils/front-desk'
import { demoDoctors, demoPatients, makeDemoVisits, matchesPatient } from '~/utils/front-desk'
import { isClinicPreviewRole, makeClinicPreviewApi, previewAppointments, previewStaff } from '~/utils/clinic-preview'

export function useFrontDesk() {
  const baseURL = useRuntimeConfig().public.apiBaseUrl.replace(/\/$/, '')
  const demo = !baseURL
  const route = useRoute()
  const now = useState('front-desk-clock', () => Date.now())
  const demoProfile = computed(() => isClinicPreviewRole(route.query.demo) ? route.query.demo : 'front_desk')
  const staff = ref<Staff | null>(demo ? previewStaff(demoProfile.value) : null)
  const token = ref('')
  const visits = ref<Visit[]>(demo ? makeDemoVisits(now.value) : [])
  const doctors = ref<Doctor[]>(demo ? demoDoctors : [])
  const directory = ref<Patient[]>(demo ? [...demoPatients] : [])
  const appointments = ref<Appointment[]>(demo ? previewAppointments(clinicDate()) : [])
  const directoryTotal = ref(directory.value.length)
  const demoRooms = reactive<ConsultationRoom[]>([
    { id: 1, name: 'Ruang Pemeriksaan 1', is_active: true },
    { id: 2, name: 'Ruang Pemeriksaan 2', is_active: true }
  ])
  const previewApi = demo ? makeClinicPreviewApi(() => visits.value, demoRooms, clinicDate, () => staff.value) : null
  if (demo) {
    watch(demoProfile, (profile) => {
      staff.value = previewStaff(profile)
    })
  }

  function can(permission: string) {
    return staff.value?.permissions.includes(permission) ?? false
  }

  function clearedSession() {
    token.value = ''
    staff.value = null
    visits.value = []
    doctors.value = []
    directory.value = []
    appointments.value = []
    directoryTotal.value = 0
  }

  function api<T>(path: string, options?: { method?: 'GET' | 'POST' | 'PATCH' | 'DELETE', body?: Record<string, unknown>, query?: Record<string, string | number> }) {
    if (previewApi) return previewApi<T>(path, options)
    const requestToken = token.value
    return $fetch<ApiResponse<T>>(`/api/v1${path}`, {
      baseURL,
      headers: { Accept: 'application/json', ...(requestToken ? { Authorization: `Bearer ${requestToken}` } : {}) },
      ...options,
      onResponseError({ response }) {
        if (response.status === 401 && requestToken && token.value === requestToken) clearedSession()
      }
    })
  }

  async function pages<T>(path: string, query: Record<string, string | number> = {}) {
    const first = await api<T[]>(path, { query })
    const remainder = Math.max(0, (first.meta?.last_page ?? 1) - 1)
    const others = await Promise.all(Array.from({ length: remainder }, (_, index) =>
      api<T[]>(path, { query: { ...query, page: index + 2 } })
    ))
    return first.data.concat(others.flatMap(page => page.data))
  }

  async function signIn(email: string, password: string) {
    const { data } = await api<{ token: string, user: Staff }>('/auth/login', { method: 'POST', body: { email, password } })
    token.value = data.token
    try {
      await loadAccount()
    } catch (error) {
      await signOut()
      throw error
    }
  }

  async function loadAccount() {
    if (demo || !token.value) return
    const session = token.value
    const { data } = await api<Staff>('/auth/me')
    if (token.value === session) staff.value = data
  }

  async function signOut() {
    try {
      if (token.value) await api('/auth/logout', { method: 'POST' })
    } finally {
      clearedSession()
    }
  }

  async function loadQueue(withRoster = true) {
    if (demo || !can('queue.view')) return
    const session = token.value
    const [queue, roster] = await Promise.all([
      pages<Visit>('/queue'),
      withRoster ? api<Doctor[]>('/queue/doctors') : undefined
    ])
    if (session !== token.value) return
    visits.value = queue
    if (roster) doctors.value = roster.data
  }

  async function searchPatients(search: string, page = 1) {
    if (demo) {
      const matches = directory.value.filter(patient => matchesPatient(patient, search))
      return { data: matches.slice((page - 1) * 20, page * 20), total: matches.length }
    }

    const response = await api<Patient[]>('/patients', { query: { search, page } })
    return { data: response.data, total: response.meta?.total ?? response.data.length }
  }

  async function listPatients(search: string, page: number) {
    if (!demo && !can('queue.register')) return
    if (demo) {
      directoryTotal.value = (await searchPatients(search, page)).total
      return
    }
    const result = await searchPatients(search, page)
    directory.value = result.data
    directoryTotal.value = result.total
  }

  async function createPatient(data: { name: string, phone: string, nik: string }) {
    if (!demo) {
      return (await api<Patient>('/patients', { method: 'POST', body: { ...data, nik: data.nik || null } })).data
    }
    if (data.nik && directory.value.some(patient => patient.nik === data.nik)) {
      throw new Error('NIK ini sudah terdaftar. Cari profil pasien yang sudah ada.')
    }
    const patient = { ...data, id: Date.now(), nik: data.nik || null }
    directory.value = [...directory.value, patient]
    return patient
  }

  async function register(patient: Patient, doctorId: number, complaint: string) {
    if (!demo) {
      const { data } = await api<Visit>('/queue/register', {
        method: 'POST',
        body: { patient_id: patient.id, doctor_id: doctorId, chief_complaint: complaint }
      })
      visits.value = [...visits.value, data]
      return data
    }
    const next = Math.max(22, ...visits.value.map(visit => visit.id)) + 1
    const visit: Visit = {
      id: next,
      queue_number: `A-${String(next).padStart(3, '0')}`,
      patient_id: patient.id,
      patient_name: patient.name,
      doctor_id: doctorId,
      chief_complaint: complaint,
      status: 'waiting',
      created_at: new Date().toISOString()
    }
    visits.value = [...visits.value, visit]
    return visit
  }

  async function updateVisit(visit: Visit, action: 'call' | 'complete' | 'transfer', doctorId?: number) {
    const replacement: Partial<Visit> = demo
      ? action === 'transfer'
        ? { doctor_id: doctorId }
        : action === 'call'
          ? { status: 'called', called_at: new Date().toISOString() }
          : { status: 'done' }
      : (await api<Visit>(`/queue/${visit.id}/${action}`, {
          method: 'PATCH',
          ...(doctorId === undefined ? {} : { body: { doctor_id: doctorId } })
        })).data
    visits.value = visits.value.map(item => item.id === visit.id ? { ...item, ...replacement } : item)
    if (action === 'complete') {
      appointments.value = appointments.value.map(item => item.queue_item_id === visit.id ? { ...item, status: 'completed' } : item)
    }
  }

  async function listRooms(): Promise<ConsultationRoom[]> {
    if (!demo) return (await api<ConsultationRoom[]>('/queue/rooms')).data
    return demoRooms.filter(room => room.is_active).map(room => ({
      ...room,
      occupied: visits.value.some(visit => visit.room_id === room.id && !['done', 'skipped'].includes(visit.status))
    }))
  }

  async function assignRoom(visit: Visit, roomId: number | null) {
    const updated = demo
      ? { ...visit, room_id: roomId, room: demoRooms.find(room => room.id === roomId) ?? null }
      : (await api<Visit>(`/queue/${visit.id}/room`, { method: 'PATCH', body: { room_id: roomId } })).data
    visits.value = visits.value.map(item => item.id === updated.id ? { ...item, ...updated } : item)
  }

  async function checkInAppointment(item: Appointment) {
    const existing = visits.value.find(visit => visit.id === item.queue_item_id)
    if (demo && existing) return existing
    let visit: Visit
    if (demo) {
      if (!item.patient || !item.doctor) throw new Error('Profil pasien atau dokter belum tersedia.')
      visit = await register(item.patient, item.doctor.id, item.notes || '')
    } else {
      visit = (await api<{ visit: Visit }>(`/appointments/${item.id}/check-in`, { method: 'POST' })).data.visit
      visits.value = [...visits.value.filter(entry => entry.id !== visit.id), visit]
    }
    appointments.value = appointments.value.map(entry => entry.id === item.id ? { ...entry, queue_item_id: visit.id } : entry)
    return visit
  }

  async function listAppointments(date: string) {
    if (!demo && can('queue.view')) appointments.value = await pages<Appointment>('/appointments', { date })
  }

  function clinicDate(value = now.value) {
    return new Intl.DateTimeFormat('en-CA', {
      timeZone: staff.value?.clinic.timezone || 'Asia/Jakarta',
      year: 'numeric', month: '2-digit', day: '2-digit'
    }).format(new Date(value))
  }

  async function slots(date: string, doctorId: number) {
    if (!demo) {
      return (await api<{ time: string, datetime: string, available: boolean }[]>('/appointments/slots', {
        query: { date, doctor_id: doctorId }
      })).data
    }
    return ['08:30', '09:00', '09:30', '10:00', '10:30', '11:00', '13:30', '14:00'].map((time) => {
      const datetime = new Date(`${date}T${time}:00+07:00`).toISOString()
      const taken = appointments.value.some(item => item.doctor?.id === doctorId && item.scheduled_at === datetime && item.status === 'confirmed')
      return { time, datetime, available: !taken && Date.parse(datetime) > now.value }
    })
  }

  async function book(patient: Patient, doctorId: number, datetime: string, notes: string) {
    if (!demo) {
      const { data } = await api<Appointment>('/appointments', {
        method: 'POST',
        body: { patient_id: patient.id, doctor_id: doctorId, scheduled_at: datetime, duration_minutes: 15, notes }
      })
      appointments.value = [...appointments.value, data]
      return
    }
    if (appointments.value.some(item => item.doctor?.id === doctorId && item.scheduled_at === datetime && item.status === 'confirmed')) {
      throw new Error('Slot sudah terisi. Pilih jam lain.')
    }
    appointments.value = [...appointments.value, {
      id: Date.now(), patient, doctor: doctors.value.find(doctor => doctor.id === doctorId),
      scheduled_at: datetime, duration_minutes: 15, notes, status: 'confirmed'
    }]
  }

  async function cancelAppointment(id: number) {
    if (!demo) await api(`/appointments/${id}/cancel`, { method: 'PATCH' })
    appointments.value = appointments.value.map(item => item.id === id ? { ...item, status: 'cancelled' } : item)
  }

  return {
    demo, demoProfile, now, staff, visits, doctors, directory, directoryTotal, appointments, api, pages, can, clinicDate,
    signIn, signOut, loadAccount, loadQueue, listPatients, searchPatients, createPatient, register, updateVisit,
    listAppointments, slots, book, cancelAppointment, listRooms, assignRoom, checkInAppointment
  }
}
