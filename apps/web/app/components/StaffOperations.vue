<script setup lang="ts">
import type { CompactWorkItem, Desk, Entry } from '~/utils/staff-workspaces'
import { statusTone } from '~/utils/status-tone'
import { isDoctorRole, money, relationName, statusLabels, textValue, workspaceError } from '~/utils/staff-workspaces'
import StaffClinical from './StaffClinical.vue'

const props = defineProps<{ desk: Desk, section: 'referrals' | 'prescriptions' | 'inventory' | 'lab' | 'cashier' }>()
const route = useRoute()
const composer = useTemplateRef('prescriptionComposer')
const tabletDetail = useMediaQuery('(min-width: 920px) and (max-width: 1199px) and (min-height: 550px)')
const splitPrescriptions = computed(() => props.section === 'prescriptions' && tabletDetail.value)
const catalogEditing = ref(false)
const catalogFields = [
  { key: 'category', label: 'Kategori obat', maxlength: 100 },
  { key: 'dosage_form', label: 'Bentuk sediaan', maxlength: 100 },
  { key: 'strength', label: 'Kekuatan', maxlength: 100 },
  { key: 'kfa_code', label: 'Kode produk KFA (opsional)', maxlength: 8, pattern: '(92|93)[0-9]{6}' }
] as const
const search = ref('')
const filter = ref('')
const appliedSearch = ref('')
const ownPrescriptions = computed(() => isDoctorRole(props.desk.staff.value?.roles))
const prescriptionSearch = ref('')
const prescriptionTerm = ref('')
const prescriptionStatus = ref('all')
const prescriptionStatuses = ['pending', 'preparing', 'ready', 'dispensed', 'cancelled']
const prescriptionLanes = [
  { value: 'all', label: 'Semua' },
  { value: 'active', label: 'Belum diserahkan' },
  { value: 'dispensed', label: 'Diserahkan' }
]
const prescriptionFiltersOpen = ref(false)
const draftPrescriptionStatus = ref('all')
const emptyPrescriptionFilters = { drug: '', doctor: '', date_from: '', date_to: '', date_field: 'created_at' }
const prescriptionFilters = reactive({ ...emptyPrescriptionFilters })
const appliedPrescriptionFilters = shallowRef({ ...emptyPrescriptionFilters })
const prescriptionFilterCount = computed(() => {
  const applied = appliedPrescriptionFilters.value
  return Number(!!applied.drug) + Number(!!applied.doctor)
    + Number(!!(applied.date_from || applied.date_to || applied.date_field === 'dispensed_at'))
})
const clinicClock = computed(() => new Intl.DateTimeFormat('id-ID', {
  dateStyle: 'medium', timeStyle: 'short', timeZone: props.desk.staff.value?.clinic.timezone ?? 'Asia/Jakarta'
}))
const billingView = ref<'pending' | 'history'>('pending')
const date = ref('')
const toast = useToast()
const selected = shallowRef<Entry>()
const open = ref(false)
const busy = ref(false)
const error = ref('')
const invoice = shallowRef<Entry>()
const invoiceLoading = ref(false)
const invoiceFailed = ref(false)
const form = reactive({
  category: '', dosage_form: '', strength: '', kfa_code: '',
  name: '', generic_name: '', unit: '', stock: 0, min_stock: 10, price: 0,
  type: 'in', quantity: 1, notes: '', interpretation: '', results: {} as Record<string, string>,
  payment_method: 'tunai', discount: 0
})
const filters = computed(() => {
  if (props.section === 'lab') return ['pending', 'processing', 'completed']
  return []
})
watch(() => [route.query.status, route.query.stock], ([status, stock]) => {
  if (props.section === 'prescriptions') {
    prescriptionStatus.value = typeof status === 'string' && (status === 'active' || prescriptionStatuses.includes(status)) ? status : 'all'
    return
  }
  filter.value = props.section === 'inventory' && stock === 'low'
    ? 'low'
    : typeof status === 'string' && filters.value.includes(status) ? status : ''
}, { immediate: true })
const titles = {
  referrals: 'Rujukan',
  prescriptions: 'Resep',
  inventory: 'Stok obat',
  lab: 'Laboratorium',
  cashier: 'Pembayaran'
}
const searchQuery = computed(() => {
  if (props.section === 'prescriptions') {
    const query = { ...appliedPrescriptionFilters.value, search: prescriptionTerm.value, status: prescriptionStatus.value }
    return Object.fromEntries(Object.entries(query).filter(([, value]) => value))
  }
  const params: Record<string, string | number> = {}
  if (filters.value.length && filter.value) params.status = filter.value
  if (props.section === 'inventory' && appliedSearch.value) params.search = appliedSearch.value
  if (props.section === 'inventory' && filter.value === 'low') params.low_stock = 1
  if (props.section === 'cashier' && billingView.value === 'history' && date.value) params.date = date.value
  return params
})
const list = useStaffList(props.desk, () => ({
  path: {
    referrals: '/referral', prescriptions: '/pharmacy/prescriptions', inventory: '/pharmacy/drugs',
    lab: '/lab/orders', cashier: `/billing/${billingView.value}`
  }[props.section],
  query: searchQuery.value
}))
const { rows, page, lastPage, loading, error: loadError } = list
const labelStatus = (row: Entry) => statusLabels[textValue(row.status)] ?? textValue(row.status)
const patient = (row: Entry) => row.patient ? relationName(row.patient) : textValue(row.patient_name)
const field = (label: string, key: string) => ({ label, value: (row: Entry) => textValue(row[key]) })
const patientColumn = { label: 'Pasien', value: patient }
const statusColumn = { label: 'Status', value: labelStatus }
function compactItem(row: Entry): CompactWorkItem {
  const title = patient(row)
  const status = labelStatus(row)
  const tone = statusTone(textValue(row.status))
  if (props.section === 'prescriptions') {
    const medicines = items(row)
    const preview = medicines.slice(0, 2).map(item => `${textValue(item.drug_name)} ×${textValue(item.quantity)}`)
    if (medicines.length > 2) preview.push(`+${medicines.length - 2} obat`)
    return {
      title, description: `#${row.id} · ${prescriptionTime(row.created_at)}`,
      preview: preview.join(' · '), status, tone, icon: 'i-lucide-pill'
    }
  }
  if (props.section === 'inventory') {
    const low = Number(row.stock) <= Number(row.min_stock)
    return {
      title: textValue(row.name), description: [row.category, row.strength, row.dosage_form].filter(Boolean).join(' · '),
      status: low ? 'Stok menipis' : undefined, tone: low ? 'amber' : undefined,
      preview: `${textValue(row.stock)} ${textValue(row.unit)} · ${money(row.price)}`, icon: 'i-lucide-package'
    }
  }
  if (props.section === 'lab') return {
    title, description: relationName(row.doctor), preview: requested(row).join(', '), status, tone, icon: 'i-lucide-flask-conical'
  }
  if (props.section === 'referrals') return {
    title, description: textValue(row.digital_code), preview: textValue(row.destination_facility),
    status: statusLabels[textValue(row.urgency)], icon: 'i-lucide-signpost'
  }
  return billingView.value === 'pending'
    ? { title, description: textValue(row.queue_number), status: 'Belum dibayar', tone: 'amber', icon: 'i-lucide-receipt' }
    : { title, description: textValue(row.invoice_number), preview: money(row.total), status, tone, icon: 'i-lucide-receipt' }
}
const doctorColumn = { label: 'Dokter', value: (row: Entry) => relationName(row.doctor) }
const amountColumn = { label: 'Jumlah', value: (row: Entry) => money(row.total) }
const columns = computed(() => ({
  referrals: [field('Kode', 'digital_code'), patientColumn, field('Fasilitas tujuan', 'destination_facility'),
    { label: 'Urgensi', value: (row: Entry) => statusLabels[textValue(row.urgency)] ?? textValue(row.urgency) }],
  prescriptions: [
    { label: 'No. resep', value: (row: Entry) => `#${row.id}` }, patientColumn, ...(!ownPrescriptions.value ? [doctorColumn] : []),
    { label: 'Obat dan jumlah', value: (row: Entry) => items(row).map(item => `${textValue(item.drug_name)} ×${textValue(item.quantity)}`).join(', ') || '—' },
    statusColumn, { label: 'Dibuat', value: (row: Entry) => prescriptionTime(row.created_at) },
    { label: 'Diserahkan', value: (row: Entry) => prescriptionTime(row.dispensed_at) }
  ],
  inventory: [field('Obat', 'name'), field('Kategori', 'category'), field('Stok', 'stock'), field('Satuan', 'unit'), field('Batas stok', 'min_stock'),
    { label: 'Harga', value: (row: Entry) => money(row.price) }],
  lab: [patientColumn, doctorColumn, { label: 'Pemeriksaan', value: (row: Entry) => requested(row).join(', ') }, statusColumn],
  cashier: billingView.value === 'pending'
    ? [field('Nomor antrean', 'queue_number'), patientColumn, doctorColumn]
    : [field('Nomor tagihan', 'invoice_number'), patientColumn, amountColumn, statusColumn]
}[props.section]))
const action = computed(() => {
  const row = selected.value
  if (props.section === 'inventory' && props.desk.can('pharmacy.manage')) {
    if (catalogEditing.value) return 'Simpan data katalog'
    return row ? 'Simpan stok' : 'Tambah obat'
  }
  if (props.section === 'prescriptions' && row && ['pending', 'preparing', 'ready'].includes(textValue(row.status)) && props.desk.can('prescription.dispense')) return 'Serahkan obat'
  if (props.section === 'lab' && row && !row.result && row.status !== 'completed' && props.desk.can('lab.result')) return 'Simpan hasil'
  if (props.section === 'cashier' && billingView.value === 'pending' && !invoiceLoading.value && !invoiceFailed.value && row?.patient_id && props.desk.can('billing.process')) return 'Catat pembayaran'
  return undefined
})
const panelTitle = computed(() => {
  if (!selected.value) return 'Tambah obat'
  if (props.section === 'inventory') return catalogEditing.value ? 'Ubah data katalog' : 'Rincian stok'
  return { referrals: 'Detail rujukan', prescriptions: 'Rincian resep', lab: 'Hasil pemeriksaan', cashier: 'Rincian tagihan' }[props.section]
})

