<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { addMonths, leadingBlanks, monthDays, type AgendaEvent, type EventState } from '../agenda'
import { slotTime } from '../activity'
import { localDate, monday } from '../call/call'
import { db, isWeekly } from '../db/schema'
import { useSession } from '../stores/session'
import { useLive } from '../useLive'

const route = useRoute()
const router = useRouter()
const session = useSession()
const today = localDate()
const month = ref(today.slice(0, 7))
const selected = ref('')

const { data, error } = useLive(() => null, async () => {
  const [activities, slots, sessions, attendances, calendar] = await Promise.all([
    db.activities.toArray(), db.slots.toArray(), db.sessions.toArray(), db.attendances.toArray(), db.calendar.get('current'),
  ])
  activities.sort((a, b) => a.name.localeCompare(b.name, 'fr'))
  return { activities, slots, sessions, attendances, calendar }
})

// Mes activités : celles où j'ai un rôle. Depuis une fiche, l'administrateur voit aussi celle qu'il consulte.
const mine = computed(() => {
  const roles = session.me?.roles ?? []
  return (data.value?.activities ?? []).filter((a) => roles.some((r) => r.activityId === a.id))
})
const ALL = 'all'
const filter = computed({
  get: () => String(route.query.activite ?? ALL),
  set: (id: string) => { router.replace({ query: id === ALL ? {} : { activite: id } }) },
})
const shown = computed(() => {
  if (filter.value === ALL) return mine.value
  const one = data.value?.activities.find((a) => a.id === filter.value)
  return one && (session.me?.isAdmin || mine.value.includes(one)) ? [one] : []
})
const filters = computed(() => [
  { value: ALL, label: 'Toutes mes activités' },
  ...[...new Set([...mine.value, ...shown.value])].map((a) => ({ value: a.id, label: a.name })),
])

const days = computed(() => (data.value ? monthDays(month.value, { ...data.value, activities: shown.value }, today) : []))
// Sans jour choisi : toutes les séances du mois, passées comprises.
const listed = computed(() => days.value.filter((d) => (selected.value ? d.date === selected.value : d.events.length)))

function go(offset: number) {
  month.value = offset ? addMonths(month.value, offset) : today.slice(0, 7)
  selected.value = ''
}

const format = (date: string, options: Intl.DateTimeFormatOptions) =>
  new Date(`${date}T12:00:00`).toLocaleDateString('fr-FR', options)
const title = computed(() => format(`${month.value}-01`, { month: 'long', year: 'numeric' }))
const longDate = (date: string) => format(date, { weekday: 'long', day: 'numeric', month: 'long' })

// L'icône double la couleur : les états restent distincts sans la percevoir.
const STATES: Record<EventState, { label: string; color: 'success' | 'warning' | 'error' | 'neutral'; icon: string; text: string }> = {
  done: { label: 'Feuille remplie', color: 'success', icon: 'i-lucide-circle-check', text: 'text-success' },
  started: { label: 'En cours', color: 'warning', icon: 'i-lucide-pencil', text: 'text-warning' },
  todo: { label: 'Feuille à remplir', color: 'error', icon: 'i-lucide-circle-alert', text: 'text-error' },
  upcoming: { label: 'À venir', color: 'neutral', icon: 'i-lucide-clock', text: 'text-muted' },
  cancelled: { label: 'Annulée', color: 'neutral', icon: 'i-lucide-ban', text: 'text-muted' },
}
const badge = (e: AgendaEvent) =>
  e.state === 'todo' && (e.date === today || (isWeekly(e.slot) && e.date === monday(today))) ? { label: 'À faire', color: 'neutral' as const, icon: 'i-lucide-circle-dashed' } : STATES[e.state]
// Toute la case est colorée : jour férié, vacances, ou les deux couleurs en hachures.
const background = (d: { publicHoliday?: string; schoolHoliday?: string }) => {
  if (d.publicHoliday) return d.schoolHoliday ? 'day-both' : 'day-public'
  return d.schoolHoliday ? 'day-school' : ''
}
const dayLabel = (d: (typeof days.value)[number]) => [
  longDate(d.date), d.publicHoliday, d.schoolHoliday,
  ...d.events.map((e) => `${e.activity.name} : ${badge(e).label}`),
].filter(Boolean).join(', ')
// Une séance à venir n'a pas encore d'appel : la ligne ouvre alors la fiche (sauf annulation).
const target = (e: AgendaEvent) => (e.state === 'upcoming'
  ? { name: 'activity', params: { activityId: e.activity.id } }
  : { name: 'call', params: { activityId: e.activity.id, slotId: e.slot.id, date: e.date } })
</script>

