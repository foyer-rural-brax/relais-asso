<script setup lang="ts">
import FollowedTag from '../FollowedTag.vue'
import PageHead from '../PageHead.vue'
import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'
import { localDate, markAll, markAllPresent, monday, restoreSession, setStatus, sheet, toggle, validate, type Line } from '../call/call'
import CancelDialog from '../CancelDialog.vue'
import GuestList from '../GuestList.vue'
import { db, isWeekly, type Status } from '../db/schema'
import LessonDialog from '../LessonDialog.vue'
import MakeUpDialog from '../MakeUpDialog.vue'
import { useSession } from '../stores/session'
import { useSync } from '../stores/sync'
import { useLive } from '../useLive'

const route = useRoute()
const activityId = route.params.activityId as string
const session = useSession()
const canWrite = computed(() => session.canWrite(activityId))
const followed = computed(() => session.isFollowed(activityId))
const slotId = route.params.slotId as string
const date = route.params.date as string
// L'adresse peut être saisie à la main. Une séance à venir n'a pas d'appel : on peut seulement l'annuler.
const validDate = /^\d{4}-\d{2}-\d{2}$/.test(date)
const future = date > localDate()
const format = (day: string) =>
  new Date(`${day}T12:00:00`).toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })
const longDate = format(date)
const error = ref('')
// Ce qu'un autre appareil a pointé entre-temps.
void useSync().run()

const { data: activity } = useLive(() => null, async () => ({
  row: await db.activities.get(activityId),
  slot: await db.slots.get(slotId),
  calendar: await db.calendar.get('current'),
}))
const weekly = computed(() => isWeekly(activity.value?.slot))
const heading = computed(() => (weekly.value
  ? `Semaine du ${new Date(`${date}T12:00:00`).toLocaleDateString('fr-FR', { day: 'numeric', month: 'long', year: 'numeric' })}`
  : `${longDate} · ${activity.value?.slot?.startTime}`))

const { data: current } = useLive(() => null, async () => {
  // Pas de crypto.subtle ici : une attente hors Dexie ferait perdre à liveQuery le suivi des écritures.
  const sessions = await db.sessions.where('slotId').equals(slotId).toArray()
  const row = sessions.find((x) => x.date === date)
  const [enrollments, attendances, guests] = await Promise.all([
    db.enrollments.where('slotId').equals(slotId).toArray(),
    row ? db.attendances.where('sessionId').equals(row.id).toArray() : [],
    row ? db.guests.where('sessionId').equals(row.id).toArray() : [],
  ])
  return {
    id: row?.id, guests, lines: sheet(enrollments, attendances), validated: Boolean(row?.validatedAt),
    cancelled: Boolean(row?.cancelledAt), reason: row?.cancelReason ?? '', toMakeUp: Boolean(row?.toMakeUp),
    makeUp: row && sessions.find((x) => x.makesUpSessionId === row.id && !x.cancelledAt)?.date,
    origin: sessions.find((x) => x.id === row?.makesUpSessionId)?.date,
  }
})

const counts = computed(() => {
  const count = (status: Status | null) => (current.value?.lines ?? []).filter((l) => l.status === status).length
  return {
    present: count('present'), absent: count('absent'), unknown: count(null),
    noClass: count('no_class'), cancelled: count('cancelled'),
  }
})

const STATES = {
  present: { label: 'Présent', icon: 'i-lucide-check', row: 'border-success/40 bg-success/10', pill: 'bg-success text-inverted' },
  absent: { label: 'Absent', icon: 'i-lucide-x', row: 'border-error/40 bg-error/10', pill: 'bg-error text-inverted' },
  no_class: { label: 'Pas de cours', icon: 'i-lucide-calendar-off', row: 'border-default bg-elevated', pill: 'bg-inverted text-inverted' },
  cancelled: { label: 'Cours annulé', icon: 'i-lucide-ban', row: 'border-warning/40 bg-warning/10', pill: 'bg-warning text-inverted' },
  unknown: { label: 'Non renseigné', icon: 'i-lucide-minus', row: 'border-default bg-default', pill: 'bg-elevated text-muted' },
}
const stateOf = (status: Status | null) => STATES[status ?? 'unknown']
/** Date abrégée de la séance, à côté du nom quand le haut de la page a défilé. */
const barDate = new Date(`${date}T12:00:00`).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' })
const shortDate = (day: string) => new Date(`${day}T12:00:00`).toLocaleDateString('fr-FR', { day: 'numeric', month: 'long' })
function note(l: Line): string {
  if (l.status === 'no_class') return 'Pas de cours'
  if (l.status !== 'cancelled') return ''
  return l.madeUpOn ? `Annulé, rattrapé le ${shortDate(l.madeUpOn)}` : 'Annulé, à rattraper'
}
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

