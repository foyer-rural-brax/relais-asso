import 'fake-indexeddb/auto'
import Dexie from 'dexie'
import { describe, expect, it } from 'vitest'

describe('base locale', () => {
  it('convertit le booléen `present` en état, file d’envoi comprise', async () => {
    const old = new Dexie('relais-asso')
    old.version(1).stores({
      activities: 'id, category', slots: 'id, activityId', enrollments: 'id, slotId, personId',
      sessions: 'id, slotId, date', attendances: 'id, sessionId, enrollmentId', outbox: 'id, createdAt',
    })
    old.version(3).stores({ team: 'id, activityId', calendar: 'id' })
    await old.table('attendances').bulkAdd([true, false, null].map((present, i) => ({ id: `a${i}`, sessionId: 's', enrollmentId: `e${i}`, present })))
    await old.table('outbox').add({ id: 'o', type: 'attendance.upsert', createdAt: 1, payload: { id: 'a0', present: true } })
    old.close()

    const { db } = await import('./schema')
    expect((await db.attendances.orderBy('id').toArray()).map((a) => a.status)).toEqual(['present', 'absent', null])
    expect((await db.outbox.get('o'))!.payload).toEqual({ id: 'a0', status: 'present' })
  })
})
