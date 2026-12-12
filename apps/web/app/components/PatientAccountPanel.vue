<script setup lang="ts">
import type { Patient } from '~/utils/front-desk'
import type { Desk } from '~/utils/staff-workspaces'
import { workspaceError } from '~/utils/staff-workspaces'

const props = defineProps<{ desk: Desk, patient: Patient | null }>()
const open = defineModel<boolean>('open', { required: true })
const verified = ref(false)
const busy = ref(false)
const error = ref('')
const code = ref<{ claim_token: string, expires_at: string }>()
const time = computed(() => code.value && new Intl.DateTimeFormat('id-ID', {
  timeZone: props.desk.staff.value?.clinic.timezone ?? 'Asia/Jakarta',
  hour: '2-digit',
  minute: '2-digit',
  timeZoneName: 'short'
}).format(new Date(code.value.expires_at)))
const canIssue = computed(() => !!props.patient?.nik && /^\d{16}$/.test(props.patient.nik))

watch(open, (shown) => {
  if (!shown) {
    code.value = undefined
    verified.value = false
    error.value = ''
  }
})

async function issue() {
  if (!props.patient || !canIssue.value || !verified.value || busy.value || code.value) return
  busy.value = true
  error.value = ''
  try {
    const result = await props.desk.api<{ claim_token: string, expires_at: string }>(`/patients/${props.patient.id}/account-claims`, {
      method: 'POST', body: { identity_verified: true }
    })
    code.value = result.data
  } catch (failure) {
    error.value = workspaceError(failure)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <StaffActionPanel
    v-model:open="open"
    title="Aktivasi akun pasien"
    :subtitle="patient?.name"
    :busy="busy"
    :error="error"
    :action="canIssue && verified && !code ? 'Terbitkan kode' : undefined"
    @submit="issue"
  >
    <template v-if="code">
      <label class="desk-field">Kode aktivasi sekali pakai
        <textarea
          :value="code.claim_token"
          readonly
          rows="3"
          spellcheck="false"
        />
      </label>
      <p class="staff-note">
        Berlaku hingga {{ time }}. Berikan kode langsung kepada pasien yang sudah diverifikasi.
      </p>
    </template>
    <label
      v-else-if="canIssue"
      class="staff-inline-form"
    >
      <input
        v-model="verified"
        type="checkbox"
        required
      > Identitas pasien sudah diverifikasi.
    </label>
    <p
      v-else
      class="staff-note"
    >
      Profil pasien harus memiliki NIK 16 digit sebelum kode dapat diterbitkan.
    </p>
  </StaffActionPanel>
</template>
