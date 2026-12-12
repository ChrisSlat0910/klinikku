<script setup lang="ts">
const token = ref('')
async function openTracking() {
  const key = token.value.trim()
  if (/^[A-Za-z0-9-]{1,40}$/.test(key)) await navigateTo(`/q/${encodeURIComponent(key)}`)
}
useHead({ title: 'Lacak antrean | Klinikku', meta: [{ name: 'referrer', content: 'no-referrer' }] })
</script>

<template>
  <main class="staff-public public-tracking">
    <h1>Lacak antrean</h1>
    <p class="staff-note">
      Buka tautan dari klinik atau masukkan kode yang tertera di tautan itu.
    </p>
    <form
      class="desk-form"
      @submit.prevent="openTracking"
    >
      <label class="desk-field">Kode pelacakan <input
        v-model.trim="token"
        maxlength="40"
        pattern="[A-Za-z0-9\-]+"
        spellcheck="false"
        required
      ></label>
      <button
        type="submit"
        class="desk-button primary"
      >
        Lihat status
      </button>
    </form>
  </main>
</template>
