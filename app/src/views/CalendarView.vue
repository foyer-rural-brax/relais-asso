<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { addMonths, dayMarks, eventDetails, leadingBlanks, monthDays, weekDays, weekNumber, type AgendaEvent, type EventState } from '../agenda'
import { slotTime } from '../activity'
import { addDays } from '../calendar'
import { localDate, monday } from '../call/call'
import { db, isWeekly } from '../db/schema'
import { cardClass } from '../followed'
import PageHead from '../PageHead.vue'
import { useSession } from '../stores/session'
import { useLive } from '../useLive'

const route = useRoute()
const router = useRouter()
const session = useSession()
const today = localDate()
// Deux vues : le mois, replié par défaut à une semaine, et la semaine, qui détaille les séances dans le calendrier.
// La vue, le mois déplié et la légende sont mémorisés sur l'appareil.
function remembered<T extends string>(key: string, initial: T) {
  const value = ref((localStorage.getItem(`calendar.${key}`) ?? initial) as T)
  watch(value, (v) => localStorage.setItem(`calendar.${key}`, v))
  return value
}
const view = remembered<'month' | 'week'>('view', 'month')
const monthMode = remembered<'week' | 'full'>('month', 'week')
const legendMode = remembered<'shown' | 'hidden'>('legend', 'shown')
const expanded = computed(() => monthMode.value === 'full')
const legend = computed(() => legendMode.value === 'shown')
/** Un mois entier est affiché ; sinon, une semaine. */
const wide = computed(() => view.value === 'month' && expanded.value)
// Jour qui désigne la semaine ou le mois affiché.
const anchor = ref(today)
const month = computed(() => anchor.value.slice(0, 7))
const selected = ref('')

const { data, error } = useLive(() => null, async () => {
  const [activities, slots, sessions, attendances, calendar, guests] = await Promise.all([
    db.activities.toArray(), db.slots.toArray(), db.sessions.toArray(), db.attendances.toArray(), db.calendar.get('current'),
    db.guests.toArray(),
  ])
  activities.sort((a, b) => a.name.localeCompare(b.name, 'fr'))
  return { activities, slots, sessions, attendances, calendar, guests }
})

// Mes activités : celles où j'ai un rôle. Depuis une fiche, l'administrateur voit aussi celle qu'il consulte.
const mine = computed(() => {
  const roles = session.me?.roles ?? []
  return (data.value?.activities ?? []).filter((a) => roles.some((r) => r.activityId === a.id))
})
const ALL = 'all'
// Filtres par rôle ; leurs valeurs ne peuvent pas être des identifiants d'activité.
const ANIMATED = 'miennes'
const FOLLOWED = 'suivies'
// Suivie : je ne l'anime pas et n'en suis pas référent, sa feuille de présence n'est pas la mienne.
const followed = (activityId: string) => !session.canWrite(activityId)
// Proposés seulement à qui a les deux : sinon l'un est vide et l'autre montre tout.
const bothKinds = computed(() => mine.value.some((a) => followed(a.id)) && mine.value.some((a) => !followed(a.id)))
const filter = computed({
  get: () => String(route.query.activite ?? ALL),
  set: (id: string) => { router.replace({ query: id === ALL ? {} : { activite: id } }) },
})
const shown = computed(() => {
  if (filter.value === ALL) return mine.value
  if (filter.value === ANIMATED || filter.value === FOLLOWED) {
    return bothKinds.value ? mine.value.filter((a) => followed(a.id) === (filter.value === FOLLOWED)) : mine.value
  }
  const one = data.value?.activities.find((a) => a.id === filter.value)
  return one && (session.me?.isAdmin || mine.value.includes(one)) ? [one] : []
})
const roleFilters = computed(() => (bothKinds.value
  ? [{ value: ANIMATED, label: 'Mes feuilles de présence' }, { value: FOLLOWED, label: 'Mes activités suivies' }] : []))
const activityFilters = computed(() => [...new Set([...mine.value, ...shown.value])].map((a) => ({ value: a.id, label: a.name })))
// Une seule activité : rien à filtrer.
const filterable = computed(() => activityFilters.value.length > 1)
const activeFilter = computed(() => [...roleFilters.value, ...activityFilters.value].find((f) => f.value === filter.value))

const hasFollowed = computed(() => shown.value.some((a) => session.isFollowed(a.id)))
const marks = (events: AgendaEvent[]) => dayMarks(events, (e) => session.isFollowed(e.activity.id))

