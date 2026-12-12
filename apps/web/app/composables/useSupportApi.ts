export function useSupportApi() {
  const baseURL = useRuntimeConfig().public.apiBaseUrl.replace(/\/$/, '')
  const token = ref('')
  const busy = ref(false)
  const error = ref('')

  function api<T>(path: string, options?: { method?: 'GET' | 'POST' | 'PATCH', body?: Record<string, unknown>, query?: Record<string, string | number> }) {
    const requestToken = token.value
    return $fetch<{ data: T, meta: SupportPageMeta | null }>(`/api/v1${path}`, {
      baseURL,
      headers: { Accept: 'application/json', ...(requestToken ? { Authorization: `Bearer ${requestToken}` } : {}) },
      retry: 0,
      ...options,
      onResponseError({ response }) {
        if (response.status === 401 && requestToken && token.value === requestToken) token.value = ''
      }
    })
  }

  async function run(task: () => Promise<unknown>) {
    if (busy.value) return
    busy.value = true
    error.value = ''
    try {
      await task()
    } catch (failure) {
      const response = failure as { statusCode?: number, data?: { error?: { code?: string, message?: string }, message?: string, errors?: Record<string, string[]> } }
      const code = response.data?.error?.code
      if (code === 'INVALID_CREDENTIALS') error.value = 'Periksa kembali identitas akun dan kata sandi.'
      else if (response.statusCode === 401) error.value = 'Sesi berakhir. Masuk kembali untuk melanjutkan.'
      else if (response.statusCode === 403) error.value = 'Akun ini tidak memiliki izin untuk tindakan tersebut.'
      else if (response.statusCode === 404) error.value = 'Data tidak ditemukan. Muat ulang daftar.'
      else if (response.statusCode === 429) error.value = 'Terlalu banyak percobaan. Coba lagi beberapa saat lagi.'
      else if (response.data?.errors) error.value = 'Periksa kembali isian formulir.'
      else error.value = response.data?.error?.message || response.data?.message || 'Layanan tidak dapat dihubungi. Coba lagi.'
    } finally {
      busy.value = false
    }
  }

  return { api, token, busy, error, run }
}

export interface SupportPageMeta {
  current_page: number
  last_page: number
  total: number
}

export const supportStatuses = {
  open: 'Terbuka',
  in_progress: 'Dalam penanganan',
  waiting_reply: 'Menunggu pelapor',
  escalated: 'Dieskalasi',
  resolved: 'Selesai'
}

export interface SupportTicketRow {
  id: number
  clinic_id: number
  clinic?: { id: number, name: string } | null
  reporter_type: 'clinic' | 'patient'
  title: string
  status: keyof typeof supportStatuses
  updated_at: string
}

export interface SupportTicketDetail extends SupportTicketRow {
  message: string
  created_at: string
  messages: { id: number, author: 'operator' | 'reporter', internal: boolean, message: string, created_at: string }[]
  message_meta: SupportPageMeta
}

export function supportDate(date: string) {
  return new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(date))
}
