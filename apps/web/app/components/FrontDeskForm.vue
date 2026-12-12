<script setup lang="ts">
import type { Doctor, Patient } from '~/utils/front-desk'

const props = defineProps<{
  mode: 'visit' | 'appointment' | 'patient'
  doctors: Doctor[]
  date: string
  initialPatient: Patient | null
  searchPatients: (term: string) => Promise<{ data: Patient[] }>
  getSlots: (date: string, doctorId: number) => Promise<{ time: string, datetime: string, available: boolean }[]>
}>()

const emit = defineEmits<{
  submit: [value: { patient: Patient | null, identity: { name: string, phone: string, nik: string }, doctorId: number, complaint: string, datetime: string }]
}>()
const patient = ref(props.initialPatient)
const lookup = ref('')
const results = ref<Patient[] | null>(null)
const enteringPatient = ref(props.mode === 'patient')
const identity = reactive({ name: '', phone: '', nik: '' })
const doctorId = ref(0)
const complaint = ref('')
const datetime = ref('')
const date = ref(props.date)
const available = ref<{ time: string, datetime: string }[]>([])
const loadingLookup = ref(false)
const loadingSlots = ref(false)
const error = ref('')

watch(() => props.initialPatient, (saved) => {
  if (saved) patient.value = saved
})

async function lookupPatient() {
  const term = lookup.value.trim()
  if (!term || loadingLookup.value) return
  loadingLookup.value = true
  error.value = ''
  results.value = null
  try {
    results.value = (await props.searchPatients(term)).data
  } catch {
    error.value = 'Pencarian pasien gagal. Coba lagi.'
  } finally {
    loadingLookup.value = false
  }
}

watch([doctorId, date], async ([doctor, day], _, onCleanup) => {
  datetime.value = ''
  available.value = []
  if (props.mode !== 'appointment' || !doctor || !day) return
  let current = true
  onCleanup(() => {
    current = false
  })
  loadingSlots.value = true
  error.value = ''
  try {
    const slots = await props.getSlots(day, doctor)
    if (current) available.value = slots.filter(slot => slot.available)
  } catch {
    if (current) error.value = 'Slot belum bisa dimuat. Pilih ulang dokter atau tanggal.'
  } finally {
    if (current) loadingSlots.value = false
  }
})

function submit() {
  if (!patient.value && !enteringPatient.value) {
    error.value = 'Pilih pasien dari hasil pencarian atau buat profil pasien baru.'
    return
  }
  if (!patient.value && (!identity.name.trim() || !identity.phone.trim())) {
    error.value = 'Lengkapi nama dan nomor telepon pasien.'
    return
  }
  error.value = ''
  emit('submit', {
    patient: patient.value,
    identity: { name: identity.name.trim(), phone: identity.phone.trim(), nik: identity.nik.trim() },
    doctorId: doctorId.value,
    complaint: complaint.value.trim(),
    datetime: datetime.value
  })
}
</script>

<template>
  <form
    id="front-desk-form"
    class="desk-form"
    @submit.prevent="submit"
  >
    <template v-if="mode !== 'patient'">
      <label
        v-if="!patient && !enteringPatient"
        class="desk-field"
      >
        <span>Pasien</span>
        <span class="desk-lookup">
          <input
            v-model="lookup"
            placeholder="Nama, NIK, atau nomor telepon"
            @keydown.enter.prevent="lookupPatient"
          >
          <button
            class="desk-button secondary"
            type="button"
            :disabled="!lookup.trim() || loadingLookup"
            @click="lookupPatient"
          >
            {{ loadingLookup ? 'Mencari…' : 'Cari' }}
          </button>
        </span>
      </label>
      <div
        v-if="patient"
        class="desk-patient-choice"
      >
        <span><strong>{{ patient.name }}</strong><small>{{ patient.phone }}</small></span>
        <button
          class="desk-text-button"
          type="button"
          @click="patient = null; results = null; enteringPatient = false"
        >
          Ganti pasien
        </button>
      </div>
      <div
        v-else-if="!enteringPatient && results !== null"
        class="desk-results"
      >
        <button
          v-for="result in results"
          :key="result.id"
          type="button"
          @click="patient = result"
        >
          <span><strong>{{ result.name }}</strong><small>{{ result.phone }}</small></span>
          <UIcon name="i-lucide-chevron-right" />
        </button>
        <p v-if="!results.length">
          Pasien tidak ditemukan.
        </p>
      </div>
      <button
        v-if="!patient"
        class="desk-text-button"
        type="button"
        @click="enteringPatient = !enteringPatient; results = null"
      >
        {{ enteringPatient ? 'Cari pasien yang sudah terdaftar' : '+ Buat profil pasien baru' }}
      </button>
    </template>

    <template v-if="!patient && enteringPatient">
      <label class="desk-field">Nama lengkap <input
        v-model="identity.name"
        required
        maxlength="255"
        autocomplete="off"
      ></label>
      <label class="desk-field">Nomor telepon <input
        v-model="identity.phone"
        required
        type="tel"
        maxlength="20"
        autocomplete="off"
      ></label>
      <label class="desk-field">NIK <span class="field-hint">Opsional</span><input
        v-model="identity.nik"
        inputmode="numeric"
        pattern="[0-9]{16}"
        maxlength="16"
        autocomplete="off"
      ></label>
    </template>

    <template v-if="mode !== 'patient'">
      <label class="desk-field">
        Dokter
        <select
          v-model.number="doctorId"
          required
        >
          <option
            :value="0"
            disabled
          >Pilih dokter</option>
          <option
            v-for="doctor in doctors"
            :key="doctor.id"
            :value="doctor.id"
          >
            {{ doctor.name }}{{ doctor.position ? ` · ${doctor.position}` : '' }}
          </option>
        </select>
      </label>
      <template v-if="mode === 'appointment'">
        <label class="desk-field">Tanggal <input
          v-model="date"
          type="date"
          :min="props.date"
          required
        ></label>
        <label class="desk-field">
          Jam kunjungan
          <select
            v-model="datetime"
            required
            :disabled="loadingSlots || !available.length"
          >
            <option
              value=""
              disabled
            >{{ loadingSlots ? 'Memuat jam tersedia…' : available.length ? 'Pilih jam' : 'Tidak ada jam tersedia' }}</option>
            <option
              v-for="slot in available"
              :key="slot.datetime"
              :value="slot.datetime"
            >{{ slot.time }}</option>
          </select>
        </label>
      </template>
      <label class="desk-field">
        {{ mode === 'visit' ? 'Keluhan singkat' : 'Catatan kunjungan' }}
        <textarea
          v-model="complaint"
          :required="mode === 'visit'"
          maxlength="500"
          rows="3"
        />
      </label>
    </template>
    <p
      v-if="error"
      class="desk-error"
      role="alert"
    >
      {{ error }}
    </p>
  </form>
</template>