const menuItem = (f: { value: string; label: string }, style = '') => ({
  label: f.label, type: 'checkbox' as const, checked: filter.value === f.value, class: style,
  // Bouton radio devant chaque choix, intertitres compris : tous se sélectionnent.
  icon: filter.value === f.value ? 'i-lucide-circle-dot' : 'i-lucide-circle', ui: { itemTrailing: 'hidden', itemLeadingIcon: filter.value === f.value ? 'text-primary' : '' },
  onUpdateChecked: () => { filter.value = f.value },
})
// Avec les deux rôles : chaque filtre de rôle sert d'intertitre à ses activités, en retrait.
const filterMenu = computed(() => {
  const all = [menuItem({ value: ALL, label: 'Toutes mes activités' })]
  if (!roleFilters.value.length) return [all, activityFilters.value.map((f) => menuItem(f))]
  return [all, ...roleFilters.value.map((role) => [
    menuItem(role, 'font-bold text-primary'),
    ...activityFilters.value.filter((f) => followed(f.value) === (role.value === FOLLOWED)).map((f) => menuItem(f, 'ps-6')),
  ])]
})

const days = computed(() => {
  if (!data.value) return []
  const agenda = { ...data.value, activities: shown.value }
  return wide.value ? monthDays(month.value, agenda, today) : weekDays(anchor.value, agenda, today)
})
// Sans jour choisi : toutes les séances de la période, passées comprises.
const listed = computed(() => days.value.filter((d) => (selected.value ? d.date === selected.value : d.events.length)))
const current = computed(() => (wide.value ? month.value === today.slice(0, 7) : monday(anchor.value) === monday(today)))

function go(offset: number) {
  if (!offset) anchor.value = today
  else anchor.value = wide.value ? `${addMonths(month.value, offset)}-01` : addDays(anchor.value, 7 * offset)
  selected.value = ''
}

const inView = (date: string) => days.value.some((d) => d.date === date)

// Un seul bouton fait tourner les trois affichages : une ligne, le mois entier, la semaine détaillée.
const MODES = {
  line: { label: '1 ligne', icon: 'i-lucide-calendar-minus-2', next: 'month' },
  month: { label: 'Mois', icon: 'i-lucide-grid-3x3', next: 'week' },
  week: { label: 'Semaine', icon: 'i-lucide-calendar-clock', next: 'line' },
} as const
const mode = computed(() => (view.value === 'week' ? 'week' : expanded.value ? 'month' : 'line'))

// D'un affichage à l'autre sans perdre le jour regardé.
function showMode(next: keyof typeof MODES) {
  if (next === 'month') {
    // Semaine à cheval sur deux mois : son jeudi dit lequel déplier.
    anchor.value = selected.value || (inView(today) ? today : addDays(monday(anchor.value), 3))
  } else if (next === 'week') {
    anchor.value = selected.value || (inView(today) ? today : anchor.value)
  }
  selected.value = ''
  view.value = next === 'week' ? 'week' : 'month'
  monthMode.value = next === 'month' ? 'full' : 'week'
}
const nextMode = () => showMode(MODES[mode.value].next)
// Le chevron sous la grille déplie ou replie sans passer par la vue semaine.
function toggleMonth() {
  if (expanded.value) {
    anchor.value = selected.value || (inView(today) ? today : anchor.value)
    selected.value = ''
    monthMode.value = 'week'
  } else showMode('month')
}

const format = (date: string, options: Intl.DateTimeFormatOptions) =>
  new Date(`${date}T12:00:00`).toLocaleDateString('fr-FR', options)
const title = computed(() => {
  if (wide.value) return format(`${month.value}-01`, { month: 'long', year: 'numeric' })
  const first = monday(anchor.value)
  const last = addDays(first, 6)
  const from = first.slice(0, 7) === last.slice(0, 7) ? String(Number(first.slice(8)))
    : format(first, { day: 'numeric', month: 'short', year: first.slice(0, 4) === last.slice(0, 4) ? undefined : 'numeric' })
  return `${from} – ${format(last, { day: 'numeric', month: 'long', year: 'numeric' })}`
})
// Dans l'en-tête, sous la période : la semaine en vue détaillée et le filtre en cours.
const subtitle = computed(() => [view.value === 'week' ? `Semaine ${weekNumber(anchor.value)}` : '', activeFilter.value?.label]
  .filter(Boolean).join(' · '))
