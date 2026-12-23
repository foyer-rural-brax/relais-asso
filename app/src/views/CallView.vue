<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'
import { localDate, markAllPresent, restoreSession, sheet, toggle, validate } from '../call/call'
import CancelDialog from '../CancelDialog.vue'
import { db } from '../db/schema'
import { useSession } from '../stores/session'
import { useLive } from '../useLive'

const route = useRoute()
const activityId = route.params.activityId as string
const canWrite = computed(() => useSession().canWrite(activityId))
const slotId = route.params.slotId as string
const date = route.params.date as string
// L'adresse peut être saisie à la main. Une séance à venir n'a pas d'appel : on peut seulement l'annuler.
const validDate = /^\d{4}-\d{2}-\d{2}$/.test(date)
const future = date > localDate()
const longDate = new Date(`${date}T12:00:00`)
  .toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })
const error = ref('')

const { data: activity } = useLive(() => null, async () => ({
  row: await db.activities.get(activityId),
  slot: await db.slots.get(slotId),
}))

const { data: current } = useLive(() => null, async () => {
  // Pas de crypto.subtle ici : une attente hors Dexie ferait perdre à liveQuery le suivi des écritures.
  const row = await db.sessions.where('slotId').equals(slotId).filter((x) => x.date === date).first()
  const [enrollments, attendances] = await Promise.all([
    db.enrollments.where('slotId').equals(slotId).toArray(),
    row ? db.attendances.where('sessionId').equals(row.id).toArray() : [],
  ])
  return {
    lines: sheet(enrollments, attendances), validated: Boolean(row?.validatedAt),
    cancelled: Boolean(row?.cancelledAt), reason: row?.cancelReason ?? '',
  }
})

const counts = computed(() => {
  const lines = current.value?.lines ?? []
  return {
    present: lines.filter((l) => l.present === true).length,
    absent: lines.filter((l) => l.present === false).length,
    unknown: lines.filter((l) => l.present === null).length,
  }
})

const STATES = {
  present: { label: 'Présent', icon: 'i-lucide-check', row: 'border-success/40 bg-success/10', pill: 'bg-success text-inverted' },
  absent: { label: 'Absent', icon: 'i-lucide-x', row: 'border-error/40 bg-error/10', pill: 'bg-error text-inverted' },
  unknown: { label: 'Non renseigné', icon: 'i-lucide-minus', row: 'border-default bg-default', pill: 'bg-elevated text-muted' },
}
const stateOf = (present: boolean | null) => STATES[present === null ? 'unknown' : present ? 'present' : 'absent']
const tiles = computed(() => [
  { label: 'présents', value: counts.value.present, color: 'text-success' },
  { label: 'absents', value: counts.value.absent, color: 'text-error' },
  { label: 'non renseignés', value: counts.value.unknown, color: 'text-muted' },
])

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
  <UButton :to="{ name: 'sessions', params: { activityId } }" variant="link" color="neutral" icon="i-lucide-arrow-left" class="-ml-2">
    Séances
  </UButton>
  <p v-if="!validDate || (activity && (!activity.row || activity.slot?.activityId !== activityId))">Séance introuvable.</p>
  <template v-else-if="activity">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
      <div>
        <h1 class="text-xl font-bold sm:text-2xl">{{ activity.row?.name }}</h1>
        <p class="text-sm text-muted first-letter:uppercase">{{ longDate }} · {{ activity.slot?.startTime }} {{ activity.slot?.label }}</p>
      </div>
      <UBadge v-if="current?.lines.length && !current.cancelled && !future" size="lg" variant="subtle" :color="current.validated ? 'success' : 'neutral'"
        :icon="current.validated ? 'i-lucide-circle-check' : 'i-lucide-pencil'">
        {{ current.validated ? 'Appel terminé' : 'Appel en cours' }}<template v-if="!canWrite"> · lecture seule</template>
      </UBadge>
    </div>
    <template v-if="current">
        <UAlert v-if="current.cancelled" color="neutral" variant="subtle" icon="i-lucide-ban" title="Séance annulée"
          :description="current.reason || 'Aucun appel attendu.'" class="mb-3" />
        <UButton v-if="current.cancelled && canWrite" size="xl" variant="outline" icon="i-lucide-undo-2"
          @click="save(() => restoreSession(slotId, date))">
          Rétablir la séance
        </UButton>
        <template v-if="current.cancelled" />
        <p v-else-if="future">Séance à venir : l’appel se fera le jour même.</p>
        <p v-else-if="current.lines.length === 0">Aucun inscrit sur ce créneau.</p>
        <template v-else>
          <dl class="mb-3 grid grid-cols-3 divide-x divide-default rounded-xl border border-default bg-default py-2 text-center" aria-live="polite">
            <div v-for="t in tiles" :key="t.label" class="flex flex-col-reverse px-1">
              <dt class="text-xs text-muted">{{ t.label }}</dt>
              <dd class="text-2xl font-bold tabular-nums" :class="t.color">{{ t.value }}</dd>
            </div>
          </dl>
          <ul class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
            <li v-for="l in current.lines" :key="l.enrollment.id">
              <button type="button" :disabled="!canWrite" @click="save(() => toggle(slotId, date, l.enrollment.id))"
                class="flex min-h-14 w-full items-center gap-3 rounded-xl border px-3 py-2 text-left transition active:scale-[.98] focus-visible:outline-2 focus-visible:outline-primary"
                :class="stateOf(l.present).row">
                <UAvatar :alt="`${l.enrollment.firstName} ${l.enrollment.lastName}`" size="md" />
                <span class="min-w-0 flex-1 truncate">
                  {{ l.enrollment.firstName }} <strong class="font-semibold">{{ l.enrollment.lastName }}</strong>
                </span>
                <span class="flex size-9 shrink-0 items-center justify-center rounded-full" :class="stateOf(l.present).pill">
                  <UIcon :name="stateOf(l.present).icon" class="size-5" />
                  <span class="sr-only">{{ stateOf(l.present).label }}</span>
                </span>
              </button>
            </li>
          </ul>
          <UAlert v-if="error" color="error" variant="subtle" :description="error" class="mt-3" />
          <div v-if="canWrite"
            class="sticky bottom-0 -mx-3 mt-3 border-t border-default bg-default/95 px-3 py-2 backdrop-blur pb-[calc(.5rem+env(safe-area-inset-bottom))] sm:-mx-4 sm:px-4">
            <div class="flex justify-center gap-2">
              <UButton size="xl" variant="outline" icon="i-lucide-check-check" class="min-h-12 flex-1 justify-center sm:max-w-60"
                @click="save(() => markAllPresent(slotId, date, current!.lines.map((l) => l.enrollment.id)))">
                Tous présents
              </UButton>
              <UButton v-if="!current.validated" size="xl" class="min-h-12 flex-1 justify-center sm:max-w-60"
                @click="save(() => validate(slotId, date, current!.lines))">
                Valider l'appel
              </UButton>
            </div>
            <p v-if="!current.validated && counts.unknown" class="mt-1 text-center text-xs text-muted">
              Les non renseignés seront notés absents.
            </p>
          </div>
        </template>
        <UAlert v-if="error && (current.cancelled || future)" color="error" variant="subtle" :description="error" class="mt-3" />
        <CancelDialog v-if="canWrite && !current.cancelled"
          :options="[{ slotId, date, label: `${longDate} · ${activity.slot?.startTime}` }]">
          <UButton variant="ghost" color="neutral" icon="i-lucide-ban" class="mt-3">La séance n’a pas lieu</UButton>
        </CancelDialog>
    </template>
  </template>
</template>
