<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { localDate, markAllPresent, propose, sheet, toggle, validate } from '../call/call'
import { db } from '../db/schema'
import { useSession } from '../stores/session'
import { useLive } from '../useLive'

const DAYS = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche']
const route = useRoute()
const activityId = route.params.activityId as string
const canWrite = computed(() => useSession().canWrite(activityId))
const today = localDate()
const slotId = ref('')
const date = ref('')
const error = ref('')

const { data: activity } = useLive(() => null, async () => ({
  row: await db.activities.get(activityId),
  slots: (await db.slots.where('activityId').equals(activityId).toArray())
    .sort((a, b) => a.weekday - b.weekday || a.startTime.localeCompare(b.startTime)),
}))

watch(activity, (a) => {
  if (slotId.value || !a) return
  const proposal = propose(a.slots, today)
  if (proposal) ({ slotId: slotId.value, date: date.value } = proposal)
})

const validDate = computed(() => date.value !== '' && date.value <= today)
const { data: call } = useLive(
  () => [slotId.value, validDate.value ? date.value : ''] as const,
  async ([slot, day]) => {
    if (!slot || !day) return null
    // Pas de crypto.subtle ici : une attente hors Dexie ferait perdre à liveQuery le suivi des écritures.
    const row = await db.sessions.where('slotId').equals(slot).filter((x) => x.date === day).first()
    const [enrollments, attendances] = await Promise.all([
      db.enrollments.where('slotId').equals(slot).toArray(),
      row ? db.attendances.where('sessionId').equals(row.id).toArray() : [],
    ])
    // La clé évite d'agir sur la feuille précédente pendant qu'on change de date.
    return { key: `${slot}|${day}`, lines: sheet(enrollments, attendances), validated: Boolean(row?.validatedAt) }
  },
)
const current = computed(() => (call.value?.key === `${slotId.value}|${date.value}` ? call.value : null))

const counts = computed(() => {
  const lines = current.value?.lines ?? []
  return {
    present: lines.filter((l) => l.present === true).length,
    absent: lines.filter((l) => l.present === false).length,
    unknown: lines.filter((l) => l.present === null).length,
  }
})

function label(present: boolean | null): string {
  if (present === null) return 'Non renseigné'
  return present ? 'Présent' : 'Absent'
}
const plural = (n: number, word: string) => `${n} ${word}${n > 1 ? 's' : ''}`

async function save(action: () => Promise<void>) {
  error.value = ''
  try {
    await action()
  } catch (e) {
    error.value = `Saisie non enregistrée : ${e instanceof Error ? e.message : String(e)}`
  }
}
</script>

<template>
  <RouterLink :to="{ name: 'activities' }" class="back">← Mes activités</RouterLink>
  <p v-if="activity && !activity.row">Activité introuvable.</p>
  <template v-else-if="activity">
    <h1>{{ activity.row?.name }}</h1>
    <p v-if="activity.slots.length === 0">Aucun créneau pour cette activité.</p>
    <template v-else>
      <div class="pickers">
        <label v-if="activity.slots.length > 1">Créneau
          <select v-model="slotId">
            <option v-for="s in activity.slots" :key="s.id" :value="s.id">
              {{ DAYS[s.weekday - 1] }} {{ s.startTime }} {{ s.label }}
            </option>
          </select>
        </label>
        <label>Date de la séance <input v-model="date" type="date" :max="today" /></label>
      </div>
      <p v-if="!validDate" class="error" role="alert">Choisissez une date passée ou celle du jour.</p>
      <template v-else-if="current">
        <p v-if="current.lines.length === 0">Aucun inscrit sur ce créneau.</p>
        <template v-else>
          <div class="summary">
          <p class="counts" aria-live="polite">
            {{ plural(counts.present, 'présent') }} • {{ plural(counts.absent, 'absent') }} •
            {{ plural(counts.unknown, 'non renseigné') }}
          </p>
          <p>
            <strong :class="{ done: current.validated }">{{ current.validated ? '✓ Appel terminé' : 'Appel en cours' }}</strong>
            <template v-if="!canWrite"> · lecture seule</template>
          </p>
          </div>
          <button v-if="canWrite" type="button" class="secondary"
            @click="save(() => markAllPresent(slotId, date, current!.lines.map((l) => l.enrollment.id)))">
            Tous présents
          </button>
          <ul class="lines">
            <li v-for="l in current.lines" :key="l.enrollment.id">
              <button type="button" class="line" :class="l.present === null ? 'unknown' : l.present ? 'present' : 'absent'"
                :disabled="!canWrite" @click="save(() => toggle(slotId, date, l.enrollment.id))">
                <span>{{ l.enrollment.lastName }} {{ l.enrollment.firstName }}</span>
                <span class="state">{{ l.present === null ? '–' : l.present ? '✓' : '✕' }} {{ label(l.present) }}</span>
              </button>
            </li>
          </ul>
          <p v-if="error" class="error" role="alert">{{ error }}</p>
          <div v-if="canWrite && !current.validated" class="footer">
            <button type="button" class="primary" @click="save(() => validate(slotId, date, current!.lines))">
              Valider l'appel
            </button>
            <small v-if="counts.unknown">Les non renseignés seront notés absents.</small>
          </div>
        </template>
      </template>
    </template>
  </template>
</template>

<style scoped>
.back { display: inline-block; padding: .5rem 0; color: #1f6f5c; }
.pickers { display: flex; flex-wrap: wrap; gap: .75rem; }
.pickers label { display: grid; gap: .25rem; flex: 1 1 14rem; max-width: 20rem; }
.pickers select, .pickers input { font: inherit; min-height: 44px; min-width: 0; }
.counts { font-weight: 600; }
.done { color: #1f6f5c; }
button { font: inherit; min-height: 44px; border-radius: .5rem; cursor: pointer; }
button:disabled { cursor: default; }
.secondary, .primary { width: 100%; max-width: 24rem; border: 2px solid #1f6f5c; }
.secondary { background: #fff; color: #1f6f5c; }
.primary { background: #1f6f5c; color: #fff; }
.lines { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(18rem, 100%), 1fr)); gap: .5rem; padding: 0; list-style: none; }
.line { display: flex; justify-content: space-between; align-items: center; gap: .5rem; width: 100%; height: 100%; padding: .5rem .75rem; border: 1px solid; text-align: left; color: #1c1c1c; }
.state { white-space: nowrap; font-size: .9rem; }
.present { background: #e3f4e8; border-color: #2e7d4f; }
.absent { background: #fde8e8; border-color: #b3261e; }
.unknown { background: #f0f0f0; border-color: #9a9a9a; }
.summary p { margin: .75rem 0; }
.footer { position: sticky; bottom: 0; display: grid; justify-items: center; gap: .25rem; padding: .75rem 0 calc(.75rem + env(safe-area-inset-bottom)); background: #fff; }
@media (max-width: 600px) {
  .back { padding: .25rem 0; }
  h1 { font-size: 1.25rem; margin: .25rem 0 .5rem; }
  .pickers { gap: .5rem; }
  .pickers label { flex: 1 1 9rem; font-size: .85rem; }
  .summary { display: flex; flex-wrap: wrap; justify-content: space-between; gap: .125rem .75rem; margin: .5rem 0; font-size: .9rem; }
  .summary p { margin: 0; }
  .lines { gap: .375rem; margin: .5rem 0; }
  .footer { padding: .5rem 0 calc(.5rem + env(safe-area-inset-bottom)); }
}
</style>
