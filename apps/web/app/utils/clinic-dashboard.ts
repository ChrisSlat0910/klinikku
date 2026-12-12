import type { Desk } from '~/utils/staff-workspaces'

export const dashboardModes = [
  { id: 'management', label: 'Operasional klinik', title: 'Ringkasan klinik', roles: ['owner', 'admin'], primary: ['reports', 'staff', 'settings'] },
  { id: 'consult', label: 'Konsultasi', title: 'Konsultasi hari ini', roles: ['dokter', 'dokter_pj'], primary: ['clinical', 'queue'] },
  { id: 'reception', label: 'Kunjungan', title: 'Kunjungan hari ini', roles: ['front_desk', 'perawat'], primary: ['queue', 'appointments', 'patients'] },
  { id: 'pharmacy', label: 'Farmasi', title: 'Ringkasan farmasi', roles: ['apoteker'], primary: ['prescriptions', 'inventory'] },
  { id: 'lab', label: 'Laboratorium', title: 'Pemeriksaan laboratorium', roles: ['analis'], primary: ['lab'] },
  { id: 'cashier', label: 'Pembayaran', title: 'Ringkasan tagihan', roles: ['front_desk'], primary: ['cashier'] }
] as const

export type DashboardMode = typeof dashboardModes[number]
export type DashboardId = DashboardMode['id']
export type DashboardLink = { view: string, label: string, icon: string, query?: Record<string, string> }

export function dashboardModesFor(desk: Desk, accessible: (view: string) => boolean) {
  return dashboardModes.filter((mode) => {
    if (!mode.primary.some(accessible)) return false
    if (mode.id === 'consult') return desk.can('rme.create') || !!desk.staff.value?.roles.some(role => role === 'dokter' || role === 'dokter_pj')
    return true
  })
}

export function formatDashboardTime(value: string | number, timeZone: string) {
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return '—'
  return new Intl.DateTimeFormat('id-ID', { timeZone, hour: '2-digit', minute: '2-digit', hour12: false }).format(date)
}