// Semaine repliée sans séance : ce qui l’explique, vacances ou jours fériés.
const holidays = computed(() => [...new Set(days.value.flatMap((d) => [d.publicHoliday, d.schoolShade ? d.schoolHoliday : undefined]).filter(Boolean))].join(' · '))
const details = (e: AgendaEvent) => (data.value ? eventDetails(e, data.value) : [])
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
  e.state === 'todo' && (e.date === today || (isWeekly(e.slot) && e.date === monday(today))) ? { label: 'À faire', color: 'neutral' as const, icon: 'i-lucide-circle-dashed', text: 'text-muted' } : STATES[e.state]
// Toute la case est colorée : jour férié, vacances, ou les deux couleurs en hachures ; à défaut, le week-end.
const background = (d: { date: string; publicHoliday?: string; schoolShade: boolean }) => {
  if (d.publicHoliday) return d.schoolShade ? 'day-both' : 'day-public'
  if (d.schoolShade) return 'day-school'
  return new Date(`${d.date}T12:00:00`).getDay() % 6 === 0 ? 'day-weekend' : ''
}
const dayLabel = (d: (typeof days.value)[number]) => [
  longDate(d.date), d.publicHoliday, d.schoolHoliday,
  ...d.events.map((e) => `${e.activity.name}${session.isFollowed(e.activity.id) ? ' (suivie)' : ''} : ${badge(e).label}`),
].filter(Boolean).join(', ')
// Grille du mois découpée en semaines, chacune avec son numéro.
const rows = computed(() => {
  const cells = [...Array<undefined>(wide.value ? leadingBlanks(month.value) : 0), ...days.value]
  return Array.from({ length: Math.ceil(cells.length / 7) }, (_, i) => {
    const week = cells.slice(7 * i, 7 * i + 7)
    return { number: weekNumber(week.find((d) => d)!.date), cells: week }
  })
})
// Aujourd'hui : chiffre dans une pastille pleine, lisible aussi sur une case colorée.
const TODAY = 'bg-primary text-inverted font-bold'
const dayName = (date: string) => format(date, { weekday: 'short' }).replace('.', '')
// Les miennes : liseré plein à gauche. Les suivies : contour en pointillés.
const card = (e: AgendaEvent) => cardClass(session.isFollowed(e.activity.id), session.canWrite(e.activity.id))
// Une séance à venir n'a pas encore d'appel : la ligne ouvre alors la fiche (sauf annulation).
const target = (e: AgendaEvent) => (e.state === 'upcoming'
  ? { name: 'activity', params: { activityId: e.activity.id } }
  : { name: 'call', params: { activityId: e.activity.id, slotId: e.slot.id, date: e.date } })
</script>

