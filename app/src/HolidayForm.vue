<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { slotName } from './activity'
import type { Activity, Slot } from './db/schema'
import { saveHolidays } from './holidays'
import { useSync } from './stores/sync'

const props = defineProps<{ activity: Activity; slots: Slot[] }>()
const sync = useSync()

// Trois choix par créneau : les listes n'acceptent pas null comme valeur.
type Choice = 'inherit' | 'open' | 'closed'
const CHOICES = [
  { value: 'inherit', label: 'Comme l’activité' },
  { value: 'open', label: 'Séances maintenues' },
  { value: 'closed', label: 'Pas de séance' },
]
const toChoice = (v: boolean | null | undefined): Choice => (v === true ? 'open' : v === false ? 'closed' : 'inherit')
const toValue = (c: Choice) => (c === 'inherit' ? null : c === 'open')

const weekly = computed(() => props.activity.recurrence === 'weekly')
const open = ref(false)
const saving = ref(false)
const error = ref('')
const activity = reactive({ school: false, public: false })
const slots = ref<{ id: string; name: string; school: Choice; public: Choice }[]>([])

// Recopie à l'ouverture seulement : une synchronisation ne doit pas écraser une saisie en cours.
watch(open, (value) => {
  if (!value) return
  error.value = ''
  activity.school = Boolean(props.activity.runsSchoolHolidays)
  activity.public = Boolean(props.activity.runsPublicHolidays)
  slots.value = props.slots.map((s) => ({
    id: s.id, name: slotName(s), school: toChoice(s.runsSchoolHolidays), public: toChoice(s.runsPublicHolidays),
  }))
})

async function save() {
  saving.value = true
  error.value = ''
  try {
    await saveHolidays({
      activityId: props.activity.id,
      runsSchoolHolidays: activity.school,
      runsPublicHolidays: activity.public,
      slots: slots.value.map((s) => ({ id: s.id, runsSchoolHolidays: toValue(s.school), runsPublicHolidays: toValue(s.public) })),
    })
    open.value = false
    void sync.run()
  } catch (e) {
    error.value = e instanceof Error ? e.message : String(e)
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <UModal v-model:open="open" title="Vacances et jours fériés" :description="props.activity.name">
    <UButton variant="outline" size="lg" icon="i-lucide-calendar-cog" :disabled="!sync.online" class="mt-2">
      Régler vacances et jours fériés
    </UButton>
    <template #body>
      <form id="holidays" class="grid gap-5" @submit.prevent="save">
        <fieldset class="grid gap-3">
          <legend class="mb-2 font-semibold">Toute l’activité</legend>
          <USwitch v-model="activity.school" size="xl" label="Séances pendant les vacances scolaires" />
          <!-- Un jour férié ne supprime pas une semaine de cours. -->
          <USwitch v-if="!weekly" v-model="activity.public" size="xl" label="Séances les jours fériés" />
        </fieldset>
        <fieldset v-for="s in (weekly ? [] : slots)" :key="s.id" class="grid gap-2 sm:grid-cols-2">
          <legend class="mb-2 font-semibold">{{ s.name }}</legend>
          <UFormField label="Vacances scolaires">
            <USelect v-model="s.school" :items="CHOICES" size="xl" class="w-full" />
          </UFormField>
          <UFormField label="Jours fériés">
            <USelect v-model="s.public" :items="CHOICES" size="xl" class="w-full" />
          </UFormField>
        </fieldset>
        <UAlert v-if="error" color="error" variant="subtle" :title="error" />
        <UAlert v-if="!sync.online" color="warning" variant="subtle" title="Hors connexion : l’enregistrement demande le réseau." />
      </form>
    </template>
    <template #footer>
      <UButton type="submit" form="holidays" size="xl" block :loading="saving" :disabled="!sync.online">Enregistrer</UButton>
    </template>
  </UModal>
  <p v-if="!sync.online" class="mt-1 text-xs text-muted">Le réglage se modifie en ligne seulement.</p>
</template>
