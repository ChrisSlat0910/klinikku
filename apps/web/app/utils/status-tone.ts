const colors: Record<string, string> = {
  'waiting': 'blue', 'pending': 'blue', 'open': 'blue', 'confirmed': 'blue', 'approved': 'blue',
  'called': 'amber', 'waiting_reply': 'amber', 'investigating': 'amber', 'requested': 'amber',
  'in_progress': 'violet', 'processing': 'violet', 'preparing': 'violet', 'monitoring': 'violet',
  'done': 'green', 'completed': 'green', 'resolved': 'green', 'paid': 'green', 'active': 'green',
  'activated': 'green', 'dispensed': 'green', 'ready': 'green', 'verified': 'green',
  'escalated': 'rose', 'cancelled': 'rose', 'denied': 'rose', 'revoked': 'rose', 'critical': 'rose',
  'Menunggu': 'blue', 'Baru': 'blue', 'Terbuka': 'blue', 'Dipanggil': 'amber', 'Diminta': 'amber',
  'Terkonfirmasi': 'blue', 'Investigasi': 'amber', 'Dalam penanganan': 'violet', 'Sedang dilayani': 'violet',
  'Aktif': 'green', 'Selesai': 'green', 'Pulih': 'green', 'Lunas': 'green', 'Disetujui': 'blue',
  'Dieskalasi': 'rose', 'Ditolak': 'rose', 'Dicabut': 'rose'
}

export function statusTone(status?: string) {
  return status ? colors[status] : undefined
}
