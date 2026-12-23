<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { api } from '../api/client'
import { following, type Season, type Seasons } from '../season'
import { useSession } from '../stores/session'
import { useSync } from '../stores/sync'

const session = useSession()
const sync = useSync()
const seasons = ref<Seasons>()
const error = ref('')
const busy = ref(false)
const form = reactive({ label: '', startsOn: '', endsOn: '' })
const confirming = ref(false)

const date = (day: string) => new Date(`${day}T12:00:00`).toLocaleDateString('fr-FR', { day: 'numeric', month: 'long', year: 'numeric' })
const period = (s: Season) => `Du ${date(s.startsOn)} au ${date(s.endsOn)}`
const slots = computed(() => seasons.value?.preparation?.slots)
const pending = computed(() => (slots.value ? slots.value.proposed + slots.value.rejected : 0))

async function run(action: () => Promise<unknown>) {
  error.value = ''
  busy.value = true
  try {
    await action()
  } catch (e) {
    error.value = (e as Error).message
  } finally {
    busy.value = false
  }
}
const load = () => run(async () => {
  seasons.value = await api<Seasons>('/season')
  if (seasons.value.active) Object.assign(form, following(seasons.value.active))
})
// La préparation se fait en ligne : rien n'est gardé sur l'appareil.
watch(() => sync.online, (online) => { if (online) void load() }, { immediate: true })

const open = () => run(async () => {
  await api('/season/open', { method: 'POST', body: JSON.stringify(form) })
  seasons.value = await api<Seasons>('/season')
})
function activate() {
  confirming.value = false
  void run(async () => {
    await api('/season/activate', { method: 'POST' })
    seasons.value = await api<Seasons>('/season')
    void sync.run()
  })
}
</script>

<template>
  <UButton :to="{ name: 'account' }" variant="link" color="neutral" icon="i-lucide-arrow-left" class="-ml-2">Compte</UButton>
  <h1 class="mb-4 text-2xl font-bold">Saison</h1>
  <p v-if="!sync.online" class="text-muted">La préparation d’une saison demande une connexion.</p>
  <div v-else-if="seasons" class="grid max-w-xl gap-4">
    <section v-if="seasons.active" class="rounded-xl border border-default bg-default px-3 py-3">
      <h2 class="text-sm font-semibold uppercase tracking-wide text-muted">En cours</h2>
      <p class="text-lg font-semibold">{{ seasons.active.label }}</p>
      <p class="text-sm text-muted">{{ period(seasons.active) }}</p>
    </section>

    <section v-if="seasons.preparation" class="rounded-xl border border-primary/40 bg-primary/5 px-3 py-3">
      <h2 class="text-sm font-semibold uppercase tracking-wide text-muted">En préparation</h2>
      <p class="text-lg font-semibold">{{ seasons.preparation.label }}</p>
      <p class="text-sm text-muted">{{ period(seasons.preparation) }}</p>
      <template v-if="slots">
        <p class="mt-2 text-sm">
          Créneaux : {{ slots.approved }} validé(s), {{ slots.proposed }} en attente, {{ slots.rejected }} refusé(s).
        </p>
        <UButton :to="{ name: 'preparation' }" size="xl" variant="outline" class="mt-3 mr-2" icon="i-lucide-calendar-range">
          Préparer les créneaux
        </UButton>
        <UButton size="xl" class="mt-3" icon="i-lucide-play" :disabled="!slots.approved" :loading="busy" @click="confirming = true">
          Activer la saison
        </UButton>
        <p v-if="!slots.approved" class="mt-1 text-xs text-muted">Il faut au moins un créneau validé.</p>
      </template>
    </section>

    <form v-else-if="session.me?.isAdmin" class="grid gap-3 rounded-xl border border-default bg-default px-3 py-3" @submit.prevent="open">
      <h2 class="font-semibold">Ouvrir la saison suivante</h2>
      <p class="text-sm text-muted">Les rôles de la saison en cours y sont recopiés ; les feuilles de présence en cours ne changent pas.</p>
      <UFormField label="Libellé">
        <UInput v-model="form.label" :maxlength="20" required size="xl" class="w-full" />
      </UFormField>
      <div class="grid gap-3 sm:grid-cols-2">
        <UFormField label="Début"><UInput v-model="form.startsOn" type="date" required size="xl" class="w-full" /></UFormField>
        <UFormField label="Fin"><UInput v-model="form.endsOn" type="date" required size="xl" class="w-full" /></UFormField>
      </div>
      <UButton type="submit" size="xl" block :loading="busy">Ouvrir la préparation</UButton>
    </form>
    <p v-else class="text-muted">Aucune saison en préparation.</p>
  </div>
  <UAlert v-if="error" color="error" variant="subtle" :description="error" class="mt-3 max-w-xl" />

  <UModal v-model:open="confirming" :title="`Activer la saison ${seasons?.preparation?.label} ?`" description="Sans retour possible.">
    <template #body>
      <ul class="list-disc space-y-1 pl-5 text-sm">
        <li>La saison {{ seasons?.active?.label }} est close et disparaît de l’application ; son historique reste enregistré.</li>
        <li>Seuls les créneaux validés serviront : {{ slots?.approved }}.</li>
        <li v-if="pending">Créneaux en attente ou refusés, ignorés : {{ pending }}.</li>
        <li>Les feuilles de présence restent vides tant que les inscrits ne sont pas importés de Peps’up.</li>
      </ul>
    </template>
    <template #footer>
      <UButton variant="outline" color="neutral" size="xl" class="flex-1 justify-center" @click="confirming = false">Annuler</UButton>
      <UButton color="error" size="xl" class="flex-1 justify-center" @click="activate">Activer</UButton>
    </template>
  </UModal>
</template>
