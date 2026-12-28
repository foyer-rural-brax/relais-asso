<script setup lang="ts">
import FollowedTag from '../FollowedTag.vue'
import PageHead from '../PageHead.vue'
import PreparationLink from '../PreparationLink.vue'
import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'
import { DAYS, members, myPart, slotName, slotTime } from '../activity'
import { runs, schoolHoliday } from '../calendar'
import ExportMembers from '../ExportMembers.vue'
import HolidayForm from '../HolidayForm.vue'
import PersonTile from '../PersonTile.vue'
import { localDate } from '../call/call'
import { db, type Slot, type TeamMember } from '../db/schema'
import { useSession } from '../stores/session'
import { useLive } from '../useLive'

const activityId = useRoute().params.activityId as string
const session = useSession()
// Affichage seulement : le serveur vérifie les droits.
const canSetHolidays = computed(() => Boolean(session.me?.isAdmin) || session.canWrite(activityId))
// Le serveur ne transmet que les activités de la personne ; ce filtre écarte un reste d'une connexion précédente.
const allowed = computed(() => Boolean(session.me?.isAdmin || session.me?.roles.some((r) => r.activityId === activityId)))

const { data } = useLive(() => null, async () => {
  const [activity, slots, team, calendar] = await Promise.all([
    db.activities.get(activityId),
    db.slots.where('activityId').equals(activityId).toArray(),
    db.team.where('activityId').equals(activityId).toArray(),
    db.calendar.get('current'),
  ])
  const enrollments = await db.enrollments.where('slotId').anyOf(slots.map((s) => s.id)).toArray()
  slots.sort((a, b) => (a.weekday ?? 0) - (b.weekday ?? 0) || (a.startTime ?? '').localeCompare(b.startTime ?? ''))
  return { activity, slots, team, enrollments, calendar }
})

const yesNo = (open: boolean) => (open ? 'séances maintenues' : 'pas de séance')
/** Réglages d'un créneau qui diffèrent de ceux de l'activité. */
function overrides(slot: Slot): string[] {
  const own = runs(slot, data.value?.activity)
  return [
    ...(own.schoolHolidays !== Boolean(data.value?.activity?.runsSchoolHolidays) ? [`Vacances : ${yesNo(own.schoolHolidays)}`] : []),
    ...(own.publicHolidays !== Boolean(data.value?.activity?.runsPublicHolidays) ? [`Jours fériés : ${yesNo(own.publicHolidays)}`] : []),
  ]
}
/** Réglage de l'activité en une phrase, affichée discrètement sous les créneaux. */
const weekly = computed(() => data.value?.activity?.recurrence === 'weekly')
const holidayRule = computed(() => {
  const school = `les vacances scolaires${data.value?.calendar ? ` (zone ${data.value.calendar.zone})` : ''}`
  if (weekly.value) {
    return data.value?.activity?.runsSchoolHolidays
      ? `Cours maintenus pendant ${school}.`
      : `Pas de feuille pendant les semaines entières de ${school.replace('les ', '')}.`
  }
  const open = { school: Boolean(data.value?.activity?.runsSchoolHolidays), public: Boolean(data.value?.activity?.runsPublicHolidays) }
  if (open.school === open.public) {
    return open.school ? `Séances maintenues pendant ${school} et les jours fériés.` : `Pas de séance pendant ${school} ni les jours fériés.`
  }
  return open.school
    ? `Séances maintenues pendant ${school}, pas les jours fériés.`
    : `Séances maintenues les jours fériés, pas pendant ${school}.`
})
const holidayNow = computed(() => schoolHoliday(localDate(), data.value?.calendar))

// `others` remplace le titre quand la personne connectée tient ce rôle : sa propre tuile n'est pas affichée.
const ROLES: { role: TeamMember['role']; label: string; others: string }[] = [
  { role: 'animateur', label: 'Animation', others: 'Autres animateurs' },
  { role: 'referent', label: 'Référents', others: 'Autres référents' },
  { role: 'correspondant', label: 'Correspondants du CA', others: 'Autres correspondants du CA' },
]
const myRoles = computed(() => (data.value?.team ?? []).filter((m) => m.personId === session.me?.id).map((m) => m.role))
const enrolled = computed(() => members(data.value?.enrollments ?? []).some((m) => m.personId === session.me?.id))
const part = computed(() => myPart(myRoles.value, enrolled.value))
const groups = computed(() => ROLES
  .map((r) => ({
    role: r.role,
    title: myRoles.value.includes(r.role) ? r.others : r.label,
    people: (data.value?.team ?? []).filter((m) => m.role === r.role && m.personId !== session.me?.id)
      .sort((a, b) => a.lastName.localeCompare(b.lastName, 'fr')),
  }))
  .filter((r) => r.people.length))

