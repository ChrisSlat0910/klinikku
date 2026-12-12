<script setup lang="ts">
import type { ConsultationRoom } from '~/utils/front-desk'
import type { Desk } from '~/utils/staff-workspaces'
import { workspaceError } from '~/utils/staff-workspaces'

type Profile = { name: string, phone: string | null, address: string | null, timezone: string }
const props = defineProps<{ desk: Desk }>()
const toast = useToast()
const profile = ref<Profile>()
const form = reactive({ name: '', phone: '', address: '', timezone: 'Asia/Jakarta' })
const rooms = ref<ConsultationRoom[]>([])
const loading = ref(false)
const busy = ref(false)
const loadError = ref('')
const profileError = ref('')
const roomError = ref('')
const open = ref(false)
const selected = ref<ConsultationRoom>()
const roomForm = reactive({ name: '', is_active: true })
const canEdit = computed(() => props.desk.can('settings.edit'))
const zones = computed(() => [...new Set(['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura', profile.value?.timezone ?? 'Asia/Jakarta'])])

function syncProfile(data: Profile) {
  profile.value = data
  Object.assign(form, { name: data.name, phone: data.phone ?? '', address: data.address ?? '', timezone: data.timezone })
}

async function load() {
  loading.value = true
  loadError.value = ''
  try {
    const [settings, catalog] = await Promise.all([
      props.desk.api<Profile>('/clinic/settings'),
      props.desk.api<ConsultationRoom[]>('/clinic/rooms')
    ])
    syncProfile(settings.data)
    rooms.value = catalog.data
  } catch (error) {
    loadError.value = workspaceError(error)
  } finally {
    loading.value = false
  }
}

function conflict(error: unknown) {
  return !!error && typeof error === 'object' && 'statusCode' in error && error.statusCode === 409
}

async function saveProfile() {
  if (busy.value || !profile.value) return
  busy.value = true
  profileError.value = ''
  try {
    const { data } = await props.desk.api<Profile>('/clinic/settings', {
      method: 'PATCH', body: { ...form, phone: form.phone || null, address: form.address || null }
    })
    syncProfile(data)
    toast.add({ title: 'Pengaturan klinik tersimpan.', color: 'success' })
    void props.desk.loadAccount().catch(() => toast.add({ title: 'Masuk kembali untuk memperbarui identitas klinik.', color: 'warning' }))
  } catch (error) {
    profileError.value = conflict(error)
      ? 'Selesaikan antrean aktif dan tangani janji temu yang masih terkonfirmasi sebelum mengubah zona waktu.'
      : workspaceError(error)
  } finally {
    busy.value = false
  }
}

function show(room?: ConsultationRoom) {
  selected.value = room
  roomForm.name = room?.name ?? ''
  roomForm.is_active = room?.is_active ?? true
  roomError.value = ''
  open.value = true
}

async function saveRoom() {
  if (busy.value) return
  busy.value = true
  roomError.value = ''
  try {
    const id = selected.value?.id
    const { data } = await props.desk.api<ConsultationRoom>(id ? `/clinic/rooms/${id}` : '/clinic/rooms', {
      method: id ? 'PATCH' : 'POST', body: roomForm
    })
    rooms.value = [...rooms.value.filter(room => room.id !== data.id), { ...selected.value, ...data }]
      .sort((first, second) => first.name.localeCompare(second.name, 'id'))
    toast.add({ title: 'Ruang pemeriksaan tersimpan.', color: 'success' })
    open.value = false
  } catch (error) {
    roomError.value = conflict(error)
      ? 'Ruang masih digunakan. Lepaskan ruang dari kunjungan aktif sebelum menonaktifkannya.'
      : workspaceError(error)
  } finally {
    busy.value = false
  }
}

onMounted(load)
</script>

<template>
  <header class="desk-heading">
    <h1>Pengaturan klinik</h1>
  </header>
  <p
    v-if="loading"
    class="staff-note"
    role="status"
  >
    Memuat pengaturan…
  </p>
  <p
    v-if="loadError"
    class="desk-error"
    role="alert"
  >
    {{ loadError }} <button
      type="button"
      class="desk-text-button"
      @click="load"
    >
      Coba lagi
    </button>
  </p>
  <div
    v-if="profile"
    class="clinic-settings-grid"
  >
    <form
      class="staff-card clinic-settings-profile"
      @submit.prevent="saveProfile"
    >
      <h2><UIcon name="i-lucide-building-2" /> Profil klinik</h2>
      <div class="clinic-profile-fields">
        <label class="desk-field">Nama klinik <input
          v-model.trim="form.name"
          :readonly="!canEdit"
          required
          maxlength="255"
        ></label>
        <label class="desk-field">Telepon klinik <input
          v-model.trim="form.phone"
          :readonly="!canEdit"
          type="tel"
          maxlength="20"
        ></label>
        <label class="desk-field">Alamat <textarea
          v-model.trim="form.address"
          :readonly="!canEdit"
          rows="3"
          maxlength="2000"
        /></label>
        <label class="desk-field">Zona waktu
          <select
            v-model="form.timezone"
            :disabled="!canEdit"
          >
            <option
              v-for="zone in zones"
              :key="zone"
              :value="zone"
            >{{ zone }}</option>
          </select>
        </label>
      </div>
      <p
        v-if="profileError"
        class="desk-error"
        role="alert"
      >
        {{ profileError }}
      </p>
      <footer
        v-if="canEdit"
        class="clinic-profile-footer"
      >
        <button
          type="submit"
          class="desk-button primary"
          :disabled="busy"
        >
          Simpan profil
        </button>
      </footer>
    </form>
    <section class="staff-card">
      <header class="staff-card-heading">
        <h2><UIcon name="i-lucide-door-open" /> Ruang pemeriksaan</h2>
        <button
          v-if="canEdit"
          type="button"
          class="desk-button secondary"
          :disabled="busy"
          @click="show()"
        >
          <UIcon name="i-lucide-plus" /> Tambah ruang
        </button>
      </header>
      <p
        v-if="!rooms.length"
        class="staff-note"
      >
        Belum ada ruang pemeriksaan.
      </p>
      <ul
        v-else
        class="staff-detail-list"
      >
        <li
          v-for="room in rooms"
          :key="room.id"
        >
          <strong>{{ room.name }}</strong>
          <span
            class="clinic-dashboard-status"
            :data-tone="room.is_active ? room.occupied ? 'amber' : 'green' : 'neutral'"
          >{{ room.is_active ? room.occupied ? 'Digunakan' : 'Tersedia' : 'Nonaktif' }}</span>
          <button
            v-if="canEdit"
            type="button"
            class="desk-text-button"
            :aria-label="`Ubah ${room.name}`"
            @click="show(room)"
          >
            Ubah
          </button>
        </li>
      </ul>
    </section>
  </div>
  <StaffActionPanel
    v-model:open="open"
    :title="selected ? 'Ubah ruang' : 'Tambah ruang'"
    :busy="busy"
    :error="roomError"
    action="Simpan ruang"
    @submit="saveRoom"
  >
    <label class="desk-field">Nama ruang <input
      v-model.trim="roomForm.name"
      required
      maxlength="100"
    ></label>
    <label class="staff-inline-form"><input
      v-model="roomForm.is_active"
      type="checkbox"
    > Ruang aktif</label>
  </StaffActionPanel>
</template>
