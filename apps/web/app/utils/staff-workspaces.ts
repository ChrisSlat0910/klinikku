export type Desk = ReturnType<typeof useFrontDesk>
export type WorkspaceId = 'clinical' | 'referrals' | 'prescriptions' | 'inventory' | 'lab' | 'cashier' | 'reports' | 'staff' | 'roles' | 'assistant' | 'settings'

export const workspaces = [
  { id: 'clinical', label: 'Rekam medis', icon: 'i-lucide-clipboard-plus', permission: 'rme.view', group: 'Pelayanan' },
  { id: 'referrals', label: 'Rujukan', icon: 'i-lucide-signpost', permission: 'referral.view', group: 'Pelayanan' },
  { id: 'prescriptions', label: 'Resep', icon: 'i-lucide-pill', permission: 'prescription.view', group: 'Pelayanan' },
  { id: 'inventory', label: 'Stok obat', icon: 'i-lucide-package', permission: 'pharmacy.view', group: 'Pelayanan' },
  { id: 'lab', label: 'Laboratorium', icon: 'i-lucide-flask-conical', permission: 'lab.view', group: 'Pelayanan', feature: 'lab' },
  { id: 'cashier', label: 'Pembayaran', icon: 'i-lucide-receipt', permission: 'billing.view', group: 'Kunjungan' },
  { id: 'assistant', label: 'Asisten', icon: 'i-lucide-message-square-text', permission: 'ai.use', group: 'Pelayanan' },
  { id: 'reports', label: 'Laporan', icon: 'i-lucide-chart-no-axes-column', permission: 'report.view', group: 'Manajemen' },
  { id: 'staff', label: 'Staf', icon: 'i-lucide-users-round', permission: 'staff.view', group: 'Manajemen' },
  { id: 'roles', label: 'Peran dan izin', icon: 'i-lucide-shield-check', permission: 'role.view', group: 'Manajemen' },
  { id: 'settings', label: 'Pengaturan klinik', icon: 'i-lucide-settings', permission: 'settings.view', group: 'Manajemen' }
] as const satisfies readonly { id: WorkspaceId, label: string, icon: string, permission: string, group: string, feature?: string }[]

export interface Named {
  id: number
  name: string
}

export type Entry = { id: number } & Record<string, unknown>
export type CompactWorkItem = {
  title: string
  description?: string
  preview?: string
  status?: string
  tone?: string
  icon?: string
}

export function isDoctorRole(roles: readonly string[] = []) {
  return roles.includes('dokter') || roles.includes('dokter_pj')
}

export function textValue(value: unknown) {
  return typeof value === 'string' || typeof value === 'number' ? String(value) : '—'
}

export function relationName(value: unknown) {
  return value && typeof value === 'object' && 'name' in value ? textValue(value.name) : '—'
}

export function money(value: unknown) {
  const amount = Number(value)
  return value == null || !Number.isFinite(amount)
    ? '—'
    : new Intl.NumberFormat('id-ID', {
        style: 'currency', currency: 'IDR', maximumFractionDigits: 0
      }).format(amount)
}

export function workspaceError(error: unknown) {
  if (error && typeof error === 'object' && 'data' in error) {
    const data = error.data as { error?: { code?: string }, errors?: Record<string, string[]> } | undefined
    if (data?.error?.code === 'INSUFFICIENT_STOCK') return 'Stok obat tidak mencukupi. Periksa persediaan lalu coba lagi.'
    if (data?.error?.code === 'ALREADY_PAID') return 'Tagihan sudah dibayar. Muat ulang untuk melihat status terbaru.'
    if (data?.error?.code === 'CONFLICT') return 'Data sudah berubah. Muat ulang untuk melihat status terbaru.'
    if (data?.error?.code === 'CONSENT_REQUIRED') return 'Persetujuan pasien diperlukan untuk melihat rekam medis ini.'
    if (data?.error?.code === 'AI_UNAVAILABLE') return 'Asisten sedang tidak tersedia. Coba lagi nanti.'
    const validation = Object.values(data?.errors ?? {}).flat()[0]
    if (validation) return validation
  }
  return 'Permintaan gagal. Coba lagi.'
}

export const statusLabels: Record<string, string> = {
  pending: 'Menunggu', preparing: 'Disiapkan', ready: 'Siap', dispensed: 'Diserahkan',
  processing: 'Diproses', completed: 'Selesai', cancelled: 'Dibatalkan', paid: 'Lunas',
  active: 'Aktif', inactive: 'Nonaktif', routine: 'Rutin', urgent: 'Mendesak', emergency: 'Darurat'
}
