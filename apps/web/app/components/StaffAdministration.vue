<script setup lang="ts">
import type { Desk, Entry, Named } from '~/utils/staff-workspaces'
import { statusLabels, textValue, workspaceError } from '~/utils/staff-workspaces'
import { clinicRoleLabel } from '~/utils/clinic-preview'
import { statusTone } from '~/utils/status-tone'

const props = defineProps<{ desk: Desk, section: 'staff' | 'roles' }>()
const route = useRoute()
const toast = useToast()
const selected = shallowRef<Entry>()
const roles = ref<Named[]>([])
const permissions = ref<Named[]>([])
const replaceOverrides = ref(false)
const overrides = ref<Record<string, 'inherit' | 'allow' | 'deny'>>({})
const mode = ref<'detail' | 'edit' | 'assign' | 'remove'>('detail')
const form = reactive({ name: '', email: '', password: '', nik: '', phone: '', position: '', status: 'active', roles: [] as string[], permissions: [] as string[] })
const open = ref(false)
const busy = ref(false)
const loadingOptions = ref(false)
const error = ref('')
const selectedRole = ref('')
const selectedStatus = ref('')
const owner = computed(() => props.desk.staff.value?.roles.includes('owner') ?? false)
const list = useStaffList(props.desk, () => {
  const query: Record<string, string> = {}
  if (props.section === 'staff') {
    if (selectedRole.value) query.role = selectedRole.value
    if (selectedStatus.value) query.status = selectedStatus.value
  }
  return { path: props.section === 'staff' ? '/staff' : '/roles', query }
})
const { rows, page, lastPage, loading, error: loadError } = list
const isStaff = computed(() => props.section === 'staff')
const canCreate = computed(() => isStaff.value
  ? owner.value && props.desk.can('staff.create')
  : owner.value && props.desk.can('role.create'))
const status = (value: unknown) => statusLabels[textValue(value)] ?? '—'
const names = (value: unknown): string[] => Array.isArray(value)
  ? value.filter((item): item is Named => item && typeof item.name === 'string').map(item => item.name)
  : []
const columns = computed(() => isStaff.value
  ? [
      { label: 'Nama', value: (row: Entry) => textValue(row.name) },
      { label: 'Posisi', value: (row: Entry) => textValue(row.position) },
      { label: 'Peran', value: (row: Entry) => names(row.roles).map(clinicRoleLabel).join(', ') || '—' },
      { label: 'Status', value: (row: Entry) => status(row.status) }
    ]
  : [
      { label: 'Peran', value: (row: Entry) => clinicRoleLabel(textValue(row.name)) },
      { label: 'Jenis', value: (row: Entry) => row.clinic_id ? 'Khusus klinik' : 'Bawaan' },
      { label: 'Izin', value: (row: Entry) => String(names(row.permissions).length) }
    ])
const action = computed(() => {
  if (mode.value === 'remove') return isStaff.value ? 'Nonaktifkan staf' : 'Hapus peran'
  if (mode.value === 'assign') return loadingOptions.value || !form.roles.length ? undefined : 'Simpan peran'
  if (mode.value !== 'edit' || loadingOptions.value) return undefined
  if (!selected.value && isStaff.value && !form.roles.length) return undefined
  if (!isStaff.value && !form.permissions.length) return undefined
  return selected.value ? 'Simpan perubahan' : isStaff.value ? 'Tambah staf' : 'Buat peran'
})
const canEdit = computed(() => isStaff.value
  ? props.desk.can('staff.edit') && (!names(selected.value?.roles).includes('owner') || selected.value?.id === props.desk.staff.value?.id)
  : !!selected.value?.clinic_id && owner.value && props.desk.can('role.edit'))
const canRemove = computed(() => isStaff.value
  ? selected.value?.status === 'active' && selected.value.id !== props.desk.staff.value?.id && !names(selected.value.roles).includes('owner') && props.desk.can('staff.delete')
  : !!selected.value?.clinic_id && owner.value && props.desk.can('role.delete'))
const canAssign = computed(() => isStaff.value && owner.value && props.desk.can('role.assign'))

async function loadOptions() {
  if (!props.desk.can('role.view')) return
  loadingOptions.value = true
  try {
    if (isStaff.value) roles.value = (await props.desk.api<Named[]>('/roles')).data
    if (!isStaff.value || canAssign.value) permissions.value = (await props.desk.api<Named[]>('/permissions')).data
  } catch (failure) {
    error.value = workspaceError(failure)
  } finally {
    loadingOptions.value = false
  }
}

