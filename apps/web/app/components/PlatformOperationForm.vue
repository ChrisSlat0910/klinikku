<script setup lang="ts">
export type OperationField = {
  key: string
  label: string
  type?: 'text' | 'email' | 'textarea' | 'number' | 'date' | 'month' | 'select'
  options?: Record<string, string>
  default?: string
  max?: number
  pattern?: string
  required?: boolean
}

const props = defineProps<{ fields: OperationField[], heading: string, submitLabel: string, busy: boolean }>()
const emit = defineEmits<{ submit: [Record<string, string | number | null>] }>()
const values = ref<Record<string, string>>({})

watch(() => props.fields, (fields) => {
  values.value = Object.fromEntries(fields.map(field => [field.key, field.default ?? '']))
}, { immediate: true })

function submit() {
  const result: Record<string, string | number | null> = {}
  for (const field of props.fields) {
    const value = String(values.value[field.key] ?? '').trim()
    result[field.key] = field.type === 'number' ? (value ? Number(value) : null) : value
  }
  emit('submit', result)
}
</script>

<template>
  <form
    class="desk-form staff-card"
    @submit.prevent="submit"
  >
    <h2>{{ heading }}</h2>
    <label
      v-for="field in fields"
      :key="field.key"
      class="desk-field"
    >
      {{ field.label }}
      <select
        v-if="field.type === 'select'"
        v-model="values[field.key]"
        :required="field.required !== false"
      >
        <option
          value=""
          disabled
        >Pilih {{ field.label.toLowerCase() }}</option>
        <option
          v-for="(label, key) in field.options"
          :key="key"
          :value="key"
        >{{ label }}</option>
      </select>
      <textarea
        v-else-if="field.type === 'textarea'"
        v-model="values[field.key]"
        rows="3"
        :required="field.required !== false"
        :maxlength="field.max"
      />
      <input
        v-else
        v-model="values[field.key]"
        :type="field.type ?? 'text'"
        :required="field.required !== false"
        :min="field.type === 'number' ? 1 : undefined"
        :maxlength="field.max"
        :pattern="field.pattern"
      >
    </label>
    <button
      class="desk-button primary"
      :disabled="busy"
    >
      {{ submitLabel }}
    </button>
  </form>
</template>
