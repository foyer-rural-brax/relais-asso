import 'fake-indexeddb/auto'
import { describe, expect, it } from 'vitest'
import { db } from '../db/schema'
import { describeConflicts } from './conflicts'

describe('saisies remplacées', () => {
  it('nomme la séance, la personne et les inscrits, en une phrase par séance', async () => {
    await db.activities.put({ id: 'a', name: 'Yoga', category: '' })
    await db.slots.put({ id: 'sl', activityId: 'a', label: '', weekday: 2, startTime: '18:00', endTime: '19:00' })
    await db.sessions.put({ id: 's', slotId: 'sl', date: '2026-12-15' })
    await db.enrollments.bulkPut(['Martin', 'Durand'].map((lastName, i) =>
      ({ id: `e${i}`, slotId: 'sl', personId: `p${i}`, firstName: 'A', lastName, leftAt: null })))
    const conflicts = ['e0', 'e1'].map((enrollmentId) => ({ sessionId: 's', enrollmentId, by: 'Marion Cazes' }))
    expect(await describeConflicts(conflicts)).toEqual(
      ['Yoga, 15 décembre : vos saisies ont remplacé celles de Marion Cazes pour A Martin, A Durand. Vérifiez la feuille.'])
  })
})
