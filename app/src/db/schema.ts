import Dexie, { type EntityTable } from 'dexie'

export interface Activity {
  id: string; name: string; category: string; description?: string
  runsSchoolHolidays?: boolean; runsPublicHolidays?: boolean
}
/** Vacances scolaires de la zone de l'association ; une seule ligne, id « current ». */
export interface Calendar { id: string; zone: string; holidays: { name: string; start: string; end: string }[] }
export interface Contact { email?: string | null; phone?: string | null }
export interface FamilyContact extends Contact { firstName: string; lastName: string }
export interface TeamMember extends Contact {
  id: string; activityId: string; personId: string; firstName: string; lastName: string; role: 'animateur' | 'referent' | 'correspondant'
}
/** Créneau hebdomadaire d'une activité : weekday 1 (lundi) à 7, startTime et endTime « HH:MM » (heure locale du foyer). */
export interface Slot {
  id: string; activityId: string; label: string; weekday: number; startTime: string; endTime: string
  /** null = comme l'activité. */
  runsSchoolHolidays?: boolean | null; runsPublicHolidays?: boolean | null
}
/** Inscription d'une personne à un créneau ; leftAt renseigné = a quitté le créneau (reste visible dans les sessions passées). */
export interface Enrollment extends Contact {
  id: string; slotId: string; personId: string; firstName: string; lastName: string; leftAt: string | null
  /** Membre de la famille qui l'a inscrite, à joindre à sa place ; null = elle-même. */
  contact?: FamilyContact | null
}
/** Une session = une date réelle d'un créneau (« séance » dans le cahier des charges). */
/** validatedAt renseigné = appel terminé. */
/** cancelledAt renseigné = la séance n'a pas eu lieu. */
export interface Session {
  id: string; slotId: string; date: string; validatedAt?: string | null
  cancelledAt?: string | null; cancelReason?: string
}
/** Une présence = une inscription à une session. present null = non renseigné. Id déterministe (sync/ids.ts). */
export interface Attendance { id: string; sessionId: string; enrollmentId: string; present: boolean | null }
/** File d'envoi : chaque mutation locale y est empilée jusqu'à acquittement du serveur. */
export interface OutboxItem {
  id: string
  type: 'session.upsert' | 'attendance.upsert' | 'session.validate' | 'session.cancel' | 'session.restore'
  /** Toujours un objet avec l'id de la ligne visée. */
  payload: unknown
  createdAt: number
  /** Refusé par le serveur : conservé pour le signaler, jamais renvoyé. */
  rejected?: boolean
}

export const db = new Dexie('relais-asso') as Dexie & {
  activities: EntityTable<Activity, 'id'>
  team: EntityTable<TeamMember, 'id'>
  calendar: EntityTable<Calendar, 'id'>
  slots: EntityTable<Slot, 'id'>
  enrollments: EntityTable<Enrollment, 'id'>
  sessions: EntityTable<Session, 'id'>
  attendances: EntityTable<Attendance, 'id'>
  outbox: EntityTable<OutboxItem, 'id'>
}

db.version(1).stores({
  activities: 'id, category',
  slots: 'id, activityId',
  enrollments: 'id, slotId, personId',
  sessions: 'id, slotId, date',
  attendances: 'id, sessionId, enrollmentId',
  outbox: 'id, createdAt',
})
db.version(2).stores({ team: 'id, activityId' })
db.version(3).stores({ calendar: 'id' })
