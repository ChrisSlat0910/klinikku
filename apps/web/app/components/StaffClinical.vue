<script setup lang="ts">
import type { Visit } from '~/utils/front-desk'
import type { Desk, Entry, Named } from '~/utils/staff-workspaces'
import { relationName, statusLabels, textValue, workspaceError } from '~/utils/staff-workspaces'

type Mode = 'record' | 'detail' | 'vitals' | 'pick-record' | 'prescription' | 'referral' | 'order'
type Diagnosis = { id: number, code: string, name_id: string }
type Drug = Named & { unit: string, stock: number, category?: string | null, generic_name?: string | null, strength?: string | null, dosage_form?: string | null }
type PrescriptionLine = { key: number, drug?: Drug, drug_name: string, dosage: string, frequency: string, duration_days: number, quantity: number, instructions: string }

const props = defineProps<{ desk: Desk, queueLoading?: boolean, queueError?: string, prescriptionOnly?: boolean }>()
const emit = defineEmits<{ refresh: [], prescriptionSaved: [] }>()
const route = useRoute()
const toast = useToast()
const patientId = ref(0)
const visitId = ref(0)
const visit = computed(() => props.desk.visits.value.find(item => item.id === visitId.value))
const record = shallowRef<Entry>()
const mode = ref<Mode>('detail')
const open = ref(false)
const busy = ref(false)
const busySearch = ref(false)
const panelError = ref('')
const searchError = ref('')
const term = ref('')
const lookup = shallowRef<(Diagnosis | Drug)[]>([])
const catalogPage = ref(1)
const catalogLastPage = ref(1)
let catalogTerm = ''
const diagnoses = ref<{ diagnosis: Diagnosis, type: 'primary' | 'secondary' }[]>([])
const prescription = ref<PrescriptionLine[]>([])
const printable = shallowRef<{ prescription: Entry, patient: string, doctor: string, clinic: string }>()
const form = reactive({
  subjective: '', objective: '', assessment: '', plan: '', procedures: '',
  blood_pressure: '', pulse: '', temperature: '', weight: '', height: '', oxygen_saturation: '',
  notes: '', destination_facility: '', destination_specialty: '', urgency: 'routine', reason: '', summary: '',
  tests: '', clinical_notes: ''
})
const list = useStaffList(props.desk, () => patientId.value ? { path: `/rme/patient/${patientId.value}` } : null)
const { rows, page, lastPage, loading, error } = list
const recordQuery = ref('')
const recordSearch = ref('')
const recordPicker = useStaffList(props.desk, () => ({ path: '/rme/prescription-records', query: { search: recordSearch.value } }))
const { rows: choices, page: choicesPage, lastPage: choicesLastPage, loading: choicesLoading, error: choicesError } = recordPicker
const zone = computed(() => props.desk.staff.value?.clinic.timezone ?? 'Asia/Jakarta')
const titles: Record<Mode, string> = {
  'detail': 'Detail rekam medis', 'record': 'Catat pemeriksaan', 'vitals': 'Catat tanda vital',
  'pick-record': 'Pilih pemeriksaan', 'prescription': 'Buat resep', 'referral': 'Buat rujukan', 'order': 'Pesan pemeriksaan lab'
}
const columns = [
  { label: 'Tanggal', value: recordDate },
  { label: 'Dokter', value: (row: Entry) => relationName(row.doctor) },
  { label: 'Asesmen', value: (row: Entry) => textValue(row.assessment) }
]
function recordDate(row: Entry) {
  const value = new Date(textValue(row.created_at))
  return Number.isNaN(value.getTime()) ? '—' : new Intl.DateTimeFormat('id-ID', { timeZone: zone.value, dateStyle: 'medium', timeStyle: 'short' }).format(value)
}
const vitals = [
  { key: 'pulse', label: 'Nadi (x/menit)', min: 0, max: 300, step: 1 },
  { key: 'temperature', label: 'Suhu (°C)', min: 30, max: 45, step: 0.1 },
  { key: 'weight', label: 'Berat badan (kg)', min: 0, max: 500, step: 0.1 },
  { key: 'height', label: 'Tinggi badan (cm)', min: 0, max: 300, step: 0.1 },
  { key: 'oxygen_saturation', label: 'Saturasi oksigen (%)', min: 0, max: 100, step: 1 }
] as const
const soap = [
  { key: 'subjective', label: 'Subjektif' }, { key: 'objective', label: 'Objektif' },
  { key: 'assessment', label: 'Asesmen' }, { key: 'plan', label: 'Rencana' }
] as const
const action = computed(() => {
  if (mode.value === 'record') return 'Simpan pemeriksaan'
  if (mode.value === 'prescription') return 'Kirim resep ke apotek'
  return mode.value === 'detail' || mode.value === 'pick-record' ? undefined : 'Simpan'
})
let searchRequest = 0
let detailRequest = 0
let lineKey = 0

