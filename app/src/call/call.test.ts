import 'fake-indexeddb/auto'
import { beforeEach, describe, expect, it } from 'vitest'
import { db, type Enrollment } from '../db/schema'
import { lastOccurrence, markAllPresent, propose, sheet, toggle, validate } from './call'

const enrolled = (id: string, lastName: string, leftAt: string | null = null): Enrollment =>
  ({ id, slotId: 'sl1', personId: id, firstName: 'A', lastName, leftAt })
const slot = (id: string, weekday: number) =>
  ({ id, activityId: 'a', label: '', weekday, startTime: '18:00', endTime: '19:00' })

beforeEach(async () => { await Promise.all([db.outbox.clear(), db.sessions.clear(), db.attendances.clear()]) })

async function lines() {
  return sheet([enrolled('e1', 'Durand'), enrolled('e2', 'Martin')], await db.attendances.toArray())
}

describe('date proposée', () => {
  // 2027-01-07 est un jeudi (4).
  it('prend la séance du jour, sinon la plus récente', () => {
    expect(lastOccurrence(4, '2027-01-07')).toBe('2027-01-07')
    expect(lastOccurrence(5, '2027-01-07')).toBe('2027-01-01')
    expect(propose([slot('mar', 2), slot('jeu', 4)], '2027-01-07')).toEqual({ slotId: 'jeu', date: '2027-01-07' })
    expect(propose([slot('mar', 2), slot('sam', 6)], '2027-01-07')).toEqual({ slotId: 'mar', date: '2027-01-05' })
    expect(propose([], '2027-01-07')).toBeNull()
  })
})

describe('feuille', () => {
  it('trie par nom et cache les partis jamais pointés', () => {
    const people = [enrolled('e2', 'Martin'), enrolled('e1', 'Durand'), enrolled('e3', 'Petit', '2026-11-01')]
    expect(sheet(people, []).map((l) => l.enrollment.id)).toEqual(['e1', 'e2'])
    const past = [{ id: 'x', sessionId: 's', enrollmentId: 'e3', present: true }]
    expect(sheet(people, past).map((l) => l.enrollment.id)).toEqual(['e1', 'e2', 'e3'])
  })
})

describe('appel', () => {
  it('fait tourner les trois états, même sur des touches rapprochées', async () => {
    await Promise.all([toggle('sl1', '2027-01-07', 'e1'), toggle('sl1', '2027-01-07', 'e1')])
    expect((await lines())[0]!.present).toBe(false)
    await toggle('sl1', '2027-01-07', 'e1')
    expect((await lines())[0]!.present).toBeNull()
    const types = (await db.outbox.orderBy('createdAt').toArray()).map((i) => i.type)
    expect(types).toEqual(['session.upsert', 'attendance.upsert', 'attendance.upsert', 'attendance.upsert'])
  })

  it('passe les non renseignés à absent à la validation, puis ne propose plus que présent ou absent', async () => {
    await toggle('sl1', '2027-01-07', 'e1')
    await validate('sl1', '2027-01-07', await lines())
    expect((await lines()).map((l) => l.present)).toEqual([true, false])
    expect((await db.sessions.toArray())[0]!.validatedAt).toBeTruthy()
    await toggle('sl1', '2027-01-07', 'e2')
    await toggle('sl1', '2027-01-07', 'e2')
    expect((await lines())[1]!.present).toBe(false)
  })

  it('« Tous présents » marque tout le monde', async () => {
    await toggle('sl1', '2027-01-07', 'e1')
    await toggle('sl1', '2027-01-07', 'e1')
    await markAllPresent('sl1', '2027-01-07', ['e1', 'e2'])
    expect((await lines()).map((l) => l.present)).toEqual([true, true])
  })
})