<template>
  <h1 class="mb-3 text-2xl font-bold">Calendrier</h1>
  <UAlert v-if="error" color="error" variant="subtle" :description="`Lecture du calendrier impossible : ${error}`" />
  <template v-else-if="data">
    <USelect v-if="filters.length > 2" v-model="filter" :items="filters" size="xl" aria-label="Activité" class="mb-3 w-full sm:max-w-80" />
    <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,24rem)_minmax(0,1fr)]">
      <section>
        <div class="flex items-center gap-1">
          <UButton variant="ghost" color="neutral" size="xl" icon="i-lucide-chevron-left" aria-label="Mois précédent" @click="go(-1)" />
          <h2 class="flex-1 text-center font-semibold first-letter:uppercase" aria-live="polite">{{ title }}</h2>
          <UButton variant="ghost" color="neutral" size="xl" icon="i-lucide-chevron-right" aria-label="Mois suivant" @click="go(1)" />
        </div>
        <div class="grid grid-cols-7 gap-1 text-center">
          <span v-for="(d, i) in ['L', 'M', 'M', 'J', 'V', 'S', 'D']" :key="i" class="text-xs text-muted" aria-hidden="true">{{ d }}</span>
          <span v-for="n in leadingBlanks(month)" :key="`blank${n}`" />
          <button v-for="d in days" :key="d.date" type="button" :aria-label="dayLabel(d)" :aria-pressed="selected === d.date"
            class="flex h-12 flex-col items-center justify-center rounded-lg border text-sm focus-visible:outline-2 focus-visible:outline-primary"
            :class="[
              selected === d.date ? 'border-primary ring-1 ring-primary' : d.date === today ? 'border-default' : 'border-transparent',
              background(d),
              d.date === today ? 'font-bold text-primary' : d.publicHoliday ? 'font-bold' : '',
            ]"
            @click="selected = selected === d.date ? '' : d.date">
            {{ Number(d.date.slice(8)) }}
            <span class="flex h-3 items-center gap-px" aria-hidden="true">
              <UIcon v-for="e in d.events.slice(0, 3)" :key="e.slot.id" :name="STATES[e.state].icon" class="size-3" :class="STATES[e.state].text" />
            </span>
          </button>
        </div>
        <ul class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs text-muted">
          <li v-for="s in STATES" :key="s.label" class="flex items-center gap-1">
            <UIcon :name="s.icon" class="size-3" :class="s.text" />{{ s.label }}
          </li>
          <li class="flex items-center gap-1"><span class="day-school size-3 rounded-sm" />Vacances scolaires</li>
          <li class="flex items-center gap-1"><span class="day-public size-3 rounded-sm" />Jour férié</li>
          <li class="flex items-center gap-1"><span class="day-both size-3 rounded-sm" />Férié pendant les vacances</li>
        </ul>
        <UButton v-if="month !== today.slice(0, 7)" variant="link" class="px-0" @click="go(0)">Revenir à ce mois-ci</UButton>
      </section>

      <section aria-label="Séances">
        <UButton v-if="selected" variant="link" class="mb-1 px-0" @click="selected = ''">Voir tout le mois</UButton>
        <p v-if="listed.length === 0" class="text-muted">Aucune séance ce mois-ci.</p>
        <div v-for="d in listed" :key="d.date" class="mb-3">
          <h3 class="text-sm font-semibold first-letter:uppercase">{{ d.date === today ? "Aujourd'hui" : longDate(d.date) }}</h3>
          <p v-if="d.publicHoliday || d.schoolHoliday" class="text-sm text-muted">
            {{ [d.publicHoliday, d.schoolHoliday].filter(Boolean).join(' · ') }}
          </p>
          <p v-if="d.events.length === 0" class="text-muted">Pas de séance.</p>
          <ul class="mt-1 grid gap-2">
            <li v-for="e in d.events" :key="e.slot.id">
              <RouterLink :to="target(e)"
                class="flex min-h-16 items-center gap-3 rounded-xl border border-default px-3 py-2 active:scale-[.99] focus-visible:outline-2 focus-visible:outline-primary">
                <span class="min-w-0 flex-1">
                  <strong class="block truncate font-semibold">{{ e.activity.name }}</strong>
                  <span class="block truncate text-sm text-muted">
                    {{ slotTime(e.slot) }}<template v-if="e.slot.label"> · {{ e.slot.label }}</template>
                  </span>
                </span>
                <UBadge variant="subtle" :color="badge(e).color" :icon="badge(e).icon">{{ badge(e).label }}</UBadge>
              </RouterLink>
            </li>
          </ul>
        </div>
      </section>
    </div>
  </template>
</template>

<style scoped>
.day-school, .day-public, .day-both {
  --school: color-mix(in oklab, var(--ui-warning) 22%, transparent);
  --public: color-mix(in oklab, var(--ui-error) 28%, transparent);
}
.day-school { background: var(--school); }
.day-public { background: var(--public); }
.day-both { background: repeating-linear-gradient(45deg, var(--school) 0 5px, var(--public) 5px 10px); }
/* Les pastilles de la légende sont trop petites pour des bandes de 5 px. */
li > .day-both { background: repeating-linear-gradient(45deg, var(--school) 0 3px, var(--public) 3px 6px); }
</style>
