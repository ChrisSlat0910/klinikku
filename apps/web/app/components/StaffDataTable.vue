<script setup lang="ts">
import type { CompactWorkItem, Entry } from '~/utils/staff-workspaces'

const props = defineProps<{
  rows: Entry[]
  columns: { label: string, value: (row: Entry) => string }[]
  loading?: boolean
  error?: string
  page?: number
  lastPage?: number
  actionLabel?: string
  empty?: string
  compactRow?: (row: Entry) => CompactWorkItem
  selectedId?: number
}>()
defineEmits<{ select: [row: Entry], page: [value: number], refresh: [] }>()
const compactItems = computed(() => {
  const describe = props.compactRow
  return describe ? props.rows.map(row => ({ row, summary: describe(row) })) : []
})
</script>

<template>
  <p
    v-if="error"
    class="desk-error staff-feedback"
    role="alert"
  >
    {{ error }} <button
      type="button"
      class="desk-text-button"
      @click="$emit('refresh')"
    >
      Coba lagi
    </button>
  </p>
  <template v-else>
    <div
      class="desk-table-frame desk-reveal"
      :class="{ 'desktop-workspace': compactRow }"
      :aria-busy="loading"
    >
      <table
        class="desk-table"
      >
        <thead>
          <tr>
            <th
              v-for="column in columns"
              :key="column.label"
              scope="col"
            >
              {{ column.label }}
            </th>
            <th
              v-if="actionLabel"
              scope="col"
            >
              Tindakan
            </th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="row in rows"
            :key="row.id"
          >
            <td
              v-for="column in columns"
              :key="column.label"
              :data-label="column.label"
            >
              {{ column.value(row) }}
            </td>
            <td v-if="actionLabel">
              <button
                type="button"
                class="desk-text-button staff-table-action"
                @click="$emit('select', row)"
              >
                {{ actionLabel }} <UIcon name="i-lucide-chevron-right" />
              </button>
            </td>
          </tr>
          <tr v-if="!rows.length">
            <td
              class="desk-empty"
              :colspan="columns.length + (actionLabel ? 1 : 0)"
            >
              {{ loading ? 'Memuat daftar…' : (empty ?? 'Tidak ada hasil.') }}
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <div
      v-if="compactRow"
      class="mobile-workspace"
      :aria-busy="loading"
    >
      <ul
        v-if="compactItems.length"
        class="mobile-work-stack mobile-work-grid"
      >
        <li
          v-for="{ row, summary } in compactItems"
          :key="row.id"
        >
          <MobileWorkCard
            v-bind="summary"
            :current="row.id === selectedId"
            @click="$emit('select', row)"
          />
        </li>
      </ul>
      <p
        v-else
        class="mobile-work-empty"
      >
        {{ loading ? 'Memuat daftar…' : (empty ?? 'Tidak ada hasil.') }}
      </p>
    </div>
  </template>
  <nav
    v-if="page && lastPage && lastPage > 1"
    class="desk-pagination"
    aria-label="Halaman hasil"
  >
    <span>Halaman {{ page }} dari {{ lastPage }}</span>
    <button
      type="button"
      class="desk-button secondary"
      :disabled="page <= 1 || loading"
      @click="$emit('page', page - 1)"
    >
      Sebelumnya
    </button>
    <button
      type="button"
      class="desk-button secondary"
      :disabled="page >= lastPage || loading"
      @click="$emit('page', page + 1)"
    >
      Berikutnya
    </button>
  </nav>
</template>
