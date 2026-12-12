import type { Appointment, ConsultationRoom, Staff, Visit } from './front-desk'
import { demoDoctors, demoPatients, demoStaff } from './front-desk'
import { isDoctorRole, relationName } from './staff-workspaces'

const queue = ['queue.view', 'queue.call']
const clinical = ['rme.view', 'rme.create', 'prescription.view', 'prescription.create', 'referral.view', 'referral.create', 'lab.view', 'lab.create', 'ai.use']
const management = ['report.view', 'report.export', 'staff.view', 'staff.edit', 'role.view', 'settings.view', 'settings.edit']
const pharmacy = ['pharmacy.view', 'pharmacy.manage', 'prescription.view', 'prescription.dispense']
export const clinicPreviewRoles = {
  front_desk: { label: 'Front Desk', name: 'Nadia Lestari', id: 10, icon: 'i-lucide-contact-round', permissions: [...queue, 'queue.register', 'billing.view', 'billing.process'] },
  perawat: { label: 'Perawat', name: 'Sari Rahayu', id: 4, icon: 'i-lucide-list-ordered', permissions: demoStaff.permissions.concat('rme.view') },
  dokter: { label: 'Dokter', name: 'dr. Maya Prameswari', id: 1, icon: 'i-lucide-stethoscope', permissions: [...queue, ...clinical, 'queue.complete'] },
  dokter_pj: { label: 'Dokter penanggung jawab', name: 'drg. Nisa Wibowo', id: 2, icon: 'i-lucide-clipboard-plus', permissions: [...queue, ...clinical, 'queue.complete', 'queue.transfer', 'report.view', 'staff.view'] },
  apoteker: { label: 'Apoteker', name: 'Dian Sari', id: 5, icon: 'i-lucide-pill', permissions: pharmacy },
  analis: { label: 'Analis laboratorium', name: 'Ayu Permata', id: 6, icon: 'i-lucide-flask-conical', permissions: ['lab.view', 'lab.result'] },
  admin: { label: 'Admin klinik', name: 'Tari Ananda', id: 8, icon: 'i-lucide-user-cog', permissions: [...management, 'queue.view'] },
  owner: { label: 'Pemilik klinik', name: 'Putu Wirawan', id: 9, icon: 'i-lucide-building-2', permissions: [
    ...queue, ...management, 'queue.register', 'queue.complete', 'queue.transfer', 'rme.view', 'prescription.view',
    'pharmacy.view', 'pharmacy.manage', 'billing.view', 'billing.process', 'staff.create', 'staff.delete',
    'role.create', 'role.edit', 'role.delete', 'role.assign', 'ai.use'
  ] }
} as const
export type ClinicPreviewRole = keyof typeof clinicPreviewRoles
export type ClinicPreviewOptions = { method?: 'GET' | 'POST' | 'PATCH' | 'DELETE', body?: Record<string, unknown>, query?: Record<string, string | number> }
type Row = { id: number } & Record<string, unknown>

export function isClinicPreviewRole(value: unknown): value is ClinicPreviewRole {
  return typeof value === 'string' && Object.hasOwn(clinicPreviewRoles, value)
}

export function clinicRoleLabel(role: string): string {
  return isClinicPreviewRole(role) ? clinicPreviewRoles[role].label : role.replaceAll('_', ' ')
}

export function previewStaff(role: ClinicPreviewRole): Staff {
  const viewer = clinicPreviewRoles[role]
  return { id: viewer.id, name: viewer.name, roles: [role], permissions: [...viewer.permissions],
    clinic: { ...demoStaff.clinic, id: 1, feature_flags: { ...demoStaff.clinic.feature_flags, lab: true } } }
}