function requested(row: Entry | undefined): string[] {
  return Array.isArray(row?.tests_requested) ? row.tests_requested.filter((item): item is string => typeof item === 'string') : []
}

function prescriptionTime(value: unknown) {
  const timestamp = new Date(textValue(value))
  return Number.isNaN(timestamp.getTime()) ? '—' : clinicClock.value.format(timestamp)
}

function applyPrescriptionFilters() {
  appliedPrescriptionFilters.value = {
    ...prescriptionFilters,
    drug: prescriptionFilters.drug.trim(),
    doctor: ownPrescriptions.value ? '' : prescriptionFilters.doctor.trim()
  }
  prescriptionStatus.value = draftPrescriptionStatus.value
  prescriptionFiltersOpen.value = false
}

function openPrescriptionFilters() {
  Object.assign(prescriptionFilters, appliedPrescriptionFilters.value)
  draftPrescriptionStatus.value = prescriptionStatus.value
  prescriptionFiltersOpen.value = true
}

function resetPrescriptionFilters() {
  Object.assign(prescriptionFilters, emptyPrescriptionFilters)
  applyPrescriptionFilters()
}

function items(row: Entry | undefined): Entry[] {
  return Array.isArray(row?.items) ? row.items : []
}

function resultRows(row: Entry | undefined) {
  const result = row?.result
  if (!result || typeof result !== 'object' || !('results' in result) || !result.results || typeof result.results !== 'object') return []
  return Object.entries(result.results)
}

