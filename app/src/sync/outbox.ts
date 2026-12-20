import { db, type Activity, type Attendance, type Member, type OutboxItem, type Session } from '../db/schema'
import { api } from '../api/client'

export async function enqueue(type: OutboxItem['type'], payload: unknown): Promise<void> {
  await db.outbox.add({ id: crypto.randomUUID(), type, payload, createdAt: Date.now() })
}

/**
 * Envoie la file au serveur dans l'ordre. L'API est idempotente (id client) :
 * un rejeu après coupure réseau est sans effet. S'arrête à la première erreur.
 */
export async function flush(): Promise<number> {
  const items = await db.outbox.orderBy('createdAt').toArray()
  if (items.length === 0) return 0
  await api('/sync/push', { method: 'POST', body: JSON.stringify({ items }) })
  await db.outbox.bulkDelete(items.map((i) => i.id))
  return items.length
}

/** Récupère le référentiel (activités, inscrits, séances) depuis le serveur. */
export async function pull(): Promise<number> {
  const data = await api<{ activities: Activity[]; members: Member[]; sessions: Session[]; attendances: Attendance[] }>('/sync/pull')
  await db.transaction('rw', db.activities, db.members, db.sessions, db.attendances, async () => {
    await db.activities.bulkPut(data.activities)
    await db.members.bulkPut(data.members)
    await db.sessions.bulkPut(data.sessions)
    await db.attendances.bulkPut(data.attendances)
  })
  return data.activities.length
}
