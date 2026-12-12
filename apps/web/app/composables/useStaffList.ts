import type { Desk, Entry } from '~/utils/staff-workspaces'
import { workspaceError } from '~/utils/staff-workspaces'

export function useStaffList(desk: Desk, source: () => { path: string, query?: Record<string, string | number> } | null) {
  const page = ref(1)
  const lastPage = ref(1)
  const rows = shallowRef<Entry[]>([])
  const loading = ref(false)
  const error = ref('')
  let request = 0

  async function load(target = page.value) {
    const current = ++request
    const config = source()
    if (!config) return
    loading.value = true
    error.value = ''
    try {
      const result = await desk.api<Entry[]>(config.path, { query: { ...config.query, page: target } })
      if (current !== request) return
      rows.value = result.data
      page.value = target
      lastPage.value = result.meta?.last_page ?? 1
      if (page.value > lastPage.value) await load(lastPage.value)
    } catch (failure) {
      if (current === request) error.value = workspaceError(failure)
    } finally {
      if (current === request) loading.value = false
    }
  }

  function reset() {
    request++
    rows.value = []
    page.value = 1
    lastPage.value = 1
    loading.value = false
    error.value = ''
  }
  onUnmounted(reset)
  return { rows, page, lastPage, loading, error, load, reset }
}