<template>
  <!-- Vue mois sur grand écran : les boutons restent au-dessus du calendrier, pas de la liste. -->
  <PageHead :title="title" :subtitle="subtitle">
    <div class="mb-3 flex items-center gap-1" :class="view === 'month' ? 'lg:max-w-96' : ''">
      <h1 class="flex-1 text-2xl font-bold">Calendrier</h1>
      <UButton v-if="!legend" size="xl" color="neutral" variant="outline" class="size-11 justify-center" icon="i-lucide-info"
        aria-label="Afficher la légende" @click="legendMode = 'shown'" />
      <UDropdownMenu v-if="filterable" :items="filterMenu" :content="{ align: 'end' }" :ui="{ item: 'min-h-11 items-center' }">
        <UButton size="xl" class="size-11 justify-center" icon="i-lucide-funnel" aria-label="Filtrer les activités"
          :color="filter === ALL ? 'neutral' : 'primary'" :variant="filter === ALL ? 'outline' : 'solid'" />
      </UDropdownMenu>
      <UButton size="xl" color="neutral" variant="outline" class="size-11 justify-center" :icon="MODES[mode].icon"
        :aria-label="`Affichage : ${MODES[mode].label}. Passer à : ${MODES[MODES[mode].next].label}`" @click="nextMode" />
    </div>
  </PageHead>
  <UAlert v-if="error" color="error" variant="subtle" :description="`Lecture du calendrier impossible : ${error}`" />
  <template v-else-if="data">
    <UButton v-if="activeFilter" variant="subtle" class="mb-2 min-h-11" trailing-icon="i-lucide-x"
      :aria-label="`Retirer le filtre ${activeFilter.label}`" @click="filter = ALL">
      {{ activeFilter.label }}
    </UButton>

    <div :class="view === 'month' ? 'grid items-start gap-4 lg:grid-cols-[minmax(0,24rem)_minmax(0,1fr)]' : ''">
      <section>
        <div class="flex items-center gap-1">
          <UButton variant="ghost" color="neutral" size="xl" icon="i-lucide-chevron-left" :aria-label="wide ? 'Mois précédent' : 'Semaine précédente'" @click="go(-1)" />
          <h2 class="flex-1 text-center font-semibold first-letter:uppercase" aria-live="polite">
            {{ title }}
            <span v-if="view === 'week'" class="block text-sm font-normal text-muted">Semaine {{ weekNumber(anchor) }}</span>
          </h2>
          <UButton variant="ghost" color="neutral" size="xl" icon="i-lucide-chevron-right" :aria-label="wide ? 'Mois suivant' : 'Semaine suivante'" @click="go(1)" />
        </div>

        <template v-if="view === 'month'">
          <div class="grid grid-cols-[1.75rem_repeat(7,minmax(0,1fr))] gap-1 text-center">
            <abbr class="text-xs text-muted no-underline" title="Numéro de semaine">Sem.</abbr>
            <span v-for="(d, i) in ['L', 'M', 'M', 'J', 'V', 'S', 'D']" :key="i" class="text-xs text-muted" aria-hidden="true">{{ d }}</span>
            <template v-for="row in rows" :key="row.number">
              <span class="self-center text-xs text-muted" :aria-label="`Semaine ${row.number}`">{{ row.number }}</span>
              <template v-for="(d, i) in row.cells" :key="d?.date ?? `blank${i}`">
                <span v-if="!d" />
                <button v-else type="button" :aria-label="dayLabel(d)" :aria-pressed="selected === d.date"
                  :aria-current="d.date === today ? 'date' : undefined"
                  class="flex h-14 flex-col items-center justify-center gap-1 rounded-lg border text-sm focus-visible:outline-2 focus-visible:outline-primary"
                  :class="[
                    selected === d.date ? 'border-primary ring-1 ring-primary' : d.date === today ? 'border-primary' : 'border-transparent',
                    background(d),
                    d.publicHoliday ? 'font-bold' : '',
                  ]"
                  @click="selected = selected === d.date ? '' : d.date">
                  <span class="flex size-6 items-center justify-center rounded-full" :class="d.date === today ? TODAY : ''">
                    {{ Number(d.date.slice(8)) }}
                  </span>
                  <span class="flex h-3 items-center gap-px" aria-hidden="true">
                    <UIcon v-for="e in marks(d.events).marks" :key="e.slot.id" :name="STATES[e.state].icon" class="size-3"
                      :class="[STATES[e.state].text, session.isFollowed(e.activity.id) ? 'opacity-35' : '']" />
                    <span v-if="marks(d.events).more" class="text-[10px] leading-none font-semibold text-muted">+{{ marks(d.events).more }}</span>
                  </span>
                </button>
              </template>
            </template>
          </div>
          <UButton block variant="ghost" color="neutral" class="mt-1 h-8" :aria-expanded="expanded"
            :icon="expanded ? 'i-lucide-chevron-up' : 'i-lucide-chevron-down'"
            :aria-label="expanded ? 'Replier sur une ligne' : 'Déplier le mois'" @click="toggleMonth" />
        </template>

        <!-- Un jour par ligne sur téléphone, sept colonnes sur grand écran. -->
        <ol v-else class="grid gap-1 lg:grid-cols-7">
          <li v-for="d in days" :key="d.date" class="flex min-w-0 gap-2 border-t border-default pt-1 lg:flex-col lg:gap-1">
            <h3 class="flex w-12 shrink-0 flex-col items-center self-stretch rounded-lg border py-1 lg:w-full lg:self-auto"
              :class="[background(d), d.date === today ? 'border-primary' : 'border-transparent']"
              :aria-current="d.date === today ? 'date' : undefined">
              <span class="text-xs">{{ dayName(d.date) }}</span>
              <span class="flex size-8 items-center justify-center rounded-full text-lg font-bold" :class="d.date === today ? TODAY : ''">
                {{ Number(d.date.slice(8)) }}
              </span>
            </h3>
            <div class="grid min-w-0 flex-1 content-start gap-1">
              <p v-if="d.publicHoliday || d.schoolShade" class="text-xs text-muted">
                {{ [d.publicHoliday, d.schoolShade ? d.schoolHoliday : undefined].filter(Boolean).join(' · ') }}
              </p>
              <RouterLink v-for="e in d.events" :key="e.slot.id" :to="target(e)"
                :class="card(e)"
                class="block min-h-11 rounded-lg border px-2 py-1 text-sm active:scale-[.99] focus-visible:outline-2 focus-visible:outline-primary">
                <span class="block text-xs text-muted">{{ slotTime(e.slot) }}<template v-if="e.slot.label"> · {{ e.slot.label }}</template></span>
                <strong class="block font-semibold break-words">{{ e.activity.name }}</strong>
                <span v-if="session.isFollowed(e.activity.id)" class="flex items-center gap-1 text-xs text-muted">
                  <UIcon name="i-lucide-eye" class="size-3 shrink-0" />Suivie
                </span>
                <span class="flex items-start gap-1 text-xs" :class="badge(e).text">
                  <UIcon :name="badge(e).icon" class="mt-0.5 size-3 shrink-0" />{{ badge(e).label }}
                </span>
                <span v-for="line in details(e)" :key="line" class="block text-xs break-words">{{ line }}</span>
              </RouterLink>
            </div>
          </li>
        </ol>

        <UButton v-if="!current" variant="link" class="px-0" @click="go(0)">
          {{ wide ? 'Revenir à ce mois-ci' : 'Revenir à cette semaine' }}
        </UButton>
        <!-- Légende encadrée, fermée par sa croix ; masquée, un bouton à côté du titre la rouvre. -->
        <div v-if="legend" class="mt-2">
          <div class="relative rounded-lg border border-default p-2 pr-9">
            <ul class="flex flex-wrap gap-x-3 gap-y-1 text-xs text-muted">
            <li v-for="s in STATES" :key="s.label" class="flex items-center gap-1">
              <UIcon :name="s.icon" class="size-3" :class="s.text" />{{ s.label }}
            </li>
            <li class="flex items-center gap-1"><span class="day-weekend size-3 rounded-sm" />Week-end</li>
            <li class="flex items-center gap-1"><span class="day-school size-3 rounded-sm" />Vacances scolaires</li>
            <li class="flex items-center gap-1"><span class="day-public size-3 rounded-sm" />Jour férié</li>
            <li class="flex items-center gap-1"><span class="day-both size-3 rounded-sm" />Férié pendant les vacances</li>
              <li v-if="hasFollowed" class="flex items-center gap-1">
                <UIcon name="i-lucide-eye" class="size-3" />Activité suivie (icône pâle)
              </li>
            </ul>
          <UButton v-if="legend" variant="ghost" color="neutral" size="sm" icon="i-lucide-x" aria-label="Masquer la légende"
            class="absolute top-1 right-1 size-6 justify-center p-0 after:absolute after:-inset-2.5"
              @click="legendMode = 'hidden'" />
          </div>
        </div>
      </section>

      <section v-if="view === 'month'" aria-label="Séances">
        <UButton v-if="selected" variant="link" class="mb-1 px-0" @click="selected = ''">{{ wide ? 'Voir tout le mois' : 'Voir toute la semaine' }}</UButton>
        <p v-if="!wide && !listed.length && holidays" class="mb-2 text-sm text-muted">{{ holidays }}</p>
        <p v-if="listed.length === 0" class="text-muted">Aucune séance {{ wide ? 'ce mois-ci' : 'cette semaine' }}.</p>
        <div v-for="d in listed" :key="d.date" class="mb-3">
          <h3 class="text-sm font-semibold first-letter:uppercase">{{ d.date === today ? "Aujourd'hui" : longDate(d.date) }}</h3>
          <p v-if="d.publicHoliday || d.schoolHoliday" class="text-sm text-muted">
            {{ [d.publicHoliday, d.schoolHoliday].filter(Boolean).join(' · ') }}
          </p>
          <p v-if="d.events.length === 0" class="text-muted">Pas de séance.</p>
          <ul class="mt-1 grid gap-2">
            <li v-for="e in d.events" :key="e.slot.id">
              <RouterLink :to="target(e)"
                :class="card(e)"
                class="flex min-h-16 items-center gap-3 rounded-xl border px-3 py-2 active:scale-[.99] focus-visible:outline-2 focus-visible:outline-primary">
                <span class="min-w-0 flex-1">
                  <strong class="block truncate font-semibold">{{ e.activity.name }}</strong>
                  <span class="block truncate text-sm text-muted">
                    <template v-if="session.isFollowed(e.activity.id)">
                      <UIcon name="i-lucide-eye" class="size-3.5 align-[-2px]" /> Suivie ·
                    </template>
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
.day-weekend { background: color-mix(in oklab, var(--ui-info) 14%, transparent); }
.day-school { background: var(--school); }
.day-public { background: var(--public); }
.day-both { background: repeating-linear-gradient(45deg, var(--school) 0 5px, var(--public) 5px 10px); }
/* Les pastilles de la légende sont trop petites pour des bandes de 5 px. */
li > .day-both { background: repeating-linear-gradient(45deg, var(--school) 0 3px, var(--public) 3px 6px); }
</style>
