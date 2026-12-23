import 'fake-indexeddb/auto'
import { describe, it, expect, vi, beforeEach } from 'vitest'
import { db } from '../db/schema'
import { enqueue, flush, onEnqueue, pull } from './outbox'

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

describe('pertes de saisie', () => {
  it('conserve et signale les éléments refusés, sans les renvoyer', async () => {
    await enqueue('session.upsert', { id: 's1' })
    await enqueue('attendance.upsert', { id: 'a1' })
    const refused = (await db.outbox.orderBy('createdAt').toArray())[1]!.id
    const fetch = vi.fn(async () => new Response(JSON.stringify({ applied: 1, rejected: [refused] }), { status: 200 }))
    vi.stubGlobal('fetch', fetch)
    expect(await flush()).toBe(1)
    expect((await db.outbox.toArray()).map((i) => [i.id, i.rejected])).toEqual([[refused, true]])
    expect(await flush()).toBe(0)
    expect(fetch).toHaveBeenCalledTimes(1)
  })

  it('garde l’ordre de saisie dans la même milliseconde', async () => {
    vi.spyOn(Date, 'now').mockReturnValue(1)
    for (let n = 0; n < 20; n++) await enqueue('attendance.upsert', { n })
    const items = await db.outbox.orderBy('createdAt').toArray()
    expect(items.map((i) => (i.payload as { n: number }).n)).toEqual([...Array(20).keys()])
  })

  it('prévient à chaque saisie pour lancer l’envoi', async () => {
    const listener = vi.fn()
    const stop = onEnqueue(listener)
    await enqueue('session.validate', { id: 's1' })
    stop()
    expect(listener).toHaveBeenCalledOnce()
  })

  it('n’écrase pas une saisie pas encore envoyée avec l’état du serveur', async () => {
    await db.attendances.put({ id: 'at9', sessionId: 's9', enrollmentId: 'e9', status: 'absent' })
    await enqueue('attendance.upsert', { id: 'at9' })
    vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({
      calendar: { zone: 'C', holidays: [] }, activities: [], team: [], slots: [], enrollments: [], sessions: [],
      attendances: [{ id: 'at9', sessionId: 's9', enrollmentId: 'e9', status: 'present' }], guests: [],
    }), { status: 200 })))
    await pull()
    expect((await db.attendances.get('at9'))?.status).toBe('absent')
  })
})

describe('pull', () => {
  it('stocke le référentiel reçu dans IndexedDB', async () => {
    await db.activities.clear()
    vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({
      calendar: { zone: 'C', holidays: [] },
      team: [{ id: 'a2:p9:animateur', activityId: 'a2', personId: 'p9', firstName: 'Ada', lastName: 'L', role: 'animateur' }],
      activities: [{ id: 'a2', name: 'Yoga', category: 'Sport' }, { id: 'a1', name: 'Théâtre', category: 'Culture' }],
      slots: [{ id: 'sl1', activityId: 'a2', label: '', weekday: 2, startTime: '18:30', endTime: '19:30' }],
      enrollments: [{ id: 'e1', slotId: 'sl1', personId: 'p1', firstName: 'Léa', lastName: 'Martin', leftAt: null }],
      sessions: [{ id: 's1', slotId: 'sl1', date: '2026-12-17' }],
      attendances: [{ id: 'at1', sessionId: 's1', enrollmentId: 'e1', status: 'present' }], guests: [],
    }), { status: 200 })))
    expect(await pull()).toBe(2)
    expect((await db.activities.toArray()).map((a) => a.name).sort()).toEqual(['Théâtre', 'Yoga'])
    expect(await db.team.where('activityId').equals('a2').count()).toBe(1)
    expect(await db.slots.where('activityId').equals('a2').count()).toBe(1)
    expect((await db.enrollments.get('e1'))?.firstName).toBe('Léa')
    expect((await db.attendances.where('enrollmentId').equals('e1').toArray())[0]?.status).toBe('present')
  })
})
