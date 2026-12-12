export const platformSections = {
  overview: { label: 'Ringkasan', icon: 'i-lucide-layout-dashboard' },
  tickets: { label: 'Tiket dukungan', icon: 'i-lucide-inbox' },
  clinics: { label: 'Klinik', icon: 'i-lucide-building-2' },
  incidents: { label: 'Insiden dan layanan', icon: 'i-lucide-activity' },
  onboarding: { label: 'Onboarding', icon: 'i-lucide-list-checks' },
  billing: { label: 'Langganan', icon: 'i-lucide-receipt' },
  access: { label: 'Akses diagnostik', icon: 'i-lucide-key-round' },
  operators: { label: 'Operator', icon: 'i-lucide-users-round' },
  configuration: { label: 'Konfigurasi platform', icon: 'i-lucide-settings' },
  audit: { label: 'Audit', icon: 'i-lucide-file-clock' }
} as const

export type PlatformSection = keyof typeof platformSections
export const platformActors = {
  owner: { label: 'Pemilik platform', home: 'overview', views: ['overview', 'clinics', 'billing', 'access', 'operators', 'configuration', 'audit'] },
  admin: { label: 'Admin platform', home: 'overview', views: ['overview', 'tickets', 'clinics', 'incidents', 'onboarding', 'access', 'audit'] },
  cs: { label: 'Layanan pelanggan', home: 'tickets', views: ['tickets', 'clinics', 'incidents', 'access'] },
  engineering: { label: 'Dukungan teknis', home: 'incidents', views: ['incidents', 'tickets', 'access'] },
  onboarding: { label: 'Petugas onboarding', home: 'onboarding', views: ['onboarding', 'clinics'] },
  billing: { label: 'Petugas langganan', home: 'billing', views: ['billing', 'clinics'] },
  auditor: { label: 'Auditor dan privasi', home: 'audit', views: ['audit', 'access', 'incidents'] },
  security: { label: 'Keamanan platform', home: 'access', views: ['access', 'incidents', 'audit'] }
} as const satisfies Record<string, { label: string, home: PlatformSection, views: readonly PlatformSection[] }>
export type PlatformActor = keyof typeof platformActors
export type PlatformEntry = { id: string, title: string, summary: string, status: string, context: string }
export type TicketReply = { id: string, author: string, text: string, internal: boolean }
export type PlatformTicket = PlatformEntry & { reporter: 'clinic' | 'patient', messages: TicketReply[] }
export type AccessRequest = PlatformEntry & { ticket: string, expires?: number, requestedBy: PlatformActor }
export type PlatformData = {
  tickets: PlatformTicket[]
  clinics: PlatformEntry[]
  incidents: PlatformEntry[]
  onboarding: PlatformEntry[]
  billing: PlatformEntry[]
  access: AccessRequest[]
  operators: PlatformEntry[]
  configuration: PlatformEntry[]
  audit: PlatformEntry[]
  sequence: number
}

export function isPlatformActor(value: unknown): value is PlatformActor {
  return typeof value === 'string' && Object.hasOwn(platformActors, value)
}

