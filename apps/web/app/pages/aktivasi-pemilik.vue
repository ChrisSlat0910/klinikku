<script setup lang="ts">
const { api, run, busy, error } = useSupportApi()
const connected = Boolean(useRuntimeConfig().public.apiBaseUrl)
const code = ref('')
const password = ref('')
const confirmation = ref('')
const activatedEmail = ref('')

useHead({ title: 'Aktivasi pemilik klinik | Klinikku', meta: [{ name: 'robots', content: 'noindex, nofollow' }] })

function activate() {
  if (password.value !== confirmation.value) {
    error.value = 'Konfirmasi kata sandi belum cocok.'
    return
  }
  return run(async () => {
    const { data } = await api<{ email: string }>('/platform/clinic-owner/activate', {
      method: 'POST', body: { code: code.value, password: password.value }
    })
    code.value = ''
    password.value = ''
    confirmation.value = ''
    activatedEmail.value = data.email
  })
}
</script>

<template>
  <main class="staff-public public-tracking support-portal">
    <NuxtLink
      to="/"
      class="desk-wordmark"
    ><span class="desk-mark"><UIcon name="i-lucide-cross" /></span>Klinikku</NuxtLink>
    <h1>Aktivasi pemilik klinik</h1>
    <p
      v-if="!connected"
      class="staff-note"
    >
      Aktivasi tersedia di lingkungan Klinikku yang terhubung ke API.
    </p>
    <section
      v-else-if="activatedEmail"
      class="staff-card"
      aria-live="polite"
    >
      <h2>Akun sudah aktif</h2>
      <p>Masuk ke web klinik dengan {{ activatedEmail }}.</p>
      <NuxtLink
        to="/"
        class="desk-button primary"
      >Buka login staf klinik</NuxtLink>
    </section>
    <form
      v-else
      class="desk-form staff-card"
      @submit.prevent="activate"
    >
      <p class="staff-note">
        Gunakan kode dari tim Klinikku dan buat kata sandi minimal 12 karakter.
      </p>
      <p
        v-if="error"
        class="desk-error"
        role="alert"
      >
        {{ error }}
      </p>
      <label>Kode aktivasi<input
        v-model.trim="code"
        autocomplete="off"
        maxlength="64"
        pattern="[a-f0-9]{64}"
        spellcheck="false"
        required
      ></label>
      <label>Kata sandi baru<input
        v-model="password"
        type="password"
        autocomplete="new-password"
        minlength="12"
        maxlength="72"
        required
      ></label>
      <label>Ulangi kata sandi<input
        v-model="confirmation"
        type="password"
        autocomplete="new-password"
        minlength="12"
        maxlength="72"
        required
      ></label>
      <button
        class="desk-button primary"
        :disabled="busy"
      >
        Aktifkan akun
      </button>
    </form>
  </main>
</template>
