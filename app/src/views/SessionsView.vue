<script setup lang="ts">
import FollowedTag from '../FollowedTag.vue'
import PageHead from '../PageHead.vue'
import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'
import { slotTime } from '../activity'
import { callState, dues, isMissing, localDate, monday, occurrences, RECENT_WEEKS, upcoming } from '../call/call'
import CancelDialog from '../CancelDialog.vue'
import { isClosed } from '../calendar'
import { db, isWeekly } from '../db/schema'
import { useSession } from '../stores/session'
import { useLive } from '../useLive'

// `home` : affiché à l'accueil de qui n'a qu'une activité, sans retour.
const props = defineProps<{ home?: string }>()
const activityId = props.home ?? (useRoute().params.activityId as string)
const today = localDate()
const thisWeek = monday(today)
const session = useSession()
const canWrite = computed(() => session.canWrite(activityId))
const followed = computed(() => session.isFollowed(activityId))
const weeks = ref(RECENT_WEEKS)

const { data } = useLive(() => weeks.value, async (span) => {
  const activity = await db.activities.get(activityId)
  const slots = await db.slots.where('activityId').equals(activityId).toArray()
  const sessions = await db.sessions.where('slotId').anyOf(slots.map((s) => s.id)).toArray()
  const marks = await db.attendances.where('sessionId').anyOf(sessions.map((s) => s.id)).toArray()
  const calendar = await db.calendar.get('current')
  const closed = (slot: typeof slots[number], date: string) => isClosed(date, slot, activity, calendar)
  const find = (slotId: string, date: string) => sessions.find((s) => s.slotId === slotId && s.date === date)
  // Annulations et rattrapages à venir en tête, les plus lointains d'abord : la liste reste dans l'ordre des dates.
  const ahead = sessions.filter((s) => s.date > today && (s.cancelledAt || s.makesUpSessionId))
    .flatMap((s) => slots.filter((slot) => slot.id === s.slotId).map((slot) => ({ slot, date: s.date })))
    .sort((a, b) => b.date.localeCompare(a.date) || (a.slot.startTime ?? '').localeCompare(b.slot.startTime ?? ''))
  const cancellable = upcoming(slots, today, 8, closed).filter((o) => !find(o.slot.id, o.date)?.cancelledAt)
  const items = [...ahead, ...occurrences(slots, sessions, today, span, closed)].map(({ slot, date }) => {
    const session = find(slot.id, date)
    const own = marks.filter((m) => m.sessionId === session?.id && m.status !== null)
    return {
      slot, date,
      present: own.filter((m) => m.status === 'present').length,
      absent: own.filter((m) => m.status === 'absent').length,
      makeUp: Boolean(session?.makesUpSessionId),
      state: callState(session, own),
      missing: isMissing(slot, date, session, today),
      reason: session?.cancelReason ?? '',
    }
  })
  // La séance du jour se choisit aussi, avant la suite.
  const current = occurrences(slots, sessions, today, 1, closed)
    .filter((o) => !isWeekly(o.slot) && o.date === today && !find(o.slot.id, o.date)?.cancelledAt)
  const enrollments = await db.enrollments.where('slotId').anyOf(slots.map((s) => s.id)).toArray()
  return { activity, items, cancellable: [...current, ...cancellable], due: dues(slots, sessions, marks, enrollments) }
})

const STATES = {
  done: { label: 'Terminé', color: 'success' as const, icon: 'i-lucide-circle-check' },
  started: { label: 'En cours', color: 'warning' as const, icon: 'i-lucide-pencil' },
  todo: { label: 'À faire', color: 'neutral' as const, icon: 'i-lucide-circle-dashed' },
  cancelled: { label: 'Annulée', color: 'neutral' as const, icon: 'i-lucide-ban' },
}
const MISSING = { label: 'Manquant', color: 'error' as const, icon: 'i-lucide-triangle-alert' }
/** Un appel passé sans aucune saisie manque ; commencé, il n'est pas terminé. */
function badge(state: keyof typeof STATES, missing: boolean) {
  if (!missing) return STATES[state]
  return state === 'todo' ? MISSING : { ...STATES.started, label: 'Non terminé' }
}
const longDate = (date: string) =>
  new Date(`${date}T12:00:00`).toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' })
