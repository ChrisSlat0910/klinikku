<script setup lang="ts">
import { createReusableTemplate } from '@vueuse/core'

const open = defineModel<boolean>('open', { required: true })
const props = defineProps<{ title: string, subtitle?: string, busy?: boolean, error?: string, action?: string, inline?: boolean, presentation?: 'sheet' | 'screen' }>()
const emit = defineEmits<{ submit: [] }>()
const reducedMotion = usePreferredReducedMotion()
const id = useId()
const [DefineForm, ReuseForm] = createReusableTemplate()
const [DefineActions, ReuseActions] = createReusableTemplate()
</script>

<template>
  <DefineForm>
    <form
      :id="id"
      class="desk-form"
      @submit.prevent="emit('submit')"
    >
      <slot />
      <p
        v-if="error"
        class="desk-error"
        role="alert"
      >
        {{ error }}
      </p>
    </form>
  </DefineForm>
  <DefineActions>
    <button
      type="button"
      class="desk-button secondary"
      :disabled="busy"
      @click="open = false"
    >
      {{ action ? 'Batal' : 'Tutup' }}
    </button>
    <button
      v-if="action"
      class="desk-button primary"
      type="submit"
      :form="id"
      :disabled="busy"
    >
      {{ busy ? 'Menyimpan…' : action }}
    </button>
  </DefineActions>
  <template v-if="inline">
    <section
      v-if="open"
      class="workspace-inline-detail"
      :aria-labelledby="`${id}-title`"
    >
      <header>
        <h2 :id="`${id}-title`">
          {{ title }}
        </h2>
        <p v-if="subtitle">
          {{ subtitle }}
        </p>
      </header>
      <ReuseForm />
      <footer class="staff-action-row">
        <ReuseActions />
      </footer>
    </section>
  </template>
  <UModal
    v-else
    v-model:open="open"
    :title="title"
    :description="subtitle"
    :dismissible="!props.busy"
    :transition="reducedMotion !== 'reduce'"
    :close="!props.busy"
    :ui="{ content: `sm:max-w-xl workspace-panel-${presentation ?? 'screen'}`, footer: 'workspace-panel-actions' }"
  >
    <template #body>
      <ReuseForm />
    </template>
    <template #footer>
      <ReuseActions />
    </template>
  </UModal>
</template>