function show(row?: Entry) {
  selected.value = row
  mode.value = row ? 'detail' : 'edit'
  error.value = ''
  form.name = typeof row?.name === 'string' ? row.name : ''
  form.email = typeof row?.email === 'string' ? row.email : ''
  form.password = ''
  form.nik = ''
  form.phone = typeof row?.phone === 'string' ? row.phone : ''
  form.position = typeof row?.position === 'string' ? row.position : ''
  form.status = typeof row?.status === 'string' ? row.status : 'active'
  form.roles = names(row?.roles)
  form.permissions = names(row?.permissions)
  replaceOverrides.value = false
  overrides.value = {}
  open.value = true
}

function changeMode(next: typeof mode.value) {
  error.value = ''
  mode.value = next
}

async function save() {
  if (busy.value || !action.value) return
  busy.value = true
  error.value = ''
  const row = selected.value
  try {
    if (mode.value === 'remove' && row) {
      await props.desk.api(`/${props.section}/${row.id}`, { method: 'DELETE' })
    } else if (mode.value === 'assign' && row) {
      const body: Record<string, unknown> = { roles: form.roles }
      if (replaceOverrides.value) {
        body.permissions = Object.entries(overrides.value)
          .filter(([, value]) => value !== 'inherit')
          .map(([name, value]) => ({ name, granted: value === 'allow' }))
      }
      await props.desk.api(`/roles/assign/${row.id}`, { method: 'POST', body })
    } else if (isStaff.value && row) {
      await props.desk.api(`/staff/${row.id}`, {
        method: 'PATCH', body: { name: form.name, phone: form.phone || null, position: form.position || null, status: form.status }
      })
    } else if (isStaff.value) {
      await props.desk.api('/staff', { method: 'POST', body: {
        name: form.name, email: form.email, password: form.password, nik: form.nik || null,
        phone: form.phone || null, position: form.position || null, roles: form.roles
      } })
    } else {
      await props.desk.api(row ? `/roles/${row.id}` : '/roles', {
        method: row ? 'PATCH' : 'POST', body: { name: form.name, permissions: form.permissions }
      })
    }
    open.value = false
    toast.add({ title: 'Perubahan tersimpan.', color: 'success' })
    if (row && (!isStaff.value || row.id === props.desk.staff.value?.id)) {
      void props.desk.loadAccount().catch(() => toast.add({ title: 'Masuk kembali untuk memuat ulang akses.', color: 'warning' }))
    }
    await list.load()
  } catch (failure) {
    error.value = workspaceError(failure)
  } finally {
    busy.value = false
  }
}

onMounted(() => {
  void list.load()
  void loadOptions()
})
watch(() => route.query.status, (status) => {
  selectedStatus.value = status === 'active' || status === 'inactive' ? status : ''
}, { immediate: true })
watch([selectedRole, selectedStatus], () => list.load(1))
</script>

