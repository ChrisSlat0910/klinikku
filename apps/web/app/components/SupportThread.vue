<script setup lang="ts">
import type { SupportTicketDetail } from '~/composables/useSupportApi'

defineProps<{ ticket: SupportTicketDetail, busy: boolean }>()
defineEmits<{ page: [number] }>()
</script>

<template>
  <section
    class="staff-card support-thread"
    aria-label="Percakapan tiket"
  >
    <header>
      <p class="staff-note">
        Tiket #{{ ticket.id }} · {{ supportStatuses[ticket.status] }}
      </p>
      <h2>{{ ticket.title }}</h2>
    </header>
    <article class="support-message">
      <p class="staff-note">
        Pelapor · {{ supportDate(ticket.created_at) }}
      </p>
      <p>{{ ticket.message }}</p>
    </article>
    <article
      v-for="item in ticket.messages"
      :key="item.id"
      class="support-message"
      :class="{ 'support-internal': item.internal }"
    >
      <p class="staff-note">
        {{ item.internal ? 'Catatan internal' : item.author === 'operator' ? 'Tim bantuan' : 'Pelapor' }} · {{ supportDate(item.created_at) }}
      </p>
      <p>{{ item.message }}</p>
    </article>
    <SupportPagination
      :meta="ticket.message_meta"
      :busy="busy"
      label="Halaman percakapan"
      @page="$emit('page', $event)"
    />
  </section>
</template>
