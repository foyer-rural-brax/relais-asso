import 'fake-indexeddb/auto'
import { describe, it, expect, vi, beforeEach } from 'vitest'
import { db } from '../db/schema'
import { enqueue, flush } from './outbox'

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
