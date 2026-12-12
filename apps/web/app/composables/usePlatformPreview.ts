import type { PlatformActor, PlatformData, PlatformEntry, PlatformTicket } from '~/utils/platform-preview'
import { platformActors, platformFixture } from '~/utils/platform-preview'

export function usePlatformPreview() {
  const data = useState<PlatformData>('platform-preview', platformFixture)

  function next(prefix: string) {
    return `${prefix}-${++data.value.sequence}`
  }

  function log(actor: string, entry: PlatformEntry, action: string, reason: string) {
    data.value.audit.unshift({ id: next('AUD'), title: `${entry.id} · ${action}`, summary: `${actor} · ${reason}`, context: entry.context, status: 'Tercatat' })
  }

  function createTicket(reporter: PlatformTicket['reporter'], title: string, detail: string, clinic: string) {
    const ticket: PlatformTicket = {
      id: next('SUP'), title, summary: detail, context: reporter === 'clinic' ? clinic : 'Pelapor pasien demo',
      status: 'Baru', reporter, messages: []
    }
    data.value.tickets.unshift(ticket)
    log(reporter === 'clinic' ? 'Pelapor klinik' : 'Pelapor pasien', ticket, 'Tiket dibuat', 'Laporan diterima')
    return ticket
  }

  function reply(ticket: PlatformTicket, author: string, text: string, internal: boolean) {
    ticket.messages.push({ id: next('REP'), author, text, internal })
    if (!internal && author.startsWith('Pelapor')) ticket.status = 'Baru'
    if (!internal && !author.startsWith('Pelapor')) ticket.status = 'Menunggu balasan'
    log(author, ticket, 'Pesan dicatat', internal ? 'Catatan internal' : 'Pesan untuk pelapor')
  }

  function change(actor: PlatformActor, entry: PlatformEntry, status: string, reason: string) {
    entry.status = status
    log(platformActors[actor].label, entry, status, reason)
  }

  return { data, next, log, createTicket, reply, change }
}