export function previewAppointments(date: string): Appointment[] {
  const baseDay = new Date(`${date}T00:00:00Z`)
  const offset = (baseDay.getUTCDay() + 6) % 7
  const nearby = [-2, -1, 1, 1, 2, 3, 4].map((delta, index): Appointment => {
    const day = new Date(baseDay)
    day.setUTCDate(day.getUTCDate() + ((offset + delta + 7) % 7 - offset))
    const hours = ['08:30', '13:30', '09:00', '10:30', '11:00', '14:00', '09:30']
    return {
      id: 13 + index, scheduled_at: `${day.toISOString().slice(0, 10)}T${hours[index]}:00+07:00`,
      duration_minutes: index % 2 ? 45 : 30, status: index === 1 ? 'cancelled' : delta < 0 ? 'completed' : 'confirmed',
      patient: demoPatients[(index + 1) % demoPatients.length], doctor: demoDoctors[index % demoDoctors.length], notes: null
    }
  })
  return [
    { id: 11, scheduled_at: `${date}T09:00:00+07:00`, duration_minutes: 15, status: 'confirmed', patient: demoPatients[0], doctor: demoDoctors[0], notes: 'Kontrol rutin' },
    { id: 12, scheduled_at: `${date}T10:15:00+07:00`, duration_minutes: 15, status: 'confirmed', patient: demoPatients[2], doctor: demoDoctors[1], notes: null },
    ...nearby
  ]
}

