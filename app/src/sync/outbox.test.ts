import 'fake-indexeddb/auto'
import { describe, it, expect, vi, beforeEach } from 'vitest'
import { db } from '../db/schema'
import { enqueue, flush, pull } from './outbox'

beforeEach(async () => { await db.outbox.clear(); vi.restoreAllMocks() })

describe('outbox', () => {
  it('empile puis vide la file après acquittement du serveur', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => new Response('{}', { status: 200 })))
    await enqueue('session.upsert', { id: 's1' })
    await enqueue('attendance.upsert', { id: 'a1' })
    expect(await db.outbox.count()).toBe(2)
    expect(await flush()).toBe(2)
    expect(await db.outbox.count()).toBe(0)
  })

  it('conserve la file si le serveur échoue', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => new Response('err', { status: 500 })))
    await enqueue('session.upsert', { id: 's1' })
    await expect(flush()).rejects.toThrow()
    expect(await db.outbox.count()).toBe(1)
  })
})

describe('pull', () => {
  it('stocke le référentiel reçu dans IndexedDB', async () => {
    await db.activities.clear()
    vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({
      activities: [{ id: 'a2', name: 'Yoga', category: 'Sport' }, { id: 'a1', name: 'Théâtre', category: 'Culture' }],
      slots: [{ id: 'sl1', activityId: 'a2', label: '', weekday: 2, startTime: '18:30', endTime: '19:30' }],
      enrollments: [{ id: 'e1', slotId: 'sl1', personId: 'p1', firstName: 'Léa', lastName: 'Martin', leftAt: null }],
      sessions: [{ id: 's1', slotId: 'sl1', date: '2026-12-17' }],
      attendances: [{ id: 'at1', sessionId: 's1', enrollmentId: 'e1', present: true }],
    }), { status: 200 })))
    expect(await pull()).toBe(2)
    expect((await db.activities.toArray()).map((a) => a.name).sort()).toEqual(['Théâtre', 'Yoga'])
    expect(await db.slots.where('activityId').equals('a2').count()).toBe(1)
    expect((await db.enrollments.get('e1'))?.firstName).toBe('Léa')
    expect((await db.attendances.where('enrollmentId').equals('e1').toArray())[0]?.present).toBe(true)
  })
})
