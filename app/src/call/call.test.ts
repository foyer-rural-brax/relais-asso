import 'fake-indexeddb/auto'
import { beforeEach, describe, expect, it } from 'vitest'
import { db, type Enrollment } from '../db/schema'
import { addGuest, callState, cancelSession, removeGuest, dues, scheduleMakeUp, setStatus, lastOccurrence, missingCalls, markAllPresent, occurrences, restoreSession, sheet, toggle, upcoming, validate } from './call'

const enrolled = (id: string, lastName: string, leftAt: string | null = null): Enrollment =>
  ({ id, slotId: 'sl1', personId: id, firstName: 'A', lastName, leftAt })
const slot = (id: string, weekday: number) =>
  ({ id, activityId: 'a', label: '', weekday, startTime: '18:00', endTime: '19:00' })

beforeEach(async () => { await Promise.all([db.outbox.clear(), db.sessions.clear(), db.attendances.clear(), db.guests.clear()]) })

async function lines() {
  return sheet([enrolled('e1', 'Durand'), enrolled('e2', 'Martin')], await db.attendances.toArray())
}

describe('liste des séances', () => {
  // 2027-01-07 est un jeudi (4).
  it('donne les dates passées des créneaux, la plus récente d’abord', () => {
    expect(lastOccurrence(4, '2027-01-07')).toBe('2027-01-07')
    const list = occurrences([slot('mar', 2), slot('jeu', 4)], [], '2027-01-07', 2)
    expect(list.map((o) => `${o.slot.id} ${o.date}`))
      .toEqual(['jeu 2027-01-07', 'mar 2027-01-05', 'jeu 2026-12-31', 'mar 2026-12-29'])
  })

  it('garde une séance saisie hors du jour habituel, sans doublon ni date future', () => {
    const recorded = ['2027-01-06', '2027-01-07', '2027-01-09'].map((date) => ({ id: date, slotId: 'jeu', date }))
    const list = occurrences([slot('jeu', 4)], recorded, '2027-01-07', 1)
    expect(list.map((o) => o.date)).toEqual(['2027-01-07', '2027-01-06'])
  })
})

describe('feuille', () => {
  it('trie par nom et cache les partis jamais pointés', () => {
    const people = [enrolled('e2', 'Martin'), enrolled('e1', 'Durand'), enrolled('e3', 'Petit', '2026-11-01')]
    expect(sheet(people, []).map((l) => l.enrollment.id)).toEqual(['e1', 'e2'])
    const past = [{ id: 'x', sessionId: 's', enrollmentId: 'e3', status: 'present' as const }]
    expect(sheet(people, past).map((l) => l.enrollment.id)).toEqual(['e1', 'e2', 'e3'])
  })
})

describe('appel', () => {
  it('fait tourner les trois états, même sur des touches rapprochées', async () => {
    await Promise.all([toggle('sl1', '2027-01-07', 'e1'), toggle('sl1', '2027-01-07', 'e1')])
    expect((await lines())[0]!.status).toBe('absent')
    await toggle('sl1', '2027-01-07', 'e1')
    expect((await lines())[0]!.status).toBeNull()
    const types = (await db.outbox.orderBy('createdAt').toArray()).map((i) => i.type)
    expect(types).toEqual(['session.upsert', 'attendance.upsert', 'attendance.upsert', 'attendance.upsert'])
  })

  it('passe les non renseignés à absent à la validation, puis ne propose plus que présent ou absent', async () => {
    await toggle('sl1', '2027-01-07', 'e1')
    await validate('sl1', '2027-01-07', await lines())
    expect((await lines()).map((l) => l.status)).toEqual(['present', 'absent'])
    expect((await db.sessions.toArray())[0]!.validatedAt).toBeTruthy()
    await toggle('sl1', '2027-01-07', 'e2')
    await toggle('sl1', '2027-01-07', 'e2')
    expect((await lines())[1]!.status).toBe('absent')
  })

  it('« Tous présents » marque tout le monde', async () => {
    await toggle('sl1', '2027-01-07', 'e1')
    await toggle('sl1', '2027-01-07', 'e1')
    await markAllPresent('sl1', '2027-01-07', ['e1', 'e2'])
    expect((await lines()).map((l) => l.status)).toEqual(['present', 'present'])
  })
})

