import Dexie, { type EntityTable } from 'dexie'

export interface Activity {
  id: string; name: string; category: string; description?: string
  runsSchoolHolidays?: boolean; runsPublicHolidays?: boolean
  /** weekly : cours à horaire individuel, une feuille par semaine (datée du lundi). */
  recurrence?: 'fixed' | 'weekly'
}
/** Créneau d'une activité hebdomadaire : sans jour ni heure. */
export const isWeekly = (slot: Slot | undefined) => slot !== undefined && slot.weekday === null
/** Vacances scolaires de la zone de l'association ; une seule ligne, id « current ». */
export interface Calendar { id: string; zone: string; holidays: { name: string; start: string; end: string }[] }
export interface Contact { email?: string | null; phone?: string | null }
export interface FamilyContact extends Contact { firstName: string; lastName: string }
export interface TeamMember extends Contact {
  id: string; activityId: string; personId: string; firstName: string; lastName: string; role: 'animateur' | 'referent' | 'correspondant'
}
/** Créneau d'une activité : weekday 1 (lundi) à 7, startTime et endTime « HH:MM » (heure locale du foyer). */
export interface Slot {
  id: string; activityId: string; label: string
  /** null (avec les heures) si et seulement si l'activité est hebdomadaire : voir isWeekly. */
  weekday: number | null; startTime: string | null; endTime: string | null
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
  toMakeUp?: boolean
  /** Renseigné : rattrapage de cette séance annulée. */
  makesUpSessionId?: string | null
}
/** no_class (pas de cours) et cancelled (à rattraper) : activités hebdomadaires seulement ; null = non renseigné. */
export type Status = 'present' | 'absent' | 'no_class' | 'cancelled'
/** Une présence = une inscription à une session. Id déterministe (sync/ids.ts). */
export interface Attendance { id: string; sessionId: string; enrollmentId: string; status: Status | null; madeUpOn?: string | null }
/** Personne présente mais non inscrite : hors du référentiel, sans coordonnées. */
export interface Guest { id: string; sessionId: string; firstName: string; lastName: string; comment: string }
/** File d'envoi : chaque mutation locale y est empilée jusqu'à acquittement du serveur. */
export interface OutboxItem {
  id: string
  type: 'session.upsert' | 'attendance.upsert' | 'session.validate' | 'session.cancel' | 'session.restore' | 'guest.upsert' | 'guest.delete'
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
  guests: EntityTable<Guest, 'id'>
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
// Le booléen `present` devient l'état `status`, y compris dans la file d'envoi.
db.version(4).stores({}).upgrade(async (tx) => {
  const convert = (row: { present?: boolean | null; status?: Status | null }) => {
    if (!('present' in row)) return
    row.status = row.present === null ? null : row.present ? 'present' : 'absent'
    delete row.present
  }
  await tx.table('attendances').toCollection().modify(convert)
  await tx.table('outbox').where('id').notEqual('').modify((item: OutboxItem) => {
    if (item.type === 'attendance.upsert') convert(item.payload as Parameters<typeof convert>[0])
  })
})
db.version(5).stores({ guests: 'id, sessionId' })