async function view(row?: Entry) {
  selected.value = row
  catalogEditing.value = false
  for (const { key } of catalogFields) form[key] = typeof row?.[key] === 'string' ? row[key] : ''
  error.value = ''
  invoice.value = undefined
  invoiceFailed.value = false
  Object.assign(form, { name: '', generic_name: '', unit: '', stock: 0, min_stock: 10, price: 0,
    type: 'in', quantity: 1, notes: '', interpretation: '', results: {}, payment_method: 'tunai', discount: 0 })
  open.value = true
  if (props.section !== 'cashier' || billingView.value !== 'pending' || !row) return
  invoiceLoading.value = true
  try {
    const response = await props.desk.api<Entry>(`/billing/${row.id}`)
    if (selected.value === row) invoice.value = response.data
  } catch (failure) {
    if (selected.value === row && !(failure && typeof failure === 'object' && 'statusCode' in failure && failure.statusCode === 404)) {
      invoiceFailed.value = true
      error.value = workspaceError(failure)
    }
  } finally {
    if (selected.value === row) invoiceLoading.value = false
  }
}

async function save() {
  const row = selected.value
  if (!action.value || busy.value) return
  busy.value = true
  error.value = ''
  try {
    if (props.section === 'inventory') {
      const catalog = Object.fromEntries(catalogFields.map(({ key }) => [key, form[key].trim() || null]))
      if (row && catalogEditing.value) await props.desk.api(`/pharmacy/drugs/${row.id}/catalog`, {
        method: 'PATCH', body: catalog
      })
      else if (row) await props.desk.api(`/pharmacy/drugs/${row.id}/stock`, {
        method: 'PATCH', body: { type: form.type, quantity: form.quantity, notes: form.notes || null }
      })
      else await props.desk.api('/pharmacy/drugs', {
        method: 'POST', body: { ...catalog, name: form.name, generic_name: form.generic_name || null, unit: form.unit, stock: form.stock, min_stock: form.min_stock, price: form.price }
      })
    }
    if (props.section === 'prescriptions' && row) {
      await props.desk.api(`/pharmacy/prescriptions/${row.id}/dispense`, { method: 'PATCH' })
    }
    if (props.section === 'lab' && row) {
      await props.desk.api(`/lab/orders/${row.id}/results`, {
        method: 'POST', body: { results: form.results, interpretation: form.interpretation || null }
      })
    }
    if (props.section === 'cashier' && row) {
      await props.desk.api(`/billing/${row.id}/pay`, { method: 'POST', body: { payment_method: form.payment_method, discount: form.discount } })
    }
    toast.add({ title: 'Perubahan tersimpan.', color: 'success' })
    await list.load()
    if (splitPrescriptions.value && row) {
      selected.value = rows.value.find(entry => entry.id === row.id)
    }
    if (!splitPrescriptions.value || !selected.value) open.value = false
  } catch (failure) {
    error.value = workspaceError(failure)
  } finally {
    busy.value = false
  }
}