describe('séance annulée', () => {
  it('propose les prochaines séances, sans celle du jour ni les jours fermés', () => {
    // 2027-01-07 est un jeudi (4).
    const list = upcoming([slot('jeu', 4), slot('mar', 2)], '2027-01-07', 2, (_, date) => date === '2027-01-12')
    expect(list.map((o) => `${o.slot.id} ${o.date}`)).toEqual(['jeu 2027-01-14', 'mar 2027-01-19', 'jeu 2027-01-21'])
  })

  it('se déclare hors ligne, avec son motif, puis se rétablit sans perdre les marques', async () => {
    await toggle('sl1', '2027-01-07', 'e1')
    await cancelSession('sl1', '2027-01-07', '  Salle fermée ')
    const [session] = await db.sessions.toArray()
    expect(callState(session, await db.attendances.toArray())).toBe('cancelled')
    expect(session!.cancelReason).toBe('Salle fermée')

    await restoreSession('sl1', '2027-01-07')
    expect(callState((await db.sessions.toArray())[0], await db.attendances.toArray())).toBe('started')
    const queued = await db.outbox.orderBy('createdAt').toArray()
    expect(queued.map((i) => i.type)).toEqual(['session.upsert', 'attendance.upsert', 'session.cancel', 'session.restore'])
  })
})

describe('cours hebdomadaires et rattrapages', () => {
  const weekly = { id: 'slw', activityId: 'a', label: '', weekday: null, startTime: null, endTime: null }

  it('date une feuille par semaine, au lundi, sans la proposer à l’annulation', () => {
    expect(occurrences([weekly], [], '2027-01-07', 2).map((o) => o.date)).toEqual(['2027-01-04', '2026-12-28'])
    expect(upcoming([weekly], '2027-01-07', 2)).toEqual([])
  })

  it('garde « pas de cours » et « annulé » à la validation, et liste ce qui reste dû', async () => {
    const people = [enrolled('e1', 'Durand'), enrolled('e2', 'Martin'), enrolled('e3', 'Petit')]
    await setStatus('slw', '2027-01-04', 'e1', 'cancelled')
    await setStatus('slw', '2027-01-04', 'e2', 'no_class')
    await validate('slw', '2027-01-04', sheet(people, await db.attendances.toArray()))
    const after = async () => sheet(people, await db.attendances.toArray()).map((l) => l.status)
    expect(await after()).toEqual(['cancelled', 'no_class', 'absent'])

    const due = async () => dues([weekly], await db.sessions.toArray(), await db.attendances.toArray(), people)
    expect((await due()).map((d) => d.enrollment?.lastName)).toEqual(['Durand'])
    await setStatus('slw', '2027-01-04', 'e1', 'cancelled', '2027-01-09')
    expect(await due()).toEqual([])
  })

  it('une séance annulée reste due jusqu’à son rattrapage', async () => {
    const due = async () => dues([slot('jeu', 4)], await db.sessions.toArray(), await db.attendances.toArray(), [])
    await cancelSession('jeu', '2027-01-07', '', true)
    const [cancelled] = await db.sessions.toArray()
    expect((await due()).map((d) => d.date)).toEqual(['2027-01-07'])

    await scheduleMakeUp('jeu', '2027-01-09', cancelled!.id)
    expect(await due()).toEqual([])
    await expect(scheduleMakeUp('jeu', '2027-01-07', cancelled!.id)).rejects.toThrow('existe déjà')
  })
})

describe('non-inscrits', () => {
  it('note puis retire une personne, après avoir mis la séance en file', async () => {
    await addGuest('sl1', '2027-01-07', { firstName: ' Zoé ', lastName: 'Blanc', comment: '' })
    const [guest] = await db.guests.toArray()
    expect(guest!.firstName).toBe('Zoé')
    await removeGuest(guest!.id)
    expect(await db.guests.count()).toBe(0)
    const types = (await db.outbox.orderBy('createdAt').toArray()).map((i) => i.type)
    expect(types).toEqual(['session.upsert', 'guest.upsert', 'guest.delete'])
  })
})

describe('appels manquants', () => {
  it('compte les séances passées ni validées ni annulées', () => {
    const recorded = [
      { id: 'a', slotId: 'jeu', date: '2026-12-31', validatedAt: '2026-12-31T20:00:00Z' },
      { id: 'b', slotId: 'jeu', date: '2026-12-24', cancelledAt: '2026-12-20T10:00:00Z' },
      { id: 'c', slotId: 'jeu', date: '2026-12-17' },
    ]
    const dates = missingCalls([slot('jeu', 4)], recorded, '2027-01-07').map((o) => o.date)
    expect(dates.slice(0, 2)).toEqual(['2026-12-17', '2026-12-10'])
    expect(dates).not.toContain('2027-01-07')
  })

  it('attend la fin de la semaine pour un cours hebdomadaire', () => {
    const weekly = { ...slot('g', 1), weekday: null, startTime: null, endTime: null }
    expect(missingCalls([weekly], [], '2027-01-10')[0]!.date).toBe('2026-12-28')
  })
})