export function platformFixture(): PlatformData {
  return {
    sequence: 1044,
    tickets: [
      { id: 'SUP-1042', title: 'Pembaruan antrean di ruang tunggu', summary: 'Layar panggilan tertinggal setelah koneksi dipulihkan.', status: 'Baru',
        context: 'Klinik Pratama Melati', reporter: 'clinic', messages: [] },
      { id: 'SUP-1043', title: 'Tautan antrean tidak terbuka', summary: 'Saya ingin memeriksa kembali nomor antrean dari klinik.', status: 'Menunggu balasan',
        context: 'Pelapor pasien demo', reporter: 'patient', messages: [
          { id: 'REP-1', author: 'Customer Service', text: 'Mohon jelaskan pesan yang tampil di layar.', internal: false }
        ] },
      { id: 'SUP-1044', title: 'Notifikasi janji temu tertunda', summary: 'Klinik melaporkan beberapa notifikasi belum terkirim.', status: 'Dieskalasi',
        context: 'Klinik Utama Anggrek', reporter: 'clinic', messages: [
          { id: 'REP-2', author: 'Customer Service', text: 'Kasus diteruskan ke operator untuk ditinjau.', internal: false },
          { id: 'REP-3', author: 'Admin platform', text: 'Cocokkan dengan insiden INC-31 dan ID korelasi demo-31.', internal: true }
        ] }
    ],
    clinics: [
      { id: 'K-012', title: 'Klinik Pratama Melati', summary: 'Klinik pratama · Jakarta', status: 'Aktif', context: 'Paket Klinik' },
      { id: 'K-028', title: 'Klinik Utama Anggrek', summary: 'Klinik utama · Makassar', status: 'Aktif', context: 'Paket Klinik Plus' },
      { id: 'K-035', title: 'Praktik Mandiri Kenanga', summary: 'Praktik mandiri · Jayapura', status: 'Onboarding', context: 'Paket Praktik' }
    ],
    incidents: [
      { id: 'INC-31', title: 'Antrean pengiriman WhatsApp meningkat', summary: 'Pengiriman provider melambat. Korelasi demo-31 · sektor notifikasi.', status: 'Investigasi', context: 'Worker · WhatsApp' },
      { id: 'INC-29', title: 'Sambungan layar panggilan terputus', summary: 'Koneksi tersambung kembali setelah percobaan kedua. Korelasi demo-29.', status: 'Pulih', context: 'Reverb' },
      { id: 'SVC-01', title: 'API dan basis data', summary: 'Pemeriksaan kesehatan simulasi berhasil.', status: 'Normal', context: 'Layanan inti' },
      { id: 'SVC-02', title: 'Identitas Google', summary: 'Pemeriksaan layanan simulasi berhasil.', status: 'Normal', context: 'Integrasi akun' }
    ],
    onboarding: [{ id: 'ON-12', title: 'Praktik Mandiri Kenanga', summary: 'Profil klinik disiapkan. Verifikasi kontak owner demo masih terbuka.', status: 'Verifikasi', context: 'Aktivasi tenant' }],
    billing: [
      { id: 'SUB-31', title: 'Klinik Pratama Melati', summary: 'Paket Klinik · periode simulasi berjalan', status: 'Lunas', context: 'Rp 399.000' },
      { id: 'SUB-32', title: 'Klinik Utama Anggrek', summary: 'Paket Klinik Plus · periode simulasi berjalan', status: 'Terbuka', context: 'Rp 799.000' }
    ],
    access: [{ id: 'AKS-01', title: 'Diagnostik notifikasi', summary: 'Periksa status job terkait tiket tanpa membaca data pasien.', status: 'Diminta', context: 'Klinik Utama Anggrek', ticket: 'SUP-1044', requestedBy: 'cs' }],
    operators: [
      { id: 'OP-01', title: 'Ayu · Operator demo', summary: 'Admin platform', status: 'Aktif', context: 'Operasi' },
      { id: 'OP-02', title: 'Dian · Operator demo', summary: 'Customer Service', status: 'Aktif', context: 'Dukungan' },
      { id: 'OP-03', title: 'Raka · Operator demo', summary: 'Dukungan teknis', status: 'Aktif', context: 'Engineering' }
    ],
    configuration: [
      { id: 'CFG-01', title: 'Penerimaan onboarding', summary: 'Skenario pengaturan permintaan aktivasi klinik baru.', status: 'Aktif', context: 'Pendaftaran tenant' },
      { id: 'CFG-02', title: 'Notifikasi status insiden', summary: 'Skenario pengaturan pemberitahuan operator.', status: 'Aktif', context: 'Operasional' }
    ],
    audit: [{ id: 'AUD-01', title: 'Tiket SUP-1044 dieskalasi', summary: 'Customer Service · notifikasi terlambat', status: 'Tercatat', context: 'Klinik Utama Anggrek' }]
  }
}
