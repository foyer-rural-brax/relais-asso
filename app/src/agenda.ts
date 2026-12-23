/** Calendrier d'un mois : séances à venir et passées, vacances et jours fériés. */
import { callState, localDate, type CallState } from './call/call'
import { isClosed, publicHoliday, schoolHoliday } from './calendar'
import type { Activity, Attendance, Calendar, Session, Slot } from './db/schema'

export type EventState = CallState | 'upcoming'
export interface AgendaEvent { slot: Slot; activity: Activity; date: string; state: EventState }
export interface Day { date: string; publicHoliday?: string; schoolHoliday?: string; events: AgendaEvent[] }

export interface AgendaData {
  activities: Activity[]; slots: Slot[]; sessions: Session[]; attendances: Attendance[]; calendar?: Calendar
}

/** Mois voisin, au format AAAA-MM. */
export function addMonths(month: string, offset: number): string {
  const [year, m] = month.split('-').map(Number)
  return localDate(new Date(year!, m! - 1 + offset, 1, 12)).slice(0, 7)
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
      return [{ slot, activity, date, state }]
    })
    events.sort((a, b) => (a.slot.startTime ?? '').localeCompare(b.slot.startTime ?? '') || a.activity.name.localeCompare(b.activity.name, 'fr'))
    return { date, publicHoliday: publicHoliday(date), schoolHoliday: schoolHoliday(date, data.calendar), events }
  })
}
