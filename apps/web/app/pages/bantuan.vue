<script setup lang="ts">
import type { PlatformTicket } from '~/utils/platform-preview'

const store = usePlatformPreview()
const route = useRoute()
const demo = !useRuntimeConfig().public.apiBaseUrl
const reporter = computed<PlatformTicket['reporter']>(() => route.query.sebagai === 'pasien' ? 'patient' : 'clinic')
const title = ref('')
const description = ref('')
const clinic = ref('Klinik Pratama Melati')
const follow = ref('')
const selected = ref('')
const reply = ref('')
const ticket = computed(() => selected.value ? store.data.value.tickets.find(item => item.reporter === reporter.value && item.id === selected.value) : undefined)
const author = computed(() => reporter.value === 'patient' ? 'Pelapor pasien' : 'Pelapor klinik')
const missing = computed(() => !!selected.value && !ticket.value)
useHead({ title: 'Bantuan Klinikku', meta: [{ name: 'robots', content: 'noindex, nofollow' }] })

function send() {
  if (!demo || !title.value.trim() || !description.value.trim()) return
  selected.value = store.createTicket(reporter.value, title.value.trim(), description.value.trim(), clinic.value).id
  follow.value = selected.value
  title.value = ''
  description.value = ''
}

function answer() {
  if (!demo || !ticket.value || !reply.value.trim()) return
  store.reply(ticket.value, author.value, reply.value.trim(), false)
  reply.value = ''
}
watch(reporter, () => {
  selected.value = ''
  follow.value = ''
})
</script>

<template>
  <main
    class="staff-public public-tracking support-portal"
  >
    <NuxtLink
      :to="demo ? '/preview' : '/'"
      class="desk-wordmark"
    ><span class="desk-mark"><UIcon name="i-lucide-cross" /></span> Klinikku</NuxtLink>
    <h1>Pusat bantuan</h1>
    <LiveHelpPortal
      v-if="!demo"
      :key="reporter"
      :reporter="reporter"
    />
    <template v-else>
      <p class="staff-note">
        Demo · Data contoh
      </p>
      <div class="staff-action-row">
        <NuxtLink
          to="/bantuan?sebagai=klinik"
          class="desk-button secondary"
          :aria-current="reporter === 'clinic' ? 'page' : undefined"
        >Sebagai klinik</NuxtLink>
        <NuxtLink
          to="/bantuan?sebagai=pasien"
          class="desk-button secondary"
          :aria-current="reporter === 'patient' ? 'page' : undefined"
        >Sebagai pasien</NuxtLink>
      </div>
      <form
        class="desk-form staff-card"
        @submit.prevent="send"
      >
        <h2>Buat tiket</h2>
        <label
          v-if="reporter === 'clinic'"
          class="desk-field"
        >Klinik <select v-model="clinic"><option
          v-for="item in store.data.value.clinics"
          :key="item.id"
        >{{ item.title }}</option></select></label>
        <label class="desk-field">Judul <input
          v-model.trim="title"
          required
          maxlength="120"
        ></label>
        <label class="desk-field">Kendala <textarea
          v-model.trim="description"
          rows="4"
          required
          maxlength="1200"
        /></label>
        <button
          type="submit"
          class="desk-button primary"
        >
          Kirim tiket demo
        </button>
      </form>
      <form
        class="staff-inline-form"
        @submit.prevent="selected = follow.trim().toUpperCase()"
      >
        <label class="desk-inline-field">Nomor tiket <input
          v-model.trim="follow"
          placeholder="SUP-1042"
          required
          maxlength="24"
        ></label>
        <button
          type="submit"
          class="desk-button secondary"
        >
          Lacak tiket
        </button>
      </form>
      <p
        v-if="missing"
        class="desk-error"
        role="status"
      >
        Tiket demo tidak ditemukan untuk jenis pelapor ini.
      </p>
      <section
        v-if="ticket"
        class="staff-card"
        aria-live="polite"
      >
        <h2>{{ ticket.id }} · {{ ticket.status }}</h2>
        <strong>{{ ticket.title }}</strong><p>{{ ticket.summary }}</p>
        <ul class="staff-detail-list">
          <li
            v-for="message in ticket.messages.filter(item => !item.internal)"
            :key="message.id"
          >
            <div><strong>{{ message.author }}</strong><p>{{ message.text }}</p></div>
          </li>
        </ul>
        <form
          v-if="ticket.status !== 'Selesai'"
          class="desk-form"
          @submit.prevent="answer"
        >
          <label class="desk-field">Tambahkan balasan <textarea
            v-model.trim="reply"
            rows="2"
            required
            maxlength="1200"
          /></label>
          <button
            type="submit"
            class="desk-button secondary"
          >
            Kirim balasan
          </button>
        </form>
      </section>
      <NuxtLink
        to="/platform?role=cs"
        class="desk-text-button"
      >Buka demo tim dukungan</NuxtLink>
    </template>
  </main>
</template>
