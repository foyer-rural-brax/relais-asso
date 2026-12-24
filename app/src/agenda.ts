/** Calendrier d'une semaine ou d'un mois : séances à venir et passées, vacances et jours fériés. */
import { callState, localDate, monday, type CallState } from './call/call'
import { addDays, isClosed, publicHoliday, schoolHoliday } from './calendar'
import type { Activity, Attendance, Calendar, Enrollment, Guest, Session, Slot, TeamMember } from './db/schema'

export type EventState = CallState | 'upcoming'
export interface AgendaEvent { slot: Slot; activity: Activity; date: string; state: EventState; session?: Session }
export interface Day { date: string; publicHoliday?: string; schoolHoliday?: string; schoolShade: boolean; events: AgendaEvent[] }

export interface AgendaData {
  activities: Activity[]; slots: Slot[]; sessions: Session[]; attendances: Attendance[]; calendar?: Calendar
}

/** Mois voisin, au format AAAA-MM. */
export function addMonths(month: string, offset: number): string {
  const [year, m] = month.split('-').map(Number)
  return localDate(new Date(year!, m! - 1 + offset, 1, 12)).slice(0, 7)
}

/** Numéro de semaine ISO 8601 : la semaine 1 est celle du premier jeudi de l'année. */
export function weekNumber(date: string): number {
  const thursday = addDays(monday(date), 3)
  const elapsed = Date.parse(`${thursday}T00:00:00Z`) - Date.parse(`${thursday.slice(0, 4)}-01-01T00:00:00Z`)
  return Math.floor(elapsed / (7 * 86_400_000)) + 1
}

/** Cases vides à placer avant le 1er pour une semaine commençant le lundi. */
export function leadingBlanks(month: string): number {
  return (new Date(`${month}-01T12:00:00`).getDay() + 6) % 7
}

export function monthDays(month: string, data: AgendaData, today: string): Day[] {
  const activities = new Map(data.activities.map((a) => [a.id, a]))
  const recorded = new Map(data.sessions.map((s) => [`${s.slotId}|${s.date}`, s]))
  const [year, m] = month.split('-').map(Number)
  return Array.from({ length: new Date(year!, m!, 0).getDate() }, (_, i): Day => {
    const date = `${month}-${String(i + 1).padStart(2, '0')}`
    const weekday = new Date(`${date}T12:00:00`).getDay() || 7
    const events = data.slots.flatMap((slot): AgendaEvent[] => {
      const activity = activities.get(slot.activityId)
      const session = recorded.get(`${slot.id}|${date}`)
      // Une séance saisie reste visible, même un jour sans séance ou hors du jour habituel.
      if (!activity || (!session && ((slot.weekday ?? 1) !== weekday || isClosed(date, slot, activity, data.calendar)))) return []
      // À venir : pas d'appel attendu, sauf à signaler une annulation.
      const state = date <= today || session?.cancelledAt ? callState(session, data.attendances) : 'upcoming'
      return [{ slot, activity, date, state, session }]
    })
    events.sort((a, b) => (a.slot.startTime ?? '').localeCompare(b.slot.startTime ?? '') || a.activity.name.localeCompare(b.activity.name, 'fr'))
    const holiday = schoolHoliday(date, data.calendar)
    // Les vacances commencent le dimanche dans le calendrier officiel : ce dimanche-là reste un week-end ordinaire.
    const schoolShade = holiday !== undefined && !(weekday === 7 && !schoolHoliday(addDays(date, -1), data.calendar))
    return { date, publicHoliday: publicHoliday(date), schoolHoliday: holiday, schoolShade, events }
  })
}

/** Les sept jours, du lundi au dimanche, de la semaine de `date`, qui peut être à cheval sur deux mois. */
export function weekDays(date: string, data: AgendaData, today: string): Day[] {
  const first = monday(date)
  const last = addDays(first, 6)
  return [...new Set([first.slice(0, 7), last.slice(0, 7)])]
    .flatMap((month) => monthDays(month, data, today))
    .filter((d) => d.date >= first && d.date <= last)
}

// Ce qui demande une action d'abord : une case n'a pas la place de tout montrer.
const URGENCY: EventState[] = ['todo', 'started', 'upcoming', 'cancelled', 'done']

/** Icônes d'une case du mois : trois au plus ; au-delà, la plus urgente et le nombre des autres. */
export function dayMarks(events: AgendaEvent[]): { marks: AgendaEvent[]; more: number } {
  const sorted = [...events].sort((a, b) => URGENCY.indexOf(a.state) - URGENCY.indexOf(b.state))
  const marks = sorted.slice(0, events.length > 3 ? 1 : 3)
  return { marks, more: events.length - marks.length }
}

export interface EventDetailData { team: TeamMember[]; enrollments: Enrollment[]; attendances: Attendance[]; guests: Guest[] }

const count = (n: number, word: string) => `${n} ${word}${n > 1 ? 's' : ''}`

/** Ce que la vue semaine dit d'une séance en plus de son horaire, une ligne par information. */
export function eventDetails({ slot, activity, session, state }: AgendaEvent, data: EventDetailData): string[] {
  const animators = data.team
    .filter((t) => t.activityId === activity.id && t.role === 'animateur')
    .map((t) => `${t.firstName} ${t.lastName}`)
  const marks = data.attendances.filter((m) => m.sessionId === session?.id)
  const guests = data.guests.filter((g) => g.sessionId === session?.id).length
  const enrolled = data.enrollments.filter((e) => e.slotId === slot.id && e.leftAt === null).length
  const people = state === 'done' || state === 'started'
    ? [
        count(marks.filter((m) => m.status === 'present').length, 'présent'),
        count(marks.filter((m) => m.status === 'absent').length, 'absent'),
        ...(guests ? [count(guests, 'invité')] : []),
      ].join(' · ')
    : count(enrolled, 'inscrit')
  return [
    ...(animators.length ? [`Animation : ${animators.join(', ')}`] : []),
    ...(state === 'cancelled'
      ? [[session?.cancelReason, session?.toMakeUp ? 'à rattraper' : ''].filter(Boolean).join(' · ')]
      : [people]),
    ...(session?.makesUpSessionId ? ['Rattrapage'] : []),
  ].filter(Boolean)
}
