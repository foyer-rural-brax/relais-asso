import { db } from '../db/schema'
import type { Conflict } from './outbox'

/** Une phrase par séance et par personne : « Vos saisies ont remplacé celles de … : noms. » */
export async function describeConflicts(conflicts: Conflict[]): Promise<string[]> {
  const groups = new Map<string, Conflict[]>()
  for (const c of conflicts) groups.set(`${c.sessionId}|${c.by}`, [...(groups.get(`${c.sessionId}|${c.by}`) ?? []), c])
  return Promise.all([...groups.values()].map(async (group) => {
    const { sessionId, by } = group[0]!
    const session = await db.sessions.get(sessionId)
    const slot = session && await db.slots.get(session.slotId)
    const activity = slot && await db.activities.get(slot.activityId)
    const day = session && new Date(`${session.date}T12:00:00`).toLocaleDateString('fr-FR', { day: 'numeric', month: 'long' })
    const people = (await db.enrollments.bulkGet(group.map((c) => c.enrollmentId)))
      .map((e) => (e ? `${e.firstName} ${e.lastName}` : 'un inscrit'))
    const where = activity && day ? `${activity.name}, ${day} : vos` : 'Vos'
    return `${where} saisies ont remplacé celles de ${by} pour ${people.join(', ')}. Vérifiez la feuille.`
  }))
}