function findRecords() {
  recordSearch.value = recordQuery.value.trim()
  void recordPicker.load(1)
}

function openPrescriptionComposer() {
  recordPicker.reset()
  recordQuery.value = ''
  start('pick-record')
  findRecords()
}

function selectPrescriptionRecord(item: Entry) {
  record.value = item
  start('prescription')
}

defineExpose({ openPrescriptionComposer })

function selectVisit(id: number) {
  visitId.value = id
  if (visit.value?.patient_id) patientId.value = visit.value.patient_id
}

function start(next: Mode) {
  searchRequest++
  busySearch.value = false
  mode.value = next
  panelError.value = ''
  searchError.value = ''
  term.value = ''
  lookup.value = []
  catalogPage.value = 1
  catalogLastPage.value = 1
  diagnoses.value = []
  prescription.value = []
  for (const key of Object.keys(form) as (keyof typeof form)[]) form[key] = key === 'urgency' ? 'routine' : ''
  if (next === 'vitals' && visit.value?.vital_signs) {
    const saved = visit.value.vital_signs
    for (const key of ['blood_pressure', 'notes', ...vitals.map(item => item.key)] as const) {
      form[key] = saved[key] == null ? '' : String(saved[key])
    }
  }
  open.value = true
  if (next === 'prescription') void find()
}

async function openRecord(item: Entry) {
  const current = ++detailRequest
  record.value = undefined
  start('detail')
  busy.value = true
  try {
    const { data } = await props.desk.api<Entry>(`/rme/${item.id}`)
    if (current === detailRequest) record.value = data
  } catch (failure) {
    if (current === detailRequest) panelError.value = workspaceError(failure)
  } finally {
    if (current === detailRequest) busy.value = false
  }
}

async function find(target?: number) {
  const kind = mode.value
  const query = target === undefined ? term.value.trim() : catalogTerm
  const requestedPage = target ?? 1
  if (kind === 'record' && query.length < 2) return
  const current = ++searchRequest
  busySearch.value = true
  searchError.value = ''
  try {
    const result = kind === 'record'
      ? await props.desk.api<Diagnosis[]>('/icd10/search', { query: { q: query } })
      : await props.desk.api<Drug[]>('/rme/prescription-drugs', { query: { search: query, page: requestedPage } })
    if (current === searchRequest) {
      lookup.value = result.data
      if (kind === 'prescription') {
        catalogTerm = query
        catalogPage.value = requestedPage
        catalogLastPage.value = result.meta?.last_page ?? 1
      }
      if (!result.data.length) searchError.value = query ? 'Tidak ada hasil untuk kata kunci ini.' : 'Katalog obat klinik masih kosong.'
    }
  } catch (failure) {
    if (current === searchRequest) searchError.value = workspaceError(failure)
  } finally {
    if (current === searchRequest) busySearch.value = false
  }
}

function add(item: Diagnosis | Drug) {
  if ('code' in item && !diagnoses.value.some(entry => entry.diagnosis.id === item.id)) {
    diagnoses.value.push({ diagnosis: item, type: diagnoses.value.length ? 'secondary' : 'primary' })
  }
  if ('unit' in item) addPrescriptionLine(item)
}

function addPrescriptionLine(drug?: Drug) {
  if (prescription.value.length >= 25 || (drug && prescription.value.some(entry => entry.drug?.id === drug.id))) return
  prescription.value.push({ key: ++lineKey, drug, drug_name: '', dosage: '', frequency: '', duration_days: 1, quantity: 1, instructions: '' })
}