const edited = ref<Line>()
// Toucher un cours annulé ou sans cours ouvre le détail : un toucher de trop n'efface rien.
function touch(line: Line) {
  if (line.status === 'no_class' || line.status === 'cancelled') edited.value = line
  else void save(() => toggle(slotId, date, line.enrollment.id))
}
function saveLesson(status: Status | null, madeUpOn: string | null) {
  const id = edited.value!.enrollment.id
  edited.value = undefined
  void save(() => setStatus(slotId, date, id, status, madeUpOn))
}
const unmarked = () => current.value!.lines.filter((l) => l.status === null).map((l) => l.enrollment.id)
const allPresent = () => markAllPresent(slotId, date, current.value!.lines
  .filter((l) => l.status !== 'no_class' && l.status !== 'cancelled').map((l) => l.enrollment.id))

// La semaine en cours n'est pas finie : valider tôt noterait absents des élèves pas encore vus.
const confirming = ref(false)
const terminate = () => save(() => validate(slotId, date, current.value!.lines))
function askValidation() {
  if (weekly.value && date === monday(localDate()) && counts.value.unknown) confirming.value = true
  else void terminate()
}
</script>

<template>
  <PageHead :to="{ name: 'sessions', params: { activityId } }" :label="session.soleActivity === activityId ? 'Accueil' : 'Séances'"
    :title="validDate && activity?.row && activity.slot?.activityId === activityId ? `${activity.row.name} · ${barDate}` : undefined"
    :subtitle="followed ? 'Suivie · lecture seule' : undefined">
    <div v-if="validDate && activity?.row && activity.slot?.activityId === activityId"
      class="mb-3 flex flex-wrap items-center justify-between gap-2">
      <div>
        <h1 class="text-xl font-bold sm:text-2xl">{{ activity.row?.name }}</h1>
        <p v-if="followed" class="text-sm text-muted"><FollowedTag /> · lecture seule</p>
        <p class="text-sm text-muted first-letter:uppercase">{{ heading }} {{ activity.slot?.label }}</p>
        <p v-if="current?.origin" class="text-sm font-semibold text-primary">Rattrapage de la séance du {{ shortDate(current.origin) }}</p>
      </div>
      <UBadge v-if="current?.lines.length && !current.cancelled && !future" size="lg" variant="subtle" :color="current.validated ? 'success' : 'neutral'"
        :icon="current.validated ? 'i-lucide-circle-check' : 'i-lucide-pencil'">
        {{ current.validated ? 'Feuille terminée' : 'Feuille en cours' }}<template v-if="!canWrite && !followed"> · lecture seule</template>
      </UBadge>
    </div>
  </PageHead>
  <p v-if="!validDate || (activity && (!activity.row || activity.slot?.activityId !== activityId))">Séance introuvable.</p>
  <template v-else-if="activity">
    <template v-if="current">
        <template v-if="current.cancelled">
          <UAlert color="neutral" variant="subtle" icon="i-lucide-ban" title="Séance annulée"
            :description="current.reason || 'Aucune feuille de présence attendue.'" class="mb-3" />
          <p v-if="current.makeUp" class="mb-3">
            <UButton :to="{ name: 'call', params: { activityId, slotId, date: current.makeUp } }" variant="link" class="px-0">
              Rattrapée le {{ shortDate(current.makeUp) }}
            </UButton>
          </p>
          <p v-else-if="current.toMakeUp" class="mb-3 font-semibold">À rattraper.</p>
          <div v-if="canWrite && !current.makeUp" class="flex flex-wrap gap-2">
            <MakeUpDialog v-if="current.toMakeUp && activity.row && activity.slot" :activity="activity.row" :slot="activity.slot"
              :calendar="activity.calendar" :cancelled="{ id: current.id!, date }" />
            <UButton size="xl" variant="outline" icon="i-lucide-undo-2" @click="save(() => restoreSession(slotId, date))">
              Rétablir la séance
            </UButton>
          </div>
        </template>
        <p v-else-if="future">Séance à venir : sa feuille de présence se remplira à partir du jour même.</p>
        <template v-else-if="current.lines.length === 0">
          <p>Aucun inscrit sur ce créneau.</p>
          <GuestList :slot-id="slotId" :date="date" :guests="current.guests" :can-write="canWrite" />
        </template>
        <template v-else>
          <dl class="mb-3 grid grid-cols-3 divide-x divide-default rounded-xl border border-default bg-default py-2 text-center" aria-live="polite">
            <div v-for="t in tiles" :key="t.label" class="flex flex-col-reverse px-1">
              <dt class="text-xs text-muted">{{ t.label }}</dt>
              <dd class="text-2xl font-bold tabular-nums" :class="t.color">{{ t.value }}</dd>
            </div>
          </dl>
          <p v-if="counts.noClass || counts.cancelled" class="-mt-2 mb-3 text-center text-xs text-muted">
            {{ counts.noClass }} sans cours · {{ counts.cancelled }} annulé(s)
          </p>
          <ul class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
            <li v-for="l in current.lines" :key="l.enrollment.id" class="flex gap-1">
              <button type="button" :disabled="!canWrite" @click="touch(l)"
                class="flex min-h-14 min-w-0 flex-1 items-center gap-3 rounded-xl border px-3 py-2 text-left transition active:scale-[.98] focus-visible:outline-2 focus-visible:outline-primary"
                :class="stateOf(l.status).row">
                <UAvatar :alt="`${l.enrollment.firstName} ${l.enrollment.lastName}`" size="md" />
                <span class="min-w-0 flex-1">
                  <span class="block truncate">{{ l.enrollment.firstName }} <strong class="font-semibold">{{ l.enrollment.lastName }}</strong></span>
                  <span v-if="note(l)" class="block text-xs text-muted">{{ note(l) }}</span>
                </span>
                <span class="flex size-9 shrink-0 items-center justify-center rounded-full" :class="stateOf(l.status).pill">
                  <UIcon :name="stateOf(l.status).icon" class="size-5" />
                  <span class="sr-only">{{ stateOf(l.status).label }}</span>
                </span>
              </button>
              <UButton v-if="weekly && canWrite" variant="ghost" color="neutral" icon="i-lucide-ellipsis-vertical" class="min-w-11 justify-center"
                :aria-label="`Autres états pour ${l.enrollment.firstName} ${l.enrollment.lastName}`" @click="edited = l" />
            </li>
          </ul>
          <UButton v-if="weekly && canWrite && counts.unknown" variant="ghost" color="neutral" icon="i-lucide-ban" class="mt-3"
            @click="save(() => markAll(slotId, date, unmarked(), 'cancelled'))">
            Annuler les cours non renseignés
          </UButton>
          <GuestList :slot-id="slotId" :date="date" :guests="current.guests" :can-write="canWrite" />
          <UAlert v-if="error" color="error" variant="subtle" :description="error" class="mt-3" />
          <div v-if="canWrite"
            class="sticky bottom-0 -mx-3 mt-3 border-t border-default bg-default/95 px-3 py-2 backdrop-blur pb-[calc(.5rem+env(safe-area-inset-bottom))] sm:-mx-4 sm:px-4">
            <div class="flex justify-center gap-2">
              <UButton size="xl" variant="outline" icon="i-lucide-check-check" class="min-h-12 flex-1 justify-center sm:max-w-60"
                @click="save(allPresent)">
                Tous présents
              </UButton>
              <UButton v-if="!current.validated" size="xl" class="min-h-12 flex-1 justify-center sm:max-w-60" @click="askValidation">
                Valider la feuille
              </UButton>
            </div>
            <p v-if="!current.validated && counts.unknown" class="mt-1 text-center text-xs text-muted">
              Les non renseignés seront notés absents.
            </p>
          </div>
        </template>
        <UAlert v-if="error && (current.cancelled || future)" color="error" variant="subtle" :description="error" class="mt-3" />
        <CancelDialog v-if="canWrite && !weekly && !current.cancelled" :options="[{ slotId, date, label: heading }]">
          <UButton variant="ghost" color="neutral" icon="i-lucide-ban" class="mt-3">La séance n’a pas lieu</UButton>
        </CancelDialog>
        <LessonDialog :line="edited" :validated="current.validated" @close="edited = undefined" @save="saveLesson" />
        <UModal v-model:open="confirming" title="La semaine n’est pas finie"
          :description="`${counts.unknown} élève(s) non renseigné(s) seront notés absents.`">
          <template #footer>
            <UButton variant="outline" color="neutral" size="xl" class="flex-1 justify-center" @click="confirming = false">Attendre</UButton>
            <UButton size="xl" class="flex-1 justify-center" @click="confirming = false; terminate()">Valider quand même</UButton>
          </template>
        </UModal>
    </template>
  </template>
</template>
