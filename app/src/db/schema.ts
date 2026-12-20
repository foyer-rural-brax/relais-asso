import Dexie, { type EntityTable } from 'dexie'

export interface Activity { id: string; name: string; category: string }
export interface Member { id: string; activityId: string; firstName: string; lastName: string }
export interface Session { id: string; activityId: string; date: string }
/** Une présence = un inscrit à une séance. Ajout seul, id généré côté client (UUID). */
export interface Attendance { id: string; sessionId: string; memberId: string; present: boolean }
/** File d'envoi : chaque mutation locale y est empilée jusqu'à acquittement du serveur. */
export interface OutboxItem { id: string; type: 'session.upsert' | 'attendance.upsert'; payload: unknown; createdAt: number }

export const db = new Dexie('relais-asso') as Dexie & {
  activities: EntityTable<Activity, 'id'>
  members: EntityTable<Member, 'id'>
  sessions: EntityTable<Session, 'id'>
  attendances: EntityTable<Attendance, 'id'>
  outbox: EntityTable<OutboxItem, 'id'>
}

db.version(1).stores({
  activities: 'id, category',
  members: 'id, activityId',
  sessions: 'id, activityId, date',
  attendances: 'id, sessionId, memberId',
  outbox: 'id, createdAt',
})