function drugLabel(drug: Drug) {
  return [drug.name, drug.strength, drug.dosage_form].filter(Boolean).join(' · ')
}

function removeDiagnosis(id: number) {
  diagnoses.value = diagnoses.value.filter(entry => entry.diagnosis.id !== id)
  const first = diagnoses.value[0]
  if (first && !diagnoses.value.some(entry => entry.type === 'primary')) first.type = 'primary'
}

function setPrimary(id: number) {
  for (const entry of diagnoses.value) entry.type = entry.diagnosis.id === id ? 'primary' : 'secondary'
}

function details(value: unknown) {
  return Array.isArray(value) ? value as Entry[] : []
}

async function printPrescription(item: Entry) {
  if (!record.value) return
  printable.value = {
    prescription: item,
    patient: relationName(record.value.patient),
    doctor: relationName(item.doctor ?? record.value.doctor),
    clinic: props.desk.staff.value?.clinic.name ?? 'Klinikku'
  }
  await nextTick()
  window.print()
}

useEventListener('afterprint', () => {
  printable.value = undefined
})

async function save() {
  const context = record.value
  const selectedVisit = visit.value
  if (busy.value || !action.value) return
  panelError.value = ''
  if (mode.value === 'record' && !diagnoses.value.length) {
    panelError.value = 'Tambahkan setidaknya satu diagnosis ICD-10 sebelum menyimpan pemeriksaan.'
    return
  }
  if (mode.value === 'prescription' && !prescription.value.length) {
    panelError.value = 'Tambahkan setidaknya satu obat sebelum mengirim resep.'
    return
  }
  busy.value = true
  try {
    if (mode.value === 'vitals' && selectedVisit && ['called', 'in_progress'].includes(selectedVisit.status)) {
      const measurements = Object.fromEntries(vitals.filter(item => form[item.key] !== '').map(item => [item.key, Number(form[item.key])]))
      if (!Object.keys(measurements).length && !form.blood_pressure.trim() && !form.notes.trim()) {
        panelError.value = 'Isi setidaknya satu hasil pengukuran atau catatan.'
        return
      }
      await props.desk.api(`/queue/${selectedVisit.id}/vital-signs`, { method: 'POST', body: {
        ...measurements, blood_pressure: form.blood_pressure || null, notes: form.notes || null
      } })
      emit('refresh')
    } else if (mode.value === 'record' && selectedVisit?.patient_id) {
      const { data } = await props.desk.api<Entry>('/rme', { method: 'POST', body: {
        queue_item_id: selectedVisit.id, patient_id: selectedVisit.patient_id,
        subjective: form.subjective, objective: form.objective, assessment: form.assessment, plan: form.plan,
        diagnoses: diagnoses.value.map(entry => ({ diagnosis_id: entry.diagnosis.id, type: entry.type })),
        tindakan: form.procedures.split('\n').map(name => name.trim()).filter(Boolean).map(name => ({ name }))
      } })
      await list.load(1)
      toast.add({ title: 'Rekam medis tersimpan.', color: 'success' })
      await openRecord(data)
      return
    } else if (mode.value === 'prescription' && context) {
      const items = prescription.value.map(({ drug, drug_name, dosage, frequency, duration_days, quantity, instructions }) => ({
        ...(drug ? { drug_id: drug.id } : { drug_name: drug_name.trim() }),
        dosage, frequency, duration_days, quantity, instructions
      }))
      await props.desk.api(`/rme/${context.id}/prescriptions`, { method: 'POST', body: { items, notes: form.notes || null } })
      toast.add({ title: 'Resep dikirim ke apotek.', color: 'success' })
      emit('prescriptionSaved')
      await openRecord(context)
      return
    } else if (mode.value === 'referral' && context) {
      await props.desk.api('/referral', { method: 'POST', body: {
        medical_record_id: context.id, patient_id: context.patient_id,
        destination_facility: form.destination_facility, destination_specialty: form.destination_specialty,
        urgency: form.urgency, reason: form.reason, summary: form.summary || null
      } })
    } else if (mode.value === 'order' && context) {
      const tests = [...new Set(form.tests.split('\n').map(value => value.trim()).filter(Boolean))]
      if (!tests.length) {
        panelError.value = 'Tambahkan setidaknya satu nama pemeriksaan.'
        return
      }
      await props.desk.api('/lab/orders', { method: 'POST', body: {
        medical_record_id: context.id, patient_id: context.patient_id, tests_requested: tests, clinical_notes: form.clinical_notes || null
      } })
    } else {
      panelError.value = 'Pilih kunjungan atau rekam medis terlebih dahulu.'
      return
    }
    toast.add({ title: 'Data tersimpan.', color: 'success' })
    if (context && mode.value !== 'vitals') await openRecord(context)
    else open.value = false
  } catch (failure) {
    panelError.value = workspaceError(failure)
  } finally {
    busy.value = false
  }
}