<template>
  <header class="desk-heading">
    <h1>{{ isStaff ? 'Staf klinik' : 'Peran dan izin' }}</h1>
    <button
      v-if="canCreate"
      type="button"
      class="desk-button primary"
      @click="show()"
    >
      <UIcon name="i-lucide-plus" /> {{ isStaff ? 'Tambah staf' : 'Buat peran' }}
    </button>
  </header>
  <div class="desk-toolbar">
    <select
      v-if="isStaff"
      v-model="selectedStatus"
      aria-label="Filter status staf"
    >
      <option value="">
        Semua status
      </option><option value="active">
        Aktif
      </option><option value="inactive">
        Nonaktif
      </option>
    </select>
    <select
      v-if="isStaff && roles.length"
      v-model="selectedRole"
      aria-label="Filter peran"
    >
      <option value="">
        Semua peran
      </option>
      <option
        v-for="role in roles"
        :key="role.id"
        :value="role.name"
      >
        {{ clinicRoleLabel(role.name) }}
      </option>
    </select>
    <button
      type="button"
      class="desk-icon-button refresh"
      :disabled="loading"
      aria-label="Muat ulang"
      @click="list.load()"
    >
      <UIcon name="i-lucide-refresh-cw" />
    </button>
  </div>
  <StaffDataTable
    :columns="columns"
    :rows="rows"
    :loading="loading"
    :error="loadError"
    :page="page"
    :last-page="lastPage"
    :compact-row="row => isStaff
      ? { title: textValue(row.name), description: textValue(row.position), status: status(row.status), tone: statusTone(textValue(row.status)), icon: 'i-lucide-user-round' }
      : { title: clinicRoleLabel(textValue(row.name)), description: row.clinic_id ? 'Khusus klinik' : 'Bawaan', preview: `${names(row.permissions).length} izin`, icon: 'i-lucide-shield-check' }"
    action-label="Lihat detail"
    @select="show"
    @page="list.load"
    @refresh="list.load()"
  />
  <StaffActionPanel
    v-model:open="open"
    :title="selected ? textValue(selected.name) : isStaff ? 'Tambah staf' : 'Buat peran'"
    :busy="busy"
    :error="error"
    :action="action"
    @submit="save"
  >
    <template v-if="mode === 'detail' && selected">
      <p v-if="isStaff">
        {{ textValue(selected.email) }} · {{ status(selected.status) }}
      </p>
      <ul class="staff-detail-list">
        <li
          v-for="name in names(isStaff ? selected.roles : selected.permissions)"
          :key="name"
        >
          {{ isStaff ? clinicRoleLabel(name) : name }}
        </li>
      </ul>
      <div class="staff-action-row">
        <button
          v-if="canEdit"
          type="button"
          class="desk-button secondary"
          @click="changeMode('edit')"
        >
          Ubah
        </button>
        <button
          v-if="canAssign"
          type="button"
          class="desk-button secondary"
          @click="changeMode('assign')"
        >
          Tetapkan peran
        </button>
        <button
          v-if="canRemove"
          type="button"
          class="desk-button secondary"
          @click="changeMode('remove')"
        >
          {{ isStaff ? 'Nonaktifkan staf' : 'Hapus peran' }}
        </button>
      </div>
    </template>
    <p
      v-if="mode === 'remove'"
      class="staff-note"
    >
      {{ isStaff ? 'Akun staf ini akan dinonaktifkan.' : 'Peran khusus ini akan dihapus dari klinik.' }}
    </p>
    <template v-if="mode === 'edit'">
      <label class="desk-field">Nama <input
        v-model.trim="form.name"
        required
        :maxlength="isStaff ? 255 : 100"
        :readonly="!isStaff && !!selected"
      ></label>
      <template v-if="isStaff">
        <template v-if="!selected">
          <label class="desk-field">Email <input
            v-model.trim="form.email"
            type="email"
            required
          ></label>
          <label class="desk-field">Kata sandi awal <input
            v-model="form.password"
            type="password"
            autocomplete="new-password"
            required
            minlength="8"
          ></label>
          <label class="desk-field">NIK <input
            v-model.trim="form.nik"
            inputmode="numeric"
            minlength="16"
            maxlength="16"
          ></label>
        </template>
        <label class="desk-field">Telepon <input
          v-model.trim="form.phone"
          type="tel"
          maxlength="20"
        ></label>
        <label class="desk-field">Jabatan <input
          v-model.trim="form.position"
          maxlength="255"
        ></label>
        <label
          v-if="selected && !names(selected.roles).includes('owner') && selected.id !== desk.staff.value?.id"
          class="desk-field"
        >Status <select v-model="form.status"><option value="active">Aktif</option><option value="inactive">Nonaktif</option></select></label>
      </template>
    </template>
    <fieldset
      v-if="mode === 'assign' || (mode === 'edit' && isStaff && !selected)"
      class="staff-options"
    >
      <legend>Peran staf</legend>
      <p
        v-if="loadingOptions"
        role="status"
      >
        Memuat peran…
      </p>
      <p
        v-else-if="!roles.length"
        class="staff-note"
      >
        Daftar peran belum tersedia untuk akun ini.
      </p>
      <label
        v-for="role in roles"
        :key="role.id"
      ><input
        v-model="form.roles"
        type="checkbox"
        :value="role.name"
      > {{ clinicRoleLabel(role.name) }}</label>
    </fieldset>
    <fieldset
      v-if="mode === 'assign' && permissions.length"
      class="staff-options"
    >
      <legend>Pengecualian izin</legend>
      <label><input
        v-model="replaceOverrides"
        type="checkbox"
      > Ganti semua pengecualian akun</label>
      <template v-if="replaceOverrides">
        <p class="staff-note">
          Pengecualian yang ada akan digantikan oleh pilihan di bawah. Pilih “Ikuti peran” untuk memakai izin bawaan peran.
        </p>
        <label
          v-for="permission in permissions"
          :key="permission.id"
          class="desk-field"
        >
          {{ permission.name }}
          <select
            :value="overrides[permission.name] ?? 'inherit'"
            @change="overrides[permission.name] = ($event.target as HTMLSelectElement).value as 'inherit' | 'allow' | 'deny'"
          >
            <option value="inherit">Ikuti peran</option><option value="allow">Izinkan</option><option value="deny">Tolak</option>
          </select>
        </label>
      </template>
    </fieldset>
    <fieldset
      v-if="mode === 'edit' && !isStaff"
      class="staff-options"
    >
      <legend>Izin peran</legend>
      <p
        v-if="loadingOptions"
        role="status"
      >
        Memuat izin…
      </p>
      <label
        v-for="permission in permissions"
        :key="permission.id"
      ><input
        v-model="form.permissions"
        type="checkbox"
        :value="permission.name"
      > {{ permission.name }}</label>
    </fieldset>
  </StaffActionPanel>
</template>
