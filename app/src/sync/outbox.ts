import { db, type Activity, type Attendance, type Calendar, type Enrollment, type Guest, type OutboxItem, type Session, type Slot, type TeamMember } from '../db/schema'
import { api } from '../api/client'

let lastCreatedAt = 0
const listeners = new Set<() => void>()

/** Appelé après chaque saisie mise en file ; retourne la fonction de désabonnement. */
export function onEnqueue(listener: () => void): () => void {
  listeners.add(listener)
  return () => listeners.delete(listener)
}

/** Une marque d'une autre personne (`by`) remplacée par la nôtre sans avoir été vue. */
export interface Conflict { sessionId: string; enrollmentId: string; by: string }
const conflictListeners = new Set<(conflicts: Conflict[]) => void>()

export function onConflict(listener: (conflicts: Conflict[]) => void): () => void {
  conflictListeners.add(listener)
  return () => conflictListeners.delete(listener)
}

export async function enqueue(type: OutboxItem['type'], payload: unknown): Promise<void> {
  // Strictement croissant : une présence ne doit jamais partir avant sa séance.
  lastCreatedAt = Math.max(Date.now(), lastCreatedAt + 1)
  await db.outbox.add({ id: crypto.randomUUID(), type, payload, createdAt: lastCreatedAt })
  listeners.forEach((listener) => listener())
}

/**
 * Envoie la file au serveur dans l'ordre. L'API est idempotente (id client) :
 * un rejeu après coupure réseau est sans effet. S'arrête à la première erreur.
 */
export async function flush(): Promise<number> {
  const items = (await db.outbox.orderBy('createdAt').toArray()).filter((i) => !i.rejected)
  if (items.length === 0) return 0
  const result = await api<{ rejected?: string[]; conflicts?: Conflict[] }>('/sync/push', { method: 'POST', body: JSON.stringify({ items }) })
  const rejected = new Set(result.rejected ?? [])
  const applied = items.filter((i) => !rejected.has(i.id)).map((i) => i.id)
  await db.transaction('rw', db.outbox, async () => {
    await db.outbox.bulkDelete(applied)
    for (const id of rejected) await db.outbox.update(id, { rejected: true })
  })
  if (result.conflicts?.length) conflictListeners.forEach((listener) => listener(result.conflicts!))
  return applied.length
}

/** Récupère le référentiel (activités, créneaux, inscriptions, sessions, présences) depuis le serveur. */
export async function pull(): Promise<number> {
  const data = await api<{
    calendar: Omit<Calendar, 'id'>; activities: Activity[]; team: TeamMember[]; slots: Slot[]; enrollments: Enrollment[]; sessions: Session[]; attendances: Attendance[]; guests: Guest[]
  }>('/sync/pull')
  const tables = [db.calendar, db.activities, db.team, db.slots, db.enrollments, db.sessions, db.attendances, db.guests, db.outbox]
  await db.transaction('rw', tables, async () => {
    // Les lignes dont une saisie attend (ou a été refusée) gardent leur état local.
    const local = new Set((await db.outbox.toArray()).map((i) => (i.payload as { id: string }).id))
    const fresh = <T extends { id: string }>(rows: T[]) => rows.filter((r) => !local.has(r.id))
    await db.calendar.put({ id: 'current', ...data.calendar })
    await db.activities.bulkPut(data.activities)
    // Rien n'est saisi localement : on remplace, pour qu'un rôle retiré disparaisse.
    await db.team.clear()
    await db.team.bulkPut(data.team)
    await db.slots.bulkPut(data.slots)
    await db.enrollments.bulkPut(data.enrollments)
    await db.sessions.bulkPut(fresh(data.sessions))
    await db.attendances.bulkPut(fresh(data.attendances))
    // Retiré sur un autre appareil : disparaît ici aussi.
    await db.guests.filter((g) => !local.has(g.id)).delete()
    await db.guests.bulkPut(fresh(data.guests))
  })
  return data.activities.length
}