const tab = ref('about')
const TABS = [
  { value: 'about', label: 'Présentation', icon: 'i-lucide-info' },
  { value: 'members', label: 'Inscrits', icon: 'i-lucide-users' },
]
const ALL = 'all'
const filter = ref(ALL)
const filters = computed(() => [
  { value: ALL, label: 'Tous les créneaux' },
  ...(data.value?.slots ?? []).map((s) => ({ value: s.id, label: slotName(s) })),
])
const list = computed(() => members(data.value?.enrollments ?? [], filter.value === ALL ? undefined : filter.value))
const others = computed(() => list.value.filter((m) => m.personId !== session.me?.id))
// Sur un créneau où la personne n'est pas inscrite, ce ne sont pas des « autres ».
const othersLabel = computed(() => (others.value.length === list.value.length
  ? plural(others.value.length)
  : `${others.value.length} autre${others.value.length > 1 ? 's' : ''} inscrit${others.value.length > 1 ? 's' : ''}`))
const count = (slotId: string) => members(data.value?.enrollments ?? [], slotId).length
const plural = (n: number) => `${n} inscrit${n > 1 ? 's' : ''}`
</script>

<template>
  <PageHead :to="session.soleActivity ? undefined : { name: 'catalog' }" label="Activités" :title="allowed ? data?.activity?.name : undefined"
    :subtitle="session.isFollowed(activityId) ? 'Suivie' : undefined">
    <div v-if="data?.activity && allowed" class="mb-3 flex flex-wrap items-center gap-2">
      <h1 class="text-xl font-bold sm:text-2xl">{{ data.activity.name }}</h1>
      <UBadge v-if="data.activity.category" variant="subtle" color="neutral">{{ data.activity.category }}</UBadge>
      <UBadge v-if="session.isFollowed(activityId)" variant="outline" color="neutral" class="border border-dashed border-accented ring-0">
        <FollowedTag />
      </UBadge>
    </div>
  </PageHead>
  <!-- Avec une seule activité, la fiche tient lieu d'onglet Activités. -->
  <PreparationLink v-if="session.soleActivity" />
  <p v-if="data && (!data.activity || !allowed)">Activité introuvable.</p>
  <template v-else-if="data?.activity">
    <UButton :to="{ name: 'calendar', query: { activite: activityId } }" variant="outline" icon="i-lucide-calendar-days" class="mb-3">
      Voir le calendrier
    </UButton>
    <UTabs v-model="tab" :items="TABS" :content="false" size="lg" class="mb-4" />

    <div v-if="tab === 'about'" class="grid gap-4 lg:grid-cols-2">
      <p v-if="data.activity.description" class="lg:col-span-2">{{ data.activity.description }}</p>
      <section>
        <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-muted">{{ weekly ? 'Cours' : 'Créneaux' }}</h2>
        <p v-if="weekly" class="rounded-xl border border-default px-3 py-2">
          <strong class="block font-semibold">Chaque semaine, à l’horaire de chacun</strong>
          <span class="block text-sm text-muted">{{ plural(members(data.enrollments).length) }}</span>
        </p>
        <ul v-else class="grid gap-2">
          <li v-for="s in data.slots" :key="s.id" class="rounded-xl border border-default px-3 py-2">
            <strong class="font-semibold">{{ DAYS[s.weekday! - 1] }} {{ slotTime(s) }}</strong>
            <span class="block text-sm text-muted">
              <template v-if="s.label">{{ s.label }} · </template>{{ plural(count(s.id)) }}
            </span>
            <span v-for="o in overrides(s)" :key="o" class="block text-xs text-muted">{{ o }}</span>
          </li>
        </ul>
        <p class="mt-2 flex gap-1.5 text-xs text-muted">
          <UIcon name="i-lucide-calendar-off" class="mt-0.5 size-3.5 shrink-0" />
          <span>{{ holidayRule }}<template v-if="holidayNow"> En ce moment : {{ holidayNow }}.</template></span>
        </p>
        <HolidayForm v-if="canSetHolidays" :activity="data.activity" :slots="data.slots" />
      </section>
      <section>
        <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-muted">Équipe</h2>
        <p v-if="part" class="mb-3 font-semibold text-primary">{{ part }}</p>
        <p v-if="groups.length === 0" class="text-muted">
          {{ myRoles.length ? "Pas d'autre personne dans l'équipe." : "Pas encore d'équipe désignée." }}
        </p>
        <div v-for="g in groups" :key="g.role" class="mb-3">
          <h3 class="mb-1 text-sm text-muted">{{ g.title }}</h3>
          <ul class="grid gap-2">
            <li v-for="m in g.people" :key="m.id"><PersonTile :person="m" /></li>
          </ul>
        </div>
      </section>
    </div>

    <template v-else>
      <USelect v-if="data.slots.length > 1 && !weekly" v-model="filter" :items="filters" size="xl" aria-label="Créneau"
        class="mb-2 w-full sm:max-w-72" />
      <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm text-muted">{{ othersLabel }}</p>
        <ExportMembers v-if="session.canWrite(activityId)" :activity-id="activityId" :name="data.activity.name" />
      </div>
      <ul class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
        <li v-for="m in others" :key="m.personId"><PersonTile :person="m" /></li>
      </ul>
    </template>
  </template>
</template>