export function makeClinicPreviewApi(visits: () => Visit[], rooms: ConsultationRoom[], clinicDate: (value?: number) => string, viewer: () => Staff | null) {
  const today = () => clinicDate()
  const ownPrescription = (row: Row) => !isDoctorRole(viewer()?.roles) || (row.doctor as { id?: number })?.id === viewer()?.id
  const currentDoctor = () => demoDoctors.find(item => item.id === viewer()?.id) ?? demoDoctors[0]
  let id = 150
  const newId = () => ++id
  const patient = demoPatients[1]
  const doctor = demoDoctors[0]
  const record: Row = { id: 41, patient, doctor, patient_id: patient?.id, created_at: `${today()}T08:30:00+07:00`,
    subjective: 'Keluhan simulasi', objective: 'Observasi demo', assessment: 'Pemeriksaan rutin', plan: 'Kontrol', diagnoses: [{ id: 1, code: 'Z00.0', name_id: 'Pemeriksaan umum' }] }
  const records = [record]
  const drugs: Row[] = [
    { id: 1, name: 'Obat Demo A', category: 'Contoh kategori A', dosage_form: 'Tablet', unit: 'tablet', stock: 18, min_stock: 5, price: 1000 },
    { id: 2, name: 'Obat Demo B', category: 'Contoh kategori B', dosage_form: 'Cairan oral', unit: 'botol', stock: 3, min_stock: 5, price: 2000 }
  ]
  const prescriptions: Row[] = [{ id: 81, medical_record_id: record.id, patient, doctor, status: 'pending', created_at: today() + 'T08:30:00+07:00',
    items: [{ id: 1, drug_id: 1, drug_name: 'Obat Demo A', quantity: 2, dosage: 'Dosis contoh', frequency: 'Frekuensi contoh' }]
  }, {
    id: 82, medical_record_id: 41, patient, doctor: demoDoctors[1], status: 'dispensed',
    created_at: today() + 'T08:00:00+07:00', dispensed_at: today() + 'T08:15:00+07:00',
    items: [{ id: 2, drug_id: 2, drug_name: 'Obat Demo B', quantity: 1, dosage: 'Dosis contoh', frequency: 'Frekuensi contoh' }]
  }]
  const orders: Row[] = [{ id: 91, patient, doctor, status: 'pending', tests_requested: ['Pemeriksaan demo'] }]
  const referrals: Row[] = [{ id: 71, patient, doctor, status: 'active', urgency: 'routine', digital_code: 'RJK-CONTOH', destination_facility: 'Klinik Rujukan Demo', destination_specialty: 'Poli Umum', reason: 'Pemeriksaan lanjutan demo' }]
  let invoices: Row[] = []
  let roles: Row[] = Object.entries(clinicPreviewRoles).map(([name, user]) => ({
    id: user.id, name, clinic_id: null, permissions: user.permissions.map((permission, index) => ({ id: index + 1, name: permission }))
  }))
  let staff: Row[] = Object.entries(clinicPreviewRoles).map(([profile, user]) => {
    const assigned = [profile]
    return {
      id: user.id, name: user.name, position: user.label, status: 'active', email: profile + '@example.test',
      roles: roles.filter(role => assigned.includes(String(role.name)))
    }
  })
  const permissions = [...new Set(Object.values(clinicPreviewRoles).flatMap(user => [...user.permissions]))].map((name, index) => ({ id: index + 1, name }))
  const profile = { name: demoStaff.clinic.name, address: 'Alamat klinik demo', phone: '080000000000', timezone: 'Asia/Jakarta' }

  return async function previewApi<T>(path: string, options?: ClinicPreviewOptions): Promise<{ data: T, meta: { total: number, last_page: number } | null }> {
    const method = options?.method ?? 'GET'
    const query = options?.query ?? {}
    const body = options?.body ?? {}
    const rowId = Number(path.split('/').filter(Boolean).findLast(segment => /^\d+$/.test(segment)))
    const response = (data: unknown, total?: number, last_page = 1) => ({ data: JSON.parse(JSON.stringify(data)) as T, meta: total === undefined ? null : { total, last_page } })
    const list = (rows: Row[]) => {
      const selected = query.status ? rows.filter(row => row.status === query.status) : rows
      return response(selected, selected.length)
    }
    const append = (rows: Row[], values: Record<string, unknown>) => {
      const row = { ...values, id: newId() }
      rows.unshift(row)
      return response(row)
    }
    const requireRow = (rows: Row[]) => {
      const found = rows.find(row => row.id === rowId)
      if (!found) throw createError({ statusCode: 404, statusMessage: 'Data demo tidak ditemukan.' })
      return found
    }
    if (path === '/queue') {
      const filtered = visits().filter(visit => (!query.doctor_id || visit.doctor_id === Number(query.doctor_id)) && (!query.status || visit.status === query.status))
      return response(filtered, filtered.length)
    }
    if (path === '/queue/doctors') return response(demoDoctors)
    if (path.endsWith('/vital-signs')) {
      const visit = visits().find(item => item.id === rowId)
      if (visit) Object.assign(visit, { vital_signs: body, status: 'in_progress' })
      return response(visit ?? { id: rowId })
    }
    if (path === '/clinic/settings') {
      if (method === 'PATCH') Object.assign(profile, body)
      return response(profile)
    }
    if (path.startsWith('/clinic/rooms')) {
      if (method === 'POST') {
        const room = { id: newId(), name: String(body.name ?? ''), is_active: body.is_active !== false }
        rooms.push(room)
        return response(room)
      }
      if (method === 'PATCH') {
        const room = rooms.find(item => item.id === rowId)
        if (!room) throw createError({ statusCode: 404, statusMessage: 'Ruang demo tidak ditemukan.' })
        Object.assign(room, body)
        return response(room)
      }
      return list(rooms.map(room => ({ ...room, occupied: visits().some(visit => visit.room_id === room.id && !['done', 'skipped'].includes(visit.status)) })))
    }
    if (path === '/reports/daily') {
      const current = query.date && query.date !== today() ? [] : visits()
      return response({ total_patients: current.length, completed_queues: current.filter(visit => visit.status === 'done').length,
        pending_queues: current.filter(visit => visit.status !== 'done').length, revenue: invoices.reduce((sum, row) => sum + Number(row.total), 0),
        by_doctor: demoDoctors.map(item => ({ doctor_id: item.id, doctor: item, total: current.filter(visit => visit.doctor_id === item.id).length })).filter(item => item.total) })
    }
    if (path === '/reports/export') return response({ invoices })
    if (path === '/reports/bpjs') return response({ records: [] })
    if (path === '/pharmacy/drugs' || path === '/rme/prescription-drugs') {
      if (method === 'POST') return append(drugs, body)
      return list(drugs.filter(row => (!query.low_stock || Number(row.stock) <= Number(row.min_stock))
        && (!query.search || ['name', 'generic_name', 'category', 'dosage_form', 'strength', 'kfa_code'].some(field =>
          String(row[field] ?? '').toLowerCase().includes(String(query.search).trim().toLowerCase())))))
    }
    if (path.startsWith('/pharmacy/drugs/') && path.endsWith('/catalog')) {
      const drug = requireRow(drugs)
      Object.assign(drug, body)
      return response(drug)
    }
    if (path.startsWith('/pharmacy/drugs/') && path.endsWith('/stock')) {
      const drug = requireRow(drugs)
      const qty = Number(body.quantity)
      const stock = body.type === 'adjustment' ? qty : Number(drug.stock) + (body.type === 'out' ? -qty : qty)
      if (stock < 0) throw createError({ statusCode: 409, statusMessage: 'Stok tidak mencukupi.' })
      drug.stock = stock
      return response(drug)
    }
    if (path === '/pharmacy/prescriptions') {
      const term = String(query.search ?? '').trim().toLowerCase()
      const drug = String(query.drug ?? '').trim().toLowerCase()
      const issuer = String(query.doctor ?? '').trim().toLowerCase()
      const status = query.status ?? 'active'
      const dateField = query.date_field === 'dispensed_at' ? 'dispensed_at' : 'created_at'
      const scoped = prescriptions.filter((row) => {
        const drugs = Array.isArray(row.items) ? row.items.map(item => String(item.drug_name).toLowerCase()) : []
        const doctorName = relationName(row.doctor).toLowerCase()
        const stamp = Date.parse(String(row[dateField] ?? ''))
        const date = Number.isFinite(stamp) ? clinicDate(stamp) : ''
        return ownPrescription(row)
          && (dateField !== 'dispensed_at' || !!date)
          && (status === 'all' || (status === 'active' ? ['pending', 'preparing', 'ready'].includes(String(row.status)) : row.status === status))
          && (!term || [relationName(row.patient).toLowerCase(), doctorName, ...drugs].some(value => value.includes(term))
            || String(row.id) === term.replace(/^(#|rx-)/, ''))
          && (!drug || drugs.some(value => value.includes(drug)))
          && (!issuer || doctorName.includes(issuer))
          && (!query.date_from || date >= String(query.date_from))
          && (!query.date_to || (date && date <= String(query.date_to)))
      }).sort((a, b) => String(b[dateField] ?? '').localeCompare(String(a[dateField] ?? '')) || b.id - a.id)
      const start = Math.max(0, Number(query.page ?? 1) - 1) * 20
      return response(scoped.slice(start, start + 20), scoped.length, Math.max(1, Math.ceil(scoped.length / 20)))
    }
    if (path.endsWith('/dispense')) {
      const row = requireRow(prescriptions.filter(ownPrescription))
      for (const item of Array.isArray(row.items) ? row.items : []) {
        const drug = drugs.find(entry => entry.id === item.drug_id)
        if (drug) drug.stock = Math.max(0, Number(drug.stock) - Number(item.quantity))
      }
      row.status = 'dispensed'
      row.dispensed_at = new Date().toISOString()
      return response(row)
    }
    if (path === '/lab/orders') return method === 'POST'
      ? append(orders, { ...body, patient: demoPatients.find(item => item.id === body.patient_id), doctor, status: 'pending' })
      : list(orders)
    if (path.endsWith('/results')) {
      const row = requireRow(orders)
      row.status = 'completed'
      row.result = body
      return response(row)
    }
    if (path === '/referral') return method === 'POST'
      ? append(referrals, { ...body, patient: demoPatients.find(item => item.id === body.patient_id), doctor, digital_code: 'RJK-CONTOH', status: 'active' })
      : list(referrals)
    if (path === '/icd10/search') return response([{ id: 1, code: 'Z00.0', name_id: 'Pemeriksaan umum' }])
    if (path === '/rme/prescription-records') {
      const term = String(query.search ?? '').trim().toLowerCase()
      return list(records.filter(row => (row.doctor as { id?: number })?.id === viewer()?.id
        && (!term || relationName(row.patient).toLowerCase().includes(term))))
    }
    if (path.startsWith('/rme/patient/')) return list(records.filter(row => row.patient_id === rowId))
    if (path === '/rme' && method === 'POST') return append(records, { ...body,
      patient: demoPatients.find(item => item.id === body.patient_id), doctor: currentDoctor(), created_at: new Date().toISOString(),
      diagnoses: [{ id: 1, code: 'Z00.0', name_id: 'Pemeriksaan umum' }] })
    if (path.startsWith('/rme/') && path.endsWith('/prescriptions')) {
      const row = requireRow(records)
      const items = (Array.isArray(body.items) ? body.items : []).map((item) => {
        const drug = drugs.find(drug => drug.id === item.drug_id)
        const label = drug ? [drug.name, drug.strength, drug.dosage_form].filter(Boolean).join(' · ') : item.drug_name
        return { ...item, id: newId(), drug_id: drug?.id ?? null, drug_name: label }
      })
      return append(prescriptions, { ...body, items, status: 'pending', medical_record_id: row.id, patient: row.patient, doctor: currentDoctor(), created_at: new Date().toISOString() })
    }
    if (path.startsWith('/rme/')) {
      const row = requireRow(records)
      return response({ ...row, prescriptions: prescriptions.filter(item => item.medical_record_id === row.id && ownPrescription(item)), referral: referrals.find(item => item.medical_record_id === row.id) })
    }
    if (path === '/billing/pending') return response(visits().filter(visit => visit.status === 'done' && invoices.every(row => row.queue_item_id !== visit.id)))
    if (path === '/billing/history') return list(invoices)
    if (path.endsWith('/pay')) {
      const visit = visits().find(item => item.id === rowId)
      const amount = Math.max(0, 50000 - Number(body.discount ?? 0))
      const row = { id: newId(), invoice_number: `DEMO-${rowId}`, queue_item_id: rowId, patient: { name: visit?.patient_name }, total: amount,
        status: 'paid', payment_method: body.payment_method, paid_at: new Date().toISOString(), items: [{ id: 1, description: 'Konsultasi demo', subtotal: 50000 }] }
      invoices = [row, ...invoices.filter(item => item.queue_item_id !== rowId)]
      return response(row)
    }
    if (path.startsWith('/billing/')) {
      const invoice = invoices.find(row => row.queue_item_id === rowId)
      if (invoice) return response(invoice)
      throw createError({ statusCode: 404, statusMessage: 'Tagihan demo belum dibuat.' })
    }
    if (path === '/staff') return method === 'POST'
      ? append(staff, { ...body, password: undefined, status: 'active', roles: roles.filter(role => Array.isArray(body.roles) && body.roles.includes(role.name)) })
      : list(query.role ? staff.filter(row => Array.isArray(row.roles) && row.roles.some(role => role.name === query.role)) : staff)
    if (path.startsWith('/staff/')) {
      const row = requireRow(staff)
      if (method === 'DELETE') staff = staff.map(item => item.id === row.id ? { ...item, status: 'inactive' } : item)
      if (method === 'PATCH') Object.assign(row, body)
      return response(row)
    }
    if (path === '/permissions') return response(permissions)
    if (path.startsWith('/roles/assign/')) {
      const row = requireRow(staff)
      row.roles = roles.filter(role => Array.isArray(body.roles) && body.roles.includes(role.name))
      return response(row)
    }
    if (path === '/roles' && method === 'POST') return append(roles, { ...body, clinic_id: 1,
      permissions: permissions.filter(permission => Array.isArray(body.permissions) && body.permissions.includes(permission.name)) })
    if (path === '/roles') return response(roles)
    if (path.startsWith('/roles/')) {
      const row = requireRow(roles)
      if (method === 'DELETE') roles = roles.filter(item => item.id !== row.id)
      else Object.assign(row, { ...body, permissions: permissions.filter(permission => Array.isArray(body.permissions) && body.permissions.includes(permission.name)) })
      return response(row)
    }
    if (path === '/ai/generate') return response({ draft: 'Contoh draf Klinikku. Tinjau isinya sebelum digunakan.' })
    if (path.endsWith('/account-claims')) return response({ claim_token: 'CONTOH-AKTIVASI-KLINIKKU', expires_at: new Date(Date.now() + 15 * 60 * 1000).toISOString() })
    throw createError({ statusCode: 404, statusMessage: 'Tindakan demo belum tersedia.' })
  }
}