function visitOption(item: Visit) {
  return `${item.queue_number} · ${item.patient_name}`
}
watch(() => [route.query.visit, route.query.patient, props.desk.visits.value] as const, ([requestedVisit, requestedPatient]) => {
  const selectedVisit = props.desk.visits.value.find(item => String(item.id) === requestedVisit)
  if (selectedVisit) selectVisit(selectedVisit.id)
  else if (typeof requestedPatient === 'string' && /^\d+$/.test(requestedPatient)) patientId.value = Number(requestedPatient)
}, { immediate: true })
onMounted(() => {
  let openedVisit: number | undefined
  watch(() => [route.query.action, route.query.visit, visit.value] as const, ([action, requestedVisit, current]) => {
    if (action !== 'record' || !current?.patient_id || String(current.id) !== requestedVisit
      || current.id === openedVisit || !props.desk.can('rme.create')) return
    openedVisit = current.id
    start('record')
  }, { immediate: true })
})
watch(patientId, () => {
  list.reset()
  if (patientId.value) void list.load(1)
}, { immediate: true })
</script>

<template>
  <template v-if="!prescriptionOnly">
    <header class="desk-heading">
      <h1>Rekam medis</h1>
    </header>
    <p
      v-if="queueError"
      class="desk-error"
      role="alert"
    >
      {{ queueError }}
    </p>
    <div class="staff-card">
      <div class="staff-action-row">
        <label
          v-if="desk.can('queue.view')"
          class="desk-field staff-form-narrow"
        >
          Kunjungan hari ini
          <select
            :value="visitId"
            @change="selectVisit(Number(($event.target as HTMLSelectElement).value))"
          >
            <option :value="0">{{ queueLoading ? 'Memuat kunjungan…' : 'Pilih kunjungan' }}</option>
            <option
              v-for="item in desk.visits.value"
              :key="item.id"
              :value="item.id"
            >{{ visitOption(item) }}</option>
          </select>
        </label>
        <button
          v-if="visit && ['called', 'in_progress'].includes(visit.status) && desk.can('queue.register')"
          type="button"
          class="desk-button secondary"
          @click="start('vitals')"
        >
          Catat tanda vital
        </button>
        <button
          v-if="desk.can('rme.create')"
          :disabled="!visit?.patient_id"
          type="button"
          class="desk-button primary"
          @click="start('record')"
        >
          Catat pemeriksaan
        </button>
      </div>
      <p
        v-if="desk.can('rme.create') && !visit?.patient_id"
        class="staff-note"
      >
        {{ visit ? 'Tautkan profil pasien sebelum mencatat pemeriksaan.' : 'Pilih kunjungan untuk membuka formulir pemeriksaan.' }}
      </p>
      <form
        class="staff-inline-form"
        @submit.prevent="list.load(1)"
      >
        <label class="desk-inline-field">ID pasien
          <input
            v-model.lazy.number="patientId"
            type="number"
            min="1"
            required
            @input="visitId = 0"
          >
        </label>
        <button
          type="submit"
          class="desk-button secondary"
          :disabled="loading"
        >
          Lihat riwayat
        </button>
      </form>
    </div>
    <StaffDataTable
      v-if="patientId"
      :rows="rows"
      :columns="columns"
      :loading="loading"
      :error="error"
      :page="page"
      :last-page="lastPage"
      :compact-row="row => ({ title: recordDate(row), description: relationName(row.doctor), preview: textValue(row.assessment), icon: 'i-lucide-clipboard-plus' })"
      action-label="Buka rekam medis"
      @select="openRecord"
      @page="list.load"
      @refresh="list.load()"
    />
  </template>
  <StaffActionPanel
    v-model:open="open"
    :title="titles[mode]"
    :subtitle="mode === 'record' || mode === 'vitals' ? visit?.patient_name : mode === 'prescription' && record ? relationName(record.patient) : undefined"
    :error="panelError"
    :action="action"
    :busy="busy"
    @submit="save"
  >
    <template v-if="mode === 'pick-record'">
      <label class="desk-field">Cari pasien
        <span class="desk-lookup">
          <input
            v-model="recordQuery"
            type="search"
            maxlength="100"
            @keydown.enter.prevent="findRecords"
          >
          <button
            type="button"
            class="desk-button secondary"
            @click="findRecords"
          >Cari</button>
        </span>
      </label>
      <StaffDataTable
        :rows="choices"
        :columns="[{ label: 'Pasien', value: row => relationName(row.patient) }, columns[0]!]"
        :loading="choicesLoading"
        :error="choicesError"
        :page="choicesPage"
        :last-page="choicesLastPage"
        :compact-row="row => ({ title: relationName(row.patient), description: recordDate(row), icon: 'i-lucide-clipboard-plus' })"
        empty="Belum ada pemeriksaan tersimpan yang cocok."
        action-label="Pilih pemeriksaan"
        @select="selectPrescriptionRecord"
        @page="recordPicker.load"
        @refresh="recordPicker.load()"
      />
    </template>
    <template v-if="mode === 'detail'">
      <p
        v-if="busy"
        role="status"
      >
        Memuat rekam medis…
      </p>
      <template v-if="record">
        <strong>{{ relationName(record.patient) }}</strong>
        <dl class="desk-details staff-record-details">
          <div
            v-for="item in soap"
            :key="item.key"
          >
            <dt>{{ item.label }}</dt><dd>{{ textValue(record[item.key]) }}</dd>
          </div>
        </dl>
        <ul class="staff-detail-list">
          <li
            v-for="item in details(record.diagnoses)"
            :key="item.id"
          >
            {{ textValue(item.code) }} · {{ textValue(item.name_id) }}
          </li>
        </ul>
        <ul class="staff-detail-list">
          <li
            v-for="item in details(record.prescriptions)"
            :key="item.id"
          >
            <strong>Resep #{{ item.id }}</strong>
            <span>{{ details(item.items).map(drug => textValue(drug.drug_name)).join(', ') }}</span>
            <small>{{ statusLabels[textValue(item.status)] ?? textValue(item.status) }}</small>
            <button
              v-if="(desk.can('prescription.create') || desk.can('prescription.view')) && (desk.demo || item.clinic_id === desk.staff.value?.clinic.id)"
              type="button"
              class="desk-text-button"
              @click="printPrescription(item)"
            >
              <UIcon name="i-lucide-printer" /> Cetak resep
            </button>
          </li>
          <li v-if="record.referral && typeof record.referral === 'object' && 'destination_facility' in record.referral">
            <strong>Rujukan</strong><span>{{ textValue(record.referral.destination_facility) }}</span>
          </li>
        </ul>
        <div class="staff-action-row">
          <button
            v-if="desk.can('prescription.create')"
            type="button"
            class="desk-button primary"
            @click="start('prescription')"
          >
            Buat resep
          </button>
          <button
            v-if="desk.can('referral.create') && !record.referral"
            type="button"
            class="desk-button secondary"
            @click="start('referral')"
          >
            Buat rujukan
          </button>
          <button
            v-if="desk.can('lab.create') && desk.staff.value?.clinic.feature_flags.lab"
            type="button"
            class="desk-button secondary"
            @click="start('order')"
          >
            Pesan lab
          </button>
        </div>
      </template>
    </template>
    <template v-if="mode === 'vitals'">
      <label class="desk-field">Tekanan darah <input
        v-model.trim="form.blood_pressure"
        placeholder="120/80"
        maxlength="20"
      ></label>
      <label
        v-for="item in vitals"
        :key="item.key"
        class="desk-field"
      >
        {{ item.label }} <input
          v-model="form[item.key]"
          type="number"
          :min="item.min"
          :max="item.max"
          :step="item.step"
        >
      </label>
      <label class="desk-field">Catatan <textarea
        v-model="form.notes"
        maxlength="500"
        rows="3"
      /></label>
    </template>
    <template v-if="mode === 'record'">
      <label
        v-for="item in soap"
        :key="item.key"
        class="desk-field"
      >
        {{ item.label }} <textarea
          v-model.trim="form[item.key]"
          required
          maxlength="2000"
          rows="3"
        />
      </label>
      <label class="desk-field">Tindakan, satu per baris <textarea
        v-model="form.procedures"
        rows="3"
      /></label>
    </template>
    <template v-if="mode === 'record' || mode === 'prescription'">
      <p
        v-if="mode === 'record' && !diagnoses.length"
        class="staff-note"
      >
        Pilih minimal satu diagnosis ICD-10 agar pemeriksaan dapat disimpan.
      </p>
      <label class="desk-field">
        {{ mode === 'record' ? 'Cari ICD-10' : 'Cari di katalog obat' }}
        <span class="desk-lookup">
          <input
            v-model="term"
            type="search"
            maxlength="100"
            :placeholder="mode === 'prescription' ? 'Nama, kategori, bentuk, atau kode KFA' : undefined"
            @keydown.enter.prevent="find()"
          >
          <button
            type="button"
            class="desk-button secondary"
            :disabled="busySearch || (mode === 'record' && term.trim().length < 2)"
            @click="find()"
          >Cari</button>
        </span>
      </label>
      <p
        v-if="searchError"
        class="staff-note"
        role="status"
      >
        {{ searchError }}
      </p>
      <div
        v-if="lookup.length"
        :class="['desk-results', { 'staff-catalog-results': mode === 'prescription' }]"
        :aria-busy="busySearch"
      >
        <button
          v-for="item in lookup"
          :key="item.id"
          type="button"
          :disabled="'unit' in item && (prescription.length >= 25 || prescription.some(line => line.drug?.id === item.id))"
          @click="add(item)"
        >
          <template v-if="'code' in item">
            {{ item.code }} · {{ item.name_id }}
          </template>
          <template v-else>
            <span>
              <strong>{{ drugLabel(item) }}</strong>
              <small>{{ [item.category || 'Tanpa kategori', item.generic_name].filter(Boolean).join(' · ') }}</small>
            </span>
            <small>Stok {{ item.stock }} {{ item.unit }}</small>
          </template>
        </button>
      </div>
      <div
        v-if="mode === 'prescription' && catalogLastPage > 1"
        class="staff-action-row"
      >
        <button
          type="button"
          class="desk-button secondary"
          :disabled="busySearch || catalogPage === 1"
          @click="find(catalogPage - 1)"
        >
          Sebelumnya
        </button>
        <span class="staff-note">Halaman {{ catalogPage }} dari {{ catalogLastPage }}</span>
        <button
          type="button"
          class="desk-button secondary"
          :disabled="busySearch || catalogPage === catalogLastPage"
          @click="find(catalogPage + 1)"
        >
          Berikutnya
        </button>
      </div>
    </template>
    <ul
      v-if="mode === 'record'"
      class="staff-detail-list"
    >
      <li
        v-for="item in diagnoses"
        :key="item.diagnosis.id"
      >
        <strong>{{ item.diagnosis.code }} · {{ item.diagnosis.name_id }}</strong>
        <button
          v-if="item.type !== 'primary'"
          type="button"
          class="desk-text-button"
          @click="setPrimary(item.diagnosis.id)"
        >
          Jadikan primer
        </button>
        <span v-else>Primer</span>
        <button
          type="button"
          class="desk-text-button"
          @click="removeDiagnosis(item.diagnosis.id)"
        >
          Hapus diagnosis
        </button>
      </li>
    </ul>
    <template v-if="mode === 'prescription'">
      <div class="staff-action-row">
        <button
          type="button"
          class="desk-button secondary"
          :disabled="prescription.length >= 25"
          @click="addPrescriptionLine()"
        >
          <UIcon name="i-lucide-plus" /> Tambah obat manual
        </button>
      </div>
      <fieldset
        v-for="item in prescription"
        :key="item.key"
        class="staff-prescription-line"
      >
        <legend>{{ item.drug ? drugLabel(item.drug) : 'Obat manual' }}</legend>
        <template v-if="!item.drug">
          <label class="desk-field">Nama, kekuatan, dan bentuk obat <input
            v-model.trim="item.drug_name"
            required
            maxlength="255"
          ></label>
          <p class="staff-note">
            Penyerahan item manual tidak mengurangi stok katalog.
          </p>
        </template>
        <label class="desk-field">Dosis <input
          v-model.trim="item.dosage"
          required
          maxlength="255"
        ></label>
        <label class="desk-field">Frekuensi <input
          v-model.trim="item.frequency"
          required
          maxlength="255"
        ></label>
        <label class="desk-field">Durasi (hari) <input
          v-model.number="item.duration_days"
          type="number"
          min="1"
          max="365"
          required
        ></label>
        <label class="desk-field">{{ item.drug ? `Jumlah (${item.drug.unit})` : 'Jumlah' }} <input
          v-model.number="item.quantity"
          type="number"
          min="1"
          max="10000"
          required
        ></label>
        <label class="desk-field">Instruksi <input
          v-model.trim="item.instructions"
          maxlength="2000"
        ></label>
        <button
          type="button"
          class="desk-text-button"
          @click="prescription = prescription.filter(line => line.key !== item.key)"
        >
          Keluarkan obat
        </button>
      </fieldset>
      <label class="desk-field">Catatan resep <textarea
        v-model="form.notes"
        rows="3"
        maxlength="2000"
      /></label>
    </template>
    <template v-if="mode === 'referral'">
      <label class="desk-field">Fasilitas tujuan <input
        v-model.trim="form.destination_facility"
        required
        maxlength="255"
      ></label>
      <label class="desk-field">Spesialisasi tujuan <input
        v-model.trim="form.destination_specialty"
        required
        maxlength="255"
      ></label>
      <label class="desk-field">Urgensi
        <select v-model="form.urgency"><option value="routine">Rutin</option><option value="urgent">Mendesak</option><option value="emergency">Darurat</option></select>
      </label>
      <label class="desk-field">Alasan <textarea
        v-model.trim="form.reason"
        required
        maxlength="2000"
        rows="3"
      /></label>
      <label class="desk-field">Ringkasan <textarea
        v-model.trim="form.summary"
        maxlength="2000"
        rows="3"
      /></label>
    </template>
    <template v-if="mode === 'order'">
      <label class="desk-field">Nama pemeriksaan, satu per baris <textarea
        v-model.trim="form.tests"
        required
        rows="4"
      /></label>
      <label class="desk-field">Catatan klinis <textarea
        v-model.trim="form.clinical_notes"
        maxlength="1000"
        rows="3"
      /></label>
    </template>
  </StaffActionPanel>
  <Teleport
    v-if="printable"
    to="body"
  >
    <section class="prescription-print">
      <header>
        <h1>{{ printable.clinic }}</h1>
        <h2>Resep #{{ printable.prescription.id }}</h2>
      </header>
      <dl>
        <div><dt>Pasien</dt><dd>{{ printable.patient }}</dd></div>
        <div><dt>Dokter</dt><dd>{{ printable.doctor }}</dd></div>
      </dl>
      <ol>
        <li
          v-for="drug in details(printable.prescription.items)"
          :key="drug.id"
        >
          <strong>{{ textValue(drug.drug_name) }}</strong>
          <p>{{ [drug.dosage, drug.frequency, drug.duration_days ? `${drug.duration_days} hari` : '', drug.quantity ? `Jumlah ${drug.quantity}` : ''].filter(Boolean).join(' · ') }}</p>
          <p v-if="drug.instructions">
            {{ textValue(drug.instructions) }}
          </p>
        </li>
      </ol>
      <p v-if="printable.prescription.notes">
        Catatan dokter {{ textValue(printable.prescription.notes) }}
      </p>
      <p>Tunjukkan nomor resep ini kepada petugas apotek.</p>
    </section>
  </Teleport>
</template>