const weekDate = (date: string) => new Date(`${date}T12:00:00`).toLocaleDateString('fr-FR', { day: 'numeric', month: 'long' })
const items = computed(() => data.value?.items ?? [])
const due = computed(() => data.value?.due ?? [])
const cancellable = computed(() => (data.value?.cancellable ?? []).map((o) => ({
  slotId: o.slot.id, date: o.date,
  label: `${longDate(o.date)} · ${o.slot.startTime ?? ''}${o.slot.label ? ` · ${o.slot.label}` : ''}`,
})))
</script>

<template>
  <PageHead :to="home ? undefined : { name: 'activities' }" label="Accueil" :title="data?.activity?.name" :subtitle="followed ? 'Suivie · lecture seule' : undefined">
    <component :is="home ? 'h2' : 'h1'" v-if="data?.activity" class="text-xl font-bold sm:text-2xl">{{ data.activity.name }}</component>
    <p v-if="data?.activity && followed" class="text-sm text-muted"><FollowedTag /> · lecture seule</p>
  </PageHead>
  <p v-if="data && !data.activity">Activité introuvable.</p>
  <template v-else-if="data">
    <p class="mb-3 text-sm text-muted">Les jours sans séance (vacances, jours fériés) ne sont pas listés.</p>
    <CancelDialog v-if="canWrite && cancellable.length" :options="cancellable">
      <UButton variant="outline" icon="i-lucide-ban" class="mb-3">Déclarer une annulation</UButton>
    </CancelDialog>
    <section v-if="due.length" class="mb-4 rounded-xl border border-warning/40 bg-warning/10 px-3 py-2">
      <h2 class="text-sm font-semibold">À rattraper ({{ due.length }})</h2>
      <ul>
        <li v-for="d in due" :key="`${d.slot.id}|${d.date}|${d.enrollment?.id}`">
          <RouterLink :to="{ name: 'call', params: { activityId, slotId: d.slot.id, date: d.date } }"
            class="flex min-h-11 items-center justify-between gap-2 text-sm focus-visible:outline-2 focus-visible:outline-primary">
            <span class="min-w-0 py-1">
              <template v-if="d.enrollment">{{ d.enrollment.firstName }} {{ d.enrollment.lastName }} · semaine du {{ weekDate(d.date) }}</template>
              <span v-else class="block first-letter:uppercase">{{ longDate(d.date) }}</span>
            </span>
            <UIcon name="i-lucide-chevron-right" class="size-4 shrink-0 text-muted" />
          </RouterLink>
        </li>
      </ul>
    </section>
    <p v-if="items.length === 0">Aucune séance.</p>
    <ul class="grid grid-cols-1 gap-2">
      <li v-for="s in items" :key="`${s.slot.id}|${s.date}`">
        <RouterLink :to="{ name: 'call', params: { activityId, slotId: s.slot.id, date: s.date } }"
          class="flex min-h-16 items-center gap-3 rounded-xl border border-default bg-default px-3 py-2 active:scale-[.99] focus-visible:outline-2 focus-visible:outline-primary">
          <span class="min-w-0 flex-1">
            <strong class="block font-semibold first-letter:uppercase">
              <template v-if="isWeekly(s.slot)">{{ s.date === thisWeek ? 'Cette semaine' : `Semaine du ${weekDate(s.date)}` }}</template>
              <template v-else>{{ s.date === today ? "Aujourd'hui" : longDate(s.date) }}</template>
            </strong>
            <span class="block truncate text-sm text-muted">
              {{ slotTime(s.slot) }}<template v-if="s.slot.label"> · {{ s.slot.label }}</template><template v-if="s.makeUp"> · rattrapage</template>
              <template v-if="s.state === 'cancelled'"><template v-if="s.reason"> · {{ s.reason }}</template></template>
              <template v-else-if="s.state !== 'todo'"> · {{ s.present }} P, {{ s.absent }} A</template>
            </span>
          </span>
          <UBadge variant="subtle" :color="badge(s.state, s.missing).color" :icon="badge(s.state, s.missing).icon">
            {{ badge(s.state, s.missing).label }}
          </UBadge>
          <UIcon name="i-lucide-chevron-right" class="size-5 shrink-0 text-muted" />
        </RouterLink>
      </li>
    </ul>
    <UButton variant="ghost" color="neutral" class="mt-2 w-full justify-center" @click="weeks += 8">
      Séances plus anciennes
    </UButton>
  </template>
</template>