onMounted(() => list.load())
watch([searchQuery, billingView], () => list.load(1))
</script>

<template>
  <header class="desk-heading">
    <div>
      <h1>{{ section === 'prescriptions' && ownPrescriptions ? 'Resep saya' : titles[section] }}</h1>
      <p v-if="section === 'referrals'">
        Rujukan pasien ke fasilitas atau dokter spesialis lain. Buat surat rujukan dari detail pemeriksaan pasien.
      </p>
    </div>
    <button
      v-if="section === 'prescriptions' && desk.can('prescription.create')"
      type="button"
      class="desk-button primary"
      @click="composer?.openPrescriptionComposer()"
    >
      <UIcon name="i-lucide-plus" /> Buat resep
    </button>
    <button
      v-if="section === 'inventory' && desk.can('pharmacy.manage')"
      type="button"
      class="desk-button primary"
      @click="view()"
    >
      <UIcon name="i-lucide-plus" /> Tambah obat
    </button>
  </header>
  <StaffClinical
    v-if="section === 'prescriptions' && desk.can('prescription.create')"
    ref="prescriptionComposer"
    :desk="desk"
    prescription-only
    @prescription-saved="list.load(1)"
  />
  <form
    v-if="section === 'prescriptions'"
    class="desk-toolbar prescription-toolbar"
    role="search"
    @submit.prevent="prescriptionTerm = prescriptionSearch.trim()"
  >
    <div class="desk-search">
      <UIcon
        name="i-lucide-search"
        aria-hidden="true"
      />
      <input
        v-model="prescriptionSearch"
        type="search"
        maxlength="100"
        aria-label="Cari resep"
        placeholder="Cari resep atau obat"
        @input="!($event.target as HTMLInputElement).value && (prescriptionTerm = '')"
      >
      <button
        type="submit"
        class="desk-text-button"
        aria-label="Jalankan pencarian resep"
      >
        Cari
      </button>
    </div>
    <select
      v-model="prescriptionStatus"
      aria-label="Status resep"
      class="desktop-workspace"
    >
      <option value="all">
        Semua status
      </option>
      <option value="active">
        Belum diserahkan
      </option>
      <option
        v-for="status in prescriptionStatuses"
        :key="status"
        :value="status"
      >
        {{ statusLabels[status] }}
      </option>
    </select>
    <button
      type="button"
      class="desk-button secondary prescription-filter-button"
      @click="openPrescriptionFilters"
    >
      <UIcon
        name="i-lucide-sliders-horizontal"
        aria-hidden="true"
      /> Filter
      <span
        v-if="prescriptionFilterCount"
        class="prescription-filter-count"
        :aria-label="prescriptionFilterCount + ' filter aktif'"
      >{{ prescriptionFilterCount }}</span>
    </button>
  </form>
  <div
    v-if="section === 'prescriptions'"
    class="mobile-workspace mobile-rx-lanes"
    role="group"
    aria-label="Status resep"
  >
    <button
      v-for="lane in prescriptionLanes"
      :key="lane.value"
      type="button"
      :aria-pressed="prescriptionStatus === lane.value"
      @click="prescriptionStatus = lane.value"
    >
      {{ lane.label }}
    </button>
    <button
      v-if="!prescriptionLanes.some(lane => lane.value === prescriptionStatus)"
      type="button"
      aria-pressed="true"
      @click="openPrescriptionFilters"
    >
      {{ statusLabels[prescriptionStatus] }}
    </button>
  </div>
  <StaffActionPanel
    v-if="section === 'prescriptions'"
    v-model:open="prescriptionFiltersOpen"
    title="Filter resep"
    action="Terapkan filter"
    presentation="sheet"
    @submit="applyPrescriptionFilters"
  >
    <div class="prescription-filter-fields">
      <div class="mobile-workspace">
        <label class="desk-field">Status
          <select v-model="draftPrescriptionStatus">
            <option value="all">Semua status</option>
            <option value="active">Belum diserahkan</option>
            <option
              v-for="status in prescriptionStatuses"
              :key="status"
              :value="status"
            >{{ statusLabels[status] }}</option>
          </select>
        </label>
      </div>
      <label class="desk-field">Nama obat
        <input
          v-model="prescriptionFilters.drug"
          type="search"
          maxlength="100"
        >
      </label>
      <label
        v-if="!ownPrescriptions"
        class="desk-field"
      >Dokter penerbit
        <input
          v-model="prescriptionFilters.doctor"
          type="search"
          maxlength="100"
        >
      </label>
      <label class="desk-field">Jenis tanggal
        <select v-model="prescriptionFilters.date_field">
          <option value="created_at">Tanggal resep dibuat</option>
          <option value="dispensed_at">Tanggal obat diserahkan</option>
        </select>
      </label>
      <label class="desk-field">Dari tanggal
        <input
          v-model="prescriptionFilters.date_from"
          type="date"
          :max="prescriptionFilters.date_to || undefined"
        >
      </label>
      <label class="desk-field">Sampai tanggal
        <input
          v-model="prescriptionFilters.date_to"
          type="date"
          :min="prescriptionFilters.date_from || undefined"
        >
      </label>
    </div>
    <button
      v-if="prescriptionFilterCount"
      class="desk-text-button"
      type="button"
      @click="resetPrescriptionFilters"
    >
      Hapus filter lanjutan
    </button>
  </StaffActionPanel>
  <div
    v-if="section !== 'prescriptions'"
    class="desk-toolbar"
  >
    <form
      v-if="section === 'inventory'"
      class="staff-inline-form"
      @submit.prevent="appliedSearch = search.trim()"
    >
      <label class="desk-search"><UIcon name="i-lucide-search" /><input
        v-model="search"
        type="search"
        aria-label="Cari obat"
        placeholder="Cari nama obat"
      ></label>
      <button
        type="submit"
        class="desk-button secondary"
      >
        Cari
      </button>
      <select
        v-model="filter"
        aria-label="Filter stok"
      >
        <option value="">
          Semua stok
        </option><option value="low">
          Stok menipis
        </option>
      </select>
    </form>
    <select
      v-if="filters.length"
      v-model="filter"
      aria-label="Filter status"
    >
      <option value="">
        Semua status
      </option>
      <option
        v-for="status in filters"
        :key="status"
        :value="status"
      >
        {{ statusLabels[status] }}
      </option>
    </select>
    <template v-if="section === 'cashier'">
      <div
        class="desk-view-toggle"
        aria-label="Tampilan kasir"
      >
        <button
          type="button"
          :aria-pressed="billingView === 'pending'"
          @click="billingView = 'pending'"
        >
          Belum dibayar
        </button>
        <button
          type="button"
          :aria-pressed="billingView === 'history'"
          @click="billingView = 'history'"
        >
          Riwayat pembayaran
        </button>
      </div>
      <label
        v-if="billingView === 'history'"
        class="desk-inline-field"
      >Tanggal <input
        v-model="date"
        type="date"
      ></label>
    </template>
    <button
      type="button"
      class="desk-icon-button refresh"
      :disabled="loading"
      aria-label="Muat ulang"
      @click="list.load()"
    >
      <UIcon name="i-lucide-refresh-cw" />
    </button>
  </div>
  <div
    class="workspace-results-layout"
    :data-workspace="section"
  >
    <div class="workspace-results">
      <StaffDataTable
        :columns="columns"
        :rows="rows"
        :loading="loading"
        :error="loadError"
        :page="page"
        :last-page="lastPage"
        action-label="Lihat detail"
        :compact-row="compactItem"
        :selected-id="open ? selected?.id : undefined"
        @select="view"
        @page="list.load"
        @refresh="list.load()"
      />
    </div>
    <p
      v-if="splitPrescriptions && !open && rows.length"
      class="workspace-inline-empty"
    >
      Pilih resep untuk melihat rinciannya.
    </p>
    <StaffActionPanel
      v-model:open="open"
      :inline="splitPrescriptions"
      :title="panelTitle"
      :subtitle="selected && section !== 'inventory' ? patient(selected) : undefined"
      :busy="busy"
      :action="action"
      :error="error"
      @submit="save"
    >
      <template v-if="section === 'inventory'">
        <template v-if="selected">
          <p><strong>{{ textValue(selected.name) }}</strong> · {{ textValue(selected.stock) }} {{ textValue(selected.unit) }}</p>
          <template v-if="!catalogEditing">
            <dl class="desk-details staff-record-details">
              <div
                v-for="catalogField in catalogFields"
                :key="catalogField.key"
              >
                <dt>{{ catalogField.label }}</dt><dd>{{ textValue(selected[catalogField.key]) }}</dd>
              </div>
            </dl>
            <button
              v-if="action"
              type="button"
              class="desk-text-button"
              @click="catalogEditing = true"
            >
              Ubah data katalog
            </button>
          </template>
          <template v-if="action && !catalogEditing">
            <label class="desk-field">Perubahan stok
              <select v-model="form.type"><option value="in">Stok masuk</option><option value="out">Stok keluar</option><option value="adjustment">Tetapkan jumlah akhir</option></select>
            </label>
            <label class="desk-field">Jumlah <input
              v-model.number="form.quantity"
              type="number"
              min="1"
              required
            ></label>
            <label class="desk-field">Catatan <textarea
              v-model="form.notes"
              maxlength="500"
              rows="2"
            /></label>
          </template>
        </template>
        <template v-else>
          <label class="desk-field">Nama obat <input
            v-model="form.name"
            required
            maxlength="255"
          ></label>
          <label class="desk-field">Nama generik <input
            v-model="form.generic_name"
            maxlength="255"
          ></label>
          <label class="desk-field">Satuan <input
            v-model="form.unit"
            required
            maxlength="50"
          ></label>
          <label class="desk-field">Stok awal <input
            v-model.number="form.stock"
            required
            type="number"
            min="0"
          ></label>
          <label class="desk-field">Batas stok minimum <input
            v-model.number="form.min_stock"
            required
            type="number"
            min="0"
          ></label>
          <label class="desk-field">Harga (Rp) <input
            v-model.number="form.price"
            required
            type="number"
            min="0"
            step="0.01"
          ></label>
        </template>
        <template v-if="!selected || catalogEditing">
          <label
            v-for="catalogField in catalogFields"
            :key="catalogField.key"
            class="desk-field"
          >
            {{ catalogField.label }}
            <input
              v-model.trim="form[catalogField.key]"
              :maxlength="catalogField.maxlength"
              :pattern="'pattern' in catalogField ? catalogField.pattern : undefined"
            >
          </label>
        </template>
      </template>
      <template v-if="selected && section === 'prescriptions'">
        <dl class="desk-details staff-record-details">
          <div><dt>Nomor resep</dt><dd>#{{ selected.id }}</dd></div>
          <div><dt>Dokter</dt><dd>{{ relationName(selected.doctor) }}</dd></div>
          <div><dt>Status</dt><dd>{{ labelStatus(selected) }}</dd></div>
          <div><dt>Dibuat</dt><dd>{{ prescriptionTime(selected.created_at) }}</dd></div>
          <div v-if="selected.dispensed_at">
            <dt>Diserahkan</dt><dd>{{ prescriptionTime(selected.dispensed_at) }}</dd>
          </div>
        </dl>
        <ul class="staff-detail-list">
          <li
            v-for="item in items(selected)"
            :key="item.id"
          >
            <strong>{{ textValue(item.drug_name) }} <small v-if="item.drug_id == null">· Item manual</small></strong>
            <span>{{ textValue(item.quantity) }} · {{ textValue(item.dosage) }} · {{ textValue(item.frequency) }}</span>
          </li>
        </ul>
        <p v-if="selected.notes">
          {{ textValue(selected.notes) }}
        </p>
        <p
          v-if="action"
          class="staff-note"
        >
          Konfirmasi setelah obat diserahkan. Stok akan diperbarui oleh sistem.
        </p>
      </template>
      <template v-if="selected && section === 'referrals'">
        <NuxtLink
          v-if="typeof selected.digital_code === 'string'"
          class="desk-text-button"
          :to="`/verifikasi/${encodeURIComponent(selected.digital_code)}`"
          target="_blank"
        >
          Verifikasi kode {{ selected.digital_code }}
        </NuxtLink>
        <dl class="desk-details">
          <div><dt>Tujuan</dt><dd>{{ textValue(selected.destination_facility) }}</dd></div>
          <div><dt>Spesialis</dt><dd>{{ textValue(selected.destination_specialty) }}</dd></div>
          <div><dt>Alasan</dt><dd>{{ textValue(selected.reason) }}</dd></div>
          <div><dt>Ringkasan</dt><dd>{{ textValue(selected.summary) }}</dd></div>
        </dl>
      </template>
      <template v-if="selected && section === 'lab'">
        <p>{{ requested(selected).join(', ') }}</p>
        <template v-if="action">
          <label
            v-for="test in requested(selected)"
            :key="test"
            class="desk-field"
          >
            {{ test }} <input
              v-model.trim="form.results[test]"
              required
            >
          </label>
          <label class="desk-field">Interpretasi <textarea
            v-model="form.interpretation"
            maxlength="2000"
            rows="3"
          /></label>
          <p class="staff-note">
            Periksa nilai dan satuan sebelum menyimpan hasil pemeriksaan.
          </p>
        </template>
        <dl
          v-else
          class="desk-details"
        >
          <div
            v-for="[test, result] in resultRows(selected)"
            :key="test"
          >
            <dt>{{ test }}</dt><dd>{{ textValue(result) }}</dd>
          </div>
          <div v-if="selected.result && typeof selected.result === 'object' && 'interpretation' in selected.result">
            <dt>Interpretasi</dt><dd>{{ textValue(selected.result.interpretation) }}</dd>
          </div>
        </dl>
      </template>
      <template v-if="selected && section === 'cashier'">
        <p
          v-if="invoiceLoading"
          role="status"
        >
          Memuat tagihan…
        </p>
        <template v-if="invoice || billingView === 'history'">
          <ul class="staff-detail-list">
            <li
              v-for="item in items(invoice ?? selected)"
              :key="item.id"
            >
              <strong>{{ textValue(item.description) }}</strong><span>{{ money(item.subtotal ?? item.total) }}</span>
            </li>
          </ul>
          <p><strong>Total {{ money((invoice ?? selected).total) }}</strong></p>
        </template>
        <p
          v-else-if="!invoiceLoading && !error"
          class="staff-note"
        >
          Tagihan dihitung server saat pembayaran dicatat.
        </p>
        <template v-if="action">
          <label class="desk-field">Metode pembayaran
            <select v-model="form.payment_method"><option value="tunai">Tunai</option><option value="transfer">Transfer</option><option value="bpjs">BPJS</option><option value="kartu">Kartu</option></select>
          </label>
          <label class="desk-field">Diskon (Rp) <input
            v-model.number="form.discount"
            type="number"
            min="0"
            step="0.01"
          ></label>
        </template>
      </template>
    </StaffActionPanel>
  </div>
</template>
