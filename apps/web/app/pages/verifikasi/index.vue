<script setup lang="ts">
const code = ref('')
async function verify() {
  const value = code.value.trim().toUpperCase()
  if (/^[A-Z0-9-]{1,40}$/.test(value)) await navigateTo(`/verifikasi/${encodeURIComponent(value)}`)
}
useHead({ title: 'Verifikasi rujukan | Klinikku', meta: [{ name: 'referrer', content: 'no-referrer' }] })
</script>

<template>
  <main class="staff-public public-tracking">
    <h1>Verifikasi rujukan</h1>
    <form
      class="desk-form"
      @submit.prevent="verify"
    >
      <label class="desk-field">Kode rujukan <input
        v-model.trim="code"
        maxlength="40"
        pattern="[A-Za-z0-9\-]+"
        autocapitalize="characters"
        required
      ></label>
      <button
        type="submit"
        class="desk-button primary"
      >
        Periksa rujukan
      </button>
    </form>
  </main>
</template>
