import type { PlatformActor } from './platform-preview'

export type PlatformOperation = 'overview' | 'clinics' | 'onboarding' | 'incidents' | 'billing' | 'operators' | 'configuration'
export type PlatformView = PlatformOperation | 'tickets' | 'access' | 'audit'
export type OperatorRole = PlatformActor
export type LiveOperator = { id: number, name: string, role: OperatorRole }

export const liveViews: Record<OperatorRole, PlatformView[]> = {
  owner: ['overview', 'clinics', 'onboarding', 'incidents', 'billing', 'access', 'operators', 'configuration', 'audit'],
  admin: ['overview', 'tickets', 'clinics', 'incidents', 'onboarding', 'access', 'audit'],
  cs: ['tickets', 'clinics', 'incidents', 'access'],
  engineering: ['incidents', 'tickets', 'access'],
  onboarding: ['onboarding', 'clinics'],
  billing: ['billing', 'clinics'],
  security: ['access', 'incidents', 'audit'],
  auditor: ['audit', 'incidents']
}

export function isPlatformOperation(view: PlatformView): view is PlatformOperation {
  return view !== 'tickets' && view !== 'access' && view !== 'audit'
}

export const operationStatuses: Record<string, string> = {
  pending: 'Menunggu verifikasi',
  verified: 'Terverifikasi',
  activated: 'Klinik aktif',
  investigating: 'Investigasi',
  monitoring: 'Pemantauan',
  resolved: 'Pulih',
  open: 'Belum lunas',
  paid: 'Lunas',
  minor: 'Ringan',
  major: 'Besar',
  critical: 'Kritis'
}

export const clinicTypes = {
  praktek_mandiri: 'Praktik mandiri',
  klinik_pratama: 'Klinik pratama',
  klinik_utama: 'Klinik utama'
}

export const auditEventLabels: Record<string, string> = {
  'operator.login': 'Operator masuk',
  'operator.updated': 'Akun operator diperbarui',
  'ticket.reply': 'Balasan dikirim',
  'ticket.internal_note': 'Catatan internal ditambahkan',
  'ticket.open': 'Tiket dibuka',
  'ticket.in_progress': 'Tiket mulai ditangani',
  'ticket.waiting_reply': 'Tiket menunggu balasan pelapor',
  'ticket.escalated': 'Tiket dieskalasi',
  'ticket.resolved': 'Tiket selesai',
  'access.request': 'Akses diagnostik diminta',
  'access.approve': 'Akses diagnostik disetujui',
  'access.deny': 'Akses diagnostik ditolak',
  'access.activate': 'Akses diagnostik diaktifkan',
  'access.revoke': 'Akses diagnostik dicabut',
  'access.revoked_for_resolved_ticket': 'Akses dicabut saat tiket selesai',
  'diagnostics.read': 'Diagnostik klinik dibuka',
  'onboarding.created': 'Pendaftaran klinik ditambahkan',
  'onboarding.verify': 'Pendaftaran klinik diverifikasi',
  'onboarding.activate': 'Klinik diaktifkan',
  'onboarding.reissue': 'Kode aktivasi pemilik diterbitkan ulang',
  'incident.created': 'Insiden dicatat',
  'incident.investigating': 'Insiden dalam investigasi',
  'incident.monitoring': 'Insiden dalam pemantauan',
  'incident.resolved': 'Insiden pulih',
  'subscription.created': 'Tagihan langganan dibuat',
  'subscription.payment_recorded': 'Pembayaran langganan dicatat',
  'configuration.onboarding_enabled': 'Pendaftaran klinik dibuka',
  'configuration.onboarding_paused': 'Pendaftaran klinik dijeda'
}
