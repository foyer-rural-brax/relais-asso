<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../api/client'
import { deviceName } from '../device'
import { useSession } from '../stores/session'
import { useSync } from '../stores/sync'

interface Device { id: number; label: string | null; createdAt: string; lastSeenAt: string; current: boolean }

const session = useSession()
const sync = useSync()
const router = useRouter()
const devices = ref<Device[]>()
const error = ref('')
const removing = ref<Device>()
const leaving = ref(false)
const unsent = computed(() => sync.pending + sync.rejected)

const date = (iso: string) => new Date(iso).toLocaleDateString('fr-FR', { day: 'numeric', month: 'long', year: 'numeric' })

async function run(action: () => Promise<unknown>) {
  error.value = ''
  try {
    await action()
  } catch (e) {
    error.value = (e as Error).message
  }
}
const load = () => run(async () => { devices.value = await api<Device[]>('/devices') })

// La liste vient du serveur : rien n'en est gardé sur l'appareil.
watch(() => sync.online, (online) => { if (online) void load() }, { immediate: true })

function revoke() {
  const id = removing.value!.id
  removing.value = undefined
  void run(async () => {
    await api('/devices/revoke', { method: 'POST', body: JSON.stringify({ id }) })
    await load()
  })
}
function logout() {
  leaving.value = false
  void run(async () => {
    await session.logout()
    await sync.refresh()
    await router.push({ name: 'login' })
  })
}
</script>

<template>
  <h1 class="text-2xl font-bold">Compte</h1>
  <p class="mb-4 text-muted">{{ session.me?.name }}</p>

  <UButton v-if="session.me?.isAdmin" :to="{ name: 'season' }" size="xl" variant="outline" icon="i-lucide-calendar-range" class="mb-6">
    Saison
  </UButton>

  <section class="mb-6" aria-label="Mes appareils">
    <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-muted">Mes appareils</h2>
    <p v-if="!sync.online" class="text-muted">La liste des appareils demande une connexion.</p>
    <ul v-else-if="devices" class="grid gap-2 sm:grid-cols-2">
      <li v-for="d in devices" :key="d.id" class="flex min-h-16 items-center gap-3 rounded-xl border border-default bg-default px-3 py-2">
        <UIcon :name="/Android|iPhone/.test(d.label ?? '') ? 'i-lucide-smartphone' : 'i-lucide-monitor'" class="size-6 shrink-0 text-muted" />
        <span class="min-w-0 flex-1">
          <strong class="block font-semibold">{{ deviceName(d.label) }}</strong>
          <span class="block text-sm text-muted">Utilisé le {{ date(d.lastSeenAt) }} · connecté le {{ date(d.createdAt) }}</span>
        </span>
        <UBadge v-if="d.current" variant="subtle">Cet appareil</UBadge>
        <UButton v-else variant="ghost" color="error" icon="i-lucide-x" class="min-h-11 min-w-11 justify-center"
          :aria-label="`Retirer ${deviceName(d.label)}, utilisé le ${date(d.lastSeenAt)}`" @click="removing = d" />
      </li>
    </ul>
  </section>

  <UAlert v-if="error" color="error" variant="subtle" :description="error" class="mb-3" />
  <UButton size="xl" variant="outline" color="neutral" icon="i-lucide-log-out" :disabled="!sync.online" @click="leaving = true">
    Se déconnecter
  </UButton>

  <UModal :open="Boolean(removing)" title="Retirer cet appareil ?"
    :description="`${deviceName(removing?.label ?? null)} devra redemander un code pour se connecter.`"
    @update:open="removing = undefined">
    <template #footer>
      <UButton variant="outline" color="neutral" size="xl" class="flex-1 justify-center" @click="removing = undefined">Garder</UButton>
      <UButton color="error" size="xl" class="flex-1 justify-center" @click="revoke">Retirer</UButton>
    </template>
  </UModal>
  <UModal v-model:open="leaving" title="Se déconnecter ?" :description="unsent
    ? `${unsent} saisie(s) n’ont pas été enregistrées par le serveur et seront perdues.`
    : 'Les données gardées sur cet appareil seront effacées.'">
    <template #footer>
      <UButton variant="outline" color="neutral" size="xl" class="flex-1 justify-center" @click="leaving = false">Annuler</UButton>
      <UButton :color="unsent ? 'error' : 'primary'" size="xl" class="flex-1 justify-center" @click="logout">Se déconnecter</UButton>
    </template>
  </UModal>
</template>
