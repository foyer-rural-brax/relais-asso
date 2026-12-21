import Dexie, { type EntityTable } from 'dexie'

export interface Activity { id: string; name: string; category: string }
/** Créneau hebdomadaire d'une activité : weekday 1 (lundi) à 7, startTime et endTime « HH:MM » (heure locale du foyer). */
export interface Slot { id: string; activityId: string; label: string; weekday: number; startTime: string; endTime: string }
/** Inscription d'une personne à un créneau ; leftAt renseigné = a quitté le créneau (reste visible dans les sessions passées). */
export interface Enrollment { id: string; slotId: string; personId: string; firstName: string; lastName: string; leftAt: string | null }
/** Une session = une date réelle d'un créneau (« séance » dans le cahier des charges). */
export interface Session { id: string; slotId: string; date: string }
/** Une présence = une inscription à une session. Ajout seul, id généré côté client (UUID). */
export interface Attendance { id: string; sessionId: string; enrollmentId: string; present: boolean }
/** File d'envoi : chaque mutation locale y est empilée jusqu'à acquittement du serveur. */
export interface OutboxItem { id: string; type: 'session.upsert' | 'attendance.upsert'; payload: unknown; createdAt: number }

export const db = new Dexie('relais-asso') as Dexie & {
  activities: EntityTable<Activity, 'id'>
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
