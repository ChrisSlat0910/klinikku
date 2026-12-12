<script setup lang="ts">
import type { SupportPageMeta, SupportTicketDetail, SupportTicketRow } from '~/composables/useSupportApi'

const props = defineProps<{ reporter: 'clinic' | 'patient' }>()
const { api, token, busy, error, run } = useSupportApi()
const identity = ref('')
const clinic = ref<number>()
const password = ref('')
const title = ref('')
const message = ref('')
const reply = ref('')
const rows = ref<SupportTicketRow[]>([])
const meta = ref<SupportPageMeta | null>(null)
const selected = ref<SupportTicketDetail | null>(null)
const prefix = '/support/tickets'

async function load(page = 1) {
  const response = await api<SupportTicketRow[]>(prefix, { query: { page } })
  rows.value = response.data
  meta.value = response.meta
}

async function show(id: number, page = 1) {
  const { data } = await api<SupportTicketDetail>(`${prefix}/${id}`, { query: { message_page: page } })
  if (selected.value?.id !== data.id) reply.value = ''
  selected.value = data
}

function signIn() {
  return run(async () => {
    const pass = password.value
    password.value = ''
    const patient = props.reporter === 'patient'
    const { data } = await api<{ token: string }>(patient ? '/auth/patient/login' : '/auth/login', {
      method: 'POST',
      body: patient ? { nik: identity.value, password: pass, clinic_id: clinic.value || undefined } : { email: identity.value, password: pass }
    })
    token.value = data.token
    await load()
  })
}

function signOut() {
  return run(async () => {
    await api('/support/logout', { method: 'POST' })
    token.value = ''
  })
}

function submitTicket() {
  return run(async () => {
    const { data } = await api<SupportTicketDetail>(prefix, { method: 'POST', body: { title: title.value, message: message.value } })
    title.value = ''
    message.value = ''
    reply.value = ''
    selected.value = data
    await load()
  })
}

function sendReply(id: number) {
  return run(async () => {
    await api(`${prefix}/${id}/messages`, { method: 'POST', body: { message: reply.value } })
    reply.value = ''
    await show(id)
    await load(meta.value?.current_page)
  })
}

watch(token, (value) => {
  if (value) return
  selected.value = null
  rows.value = []
  meta.value = null
  title.value = ''
  message.value = ''
  reply.value = ''
})
</script>

<template>
  <p
    v-if="error"
    class="desk-error"
    role="alert"
  >
    {{ error }}
  </p>
  <template v-if="!token">
    <nav
      class="staff-action-row"
      aria-label="Jenis akun bantuan"
    >
      <NuxtLink
        to="/bantuan?sebagai=klinik"
        class="desk-button secondary"
        :aria-current="reporter === 'clinic' ? 'page' : undefined"
      >Klinik</NuxtLink>
      <NuxtLink
        to="/bantuan?sebagai=pasien"
        class="desk-button secondary"
        :aria-current="reporter === 'patient' ? 'page' : undefined"
      >Pasien</NuxtLink>
    </nav>
    <form
      class="desk-form staff-card"
      @submit.prevent="signIn"
    >
      <h2>{{ reporter === 'patient' ? 'Masuk sebagai pasien' : 'Masuk sebagai staf klinik' }}</h2>
      <label v-if="reporter === 'patient'">NIK<input
        v-model="identity"
        inputmode="numeric"
        autocomplete="username"
        pattern="[0-9]{16}"
        maxlength="16"
        required
      ></label>
      <label v-else>Email<input
        v-model="identity"
        type="email"
        autocomplete="username"
        required
      ></label>
      <label v-if="reporter === 'patient'">ID klinik (jika akun terdaftar di beberapa klinik)<input
        v-model.number="clinic"
        type="number"
        min="1"
      ></label>
      <label>Kata sandi<input
        v-model="password"
        type="password"
        autocomplete="current-password"
        required
      ></label>
      <button
        class="desk-button primary"
        :disabled="busy"
      >
        Masuk
      </button>
    </form>
  </template>
  <template v-else>
    <div class="support-heading">
      <p>{{ reporter === 'patient' ? 'Akun pasien' : 'Akun staf klinik' }}</p>
      <button
        type="button"
        class="desk-text-button"
        :disabled="busy"
        @click="signOut"
      >
        Keluar
      </button>
    </div>
    <form
      class="desk-form staff-card"
      @submit.prevent="submitTicket"
    >
      <h2>Buat tiket</h2>
      <p
        id="support-content-note"
        class="staff-note"
      >
        Ceritakan kendalanya tanpa menyertakan rekam medis, kata sandi, atau data pasien.
      </p>
      <label>Judul<input
        v-model.trim="title"
        maxlength="160"
        required
      ></label>
      <label>Kendala<textarea
        v-model.trim="message"
        rows="4"
        maxlength="4000"
        aria-describedby="support-content-note"
        required
      /></label>
      <button
        class="desk-button primary"
        :disabled="busy"
      >
        Kirim tiket
      </button>
    </form>
    <section
      class="staff-card"
      aria-label="Tiket saya"
    >
      <div class="support-heading">
        <h2>Tiket saya</h2>
        <button
          type="button"
          class="desk-text-button"
          :disabled="busy"
          @click="run(async () => { await load(meta?.current_page); if (selected) await show(selected.id) })"
        >
          Muat ulang
        </button>
      </div>
      <p
        v-if="!rows.length"
        class="staff-note"
      >
        {{ busy ? 'Memuat tiket…' : 'Belum ada tiket.' }}
      </p>
      <ul
        v-else
        class="support-rows"
      >
        <li
          v-for="row in rows"
          :key="row.id"
        >
          <button
            type="button"
            class="support-row"
            :aria-pressed="selected?.id === row.id"
            :disabled="busy"
            @click="run(() => show(row.id))"
          >
            <span>#{{ row.id }} {{ row.title }}</span>
            <small>{{ supportStatuses[row.status] }}</small>
          </button>
        </li>
      </ul>
      <SupportPagination
        :meta="meta"
        :busy="busy"
        label="Halaman tiket saya"
        @page="run(() => load($event))"
      />
    </section>
    <Transition name="support-reveal">
      <div
        v-if="selected"
        :key="selected.id"
      >
        <SupportThread
          :ticket="selected"
          :busy="busy"
          @page="run(() => show(selected!.id, $event))"
        />
        <form
          v-if="selected.status !== 'resolved'"
          class="desk-form staff-card"
          @submit.prevent="sendReply(selected.id)"
        >
          <label>Balasan<textarea
            v-model.trim="reply"
            rows="3"
            maxlength="4000"
            required
          /></label>
          <button
            class="desk-button primary"
            :disabled="busy"
          >
            Kirim balasan
          </button>
        </form>
      </div>
    </Transition>
  </template>
</template>
