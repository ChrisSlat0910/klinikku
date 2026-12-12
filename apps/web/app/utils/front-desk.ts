export interface Doctor {
  id: number
  name: string
  position: string | null
}

export interface Patient {
  id: number
  name: string
  phone: string
  nik: string | null
}

export type QueueStatus = 'waiting' | 'called' | 'in_progress' | 'done' | 'skipped'

export interface ConsultationRoom {
  id: number
  name: string
  is_active: boolean
  occupied?: boolean
}

export interface Visit {
  id: number
  queue_number: string
  patient_id: number | null
  patient_name: string
  doctor_id: number
  doctor?: Doctor
  room_id?: number | null
  room?: ConsultationRoom | null
  status: QueueStatus
  chief_complaint: string
  created_at: string
  called_at?: string | null
  vital_signs?: Record<string, string | number | null> | null
}

export interface Appointment {
  id: number
  scheduled_at: string
  duration_minutes: number
  patient?: Patient
  doctor?: Doctor
  notes: string | null
  queue_item_id?: number | null
  status: 'confirmed' | 'cancelled' | 'completed' | 'no_show'
}

export function appointmentStatus(item: Appointment) {
  if (item.status === 'confirmed' && item.queue_item_id) return 'Sudah masuk antrean'
  return { confirmed: 'Terkonfirmasi', cancelled: 'Dibatalkan', completed: 'Selesai', no_show: 'Tidak hadir' }[item.status]
}

export interface Staff {
  id?: number
  name: string
  roles: string[]
  permissions: string[]
  clinic: {
    id?: number
    name: string
    timezone: string
    feature_flags: Record<string, boolean>
  }
}

export interface ApiResponse<T> {
  data: T
  meta: { total: number, last_page: number } | null
}

export const statusText: Record<QueueStatus, string> = {
  waiting: 'Menunggu',
  called: 'Dipanggil',
  in_progress: 'Sedang dilayani',
  done: 'Selesai',
  skipped: 'Dilewati'
}

export const demoDoctors: Doctor[] = [
  { id: 1, name: 'dr. Maya Prameswari', position: 'Poli Umum' },
  { id: 2, name: 'drg. Nisa Wibowo', position: 'Poli Gigi' },
  { id: 3, name: 'dr. Arief Nugraha', position: 'Poli Anak' }
]

export const demoPatients: Patient[] = [
  { id: 1, name: 'Rani Putri', phone: '080000000001', nik: '0000000000000001' },
  { id: 2, name: 'Dewi Lestari', phone: '080000000002', nik: '0000000000000002' },
  { id: 3, name: 'Andi Pratama', phone: '080000000003', nik: null },
  { id: 4, name: 'Siti Nurhaliza', phone: '080000000004', nik: null },
  { id: 5, name: 'Budi Santoso', phone: '080000000005', nik: null },
  { id: 6, name: 'Fajar Hidayat', phone: '080000000006', nik: null },
  { id: 7, name: 'Indah Permata', phone: '080000000007', nik: null },
  { id: 8, name: 'Rizky Mahendra', phone: '080000000008', nik: null }
]

export const demoStaff: Staff = {
  name: 'Sari Rahayu',
  roles: ['perawat'],
  permissions: ['queue.view', 'queue.register', 'queue.call', 'queue.transfer'],
  clinic: {
    name: 'Klinik Pratama Melati',
    timezone: 'Asia/Jakarta',
    feature_flags: { walk_in: true, queue_appointment: true }
  }
}

export function makeDemoVisits(time: number): Visit[] {
  const rows: [number, number, number, number, QueueStatus, string][] = [
    [23, 5, 1, 29, 'in_progress', 'Kontrol rutin'],
    [24, 4, 1, 17, 'called', 'Konsultasi umum'],
    [25, 1, 1, 12, 'waiting', 'Pemeriksaan umum dan konsultasi keluhan pusing.'],
    [26, 3, 2, 10, 'waiting', 'Pemeriksaan gigi'],
    [27, 2, 3, 8, 'waiting', 'Kontrol kesehatan anak'],
    [28, 6, 1, 6, 'waiting', 'Konsultasi umum'],
    [29, 7, 2, 4, 'waiting', 'Kontrol gigi'],
    [30, 8, 3, 2, 'waiting', 'Pemeriksaan rutin'],
    [22, 2, 3, 51, 'done', 'Kontrol kesehatan anak']
  ]

  return rows.map(([id, patientId, doctorId, minutes, status, complaint]) => ({
    id,
    queue_number: `A-${String(id).padStart(3, '0')}`,
    patient_id: patientId,
    patient_name: demoPatients.find(patient => patient.id === patientId)!.name,
    doctor_id: doctorId,
    status,
    chief_complaint: complaint,
    created_at: new Date(time - minutes * 60_000).toISOString(),
    called_at: status === 'called' || status === 'in_progress' ? new Date(time - 2 * 60_000).toISOString() : null
  }))
}

export function matchesPatient(patient: Patient, term: string) {
  return patient.name.toLocaleLowerCase('id').includes(term.toLocaleLowerCase('id'))
    || patient.nik === term || patient.phone === term
}
