import { describe, expect, it } from 'vitest'
import { isClosed, publicHoliday } from './calendar'
import { occurrences } from './call/call'

const calendar = { id: 'current', zone: 'C', holidays: [{ name: 'Vacances de Noël', start: '2026-12-20', end: '2027-01-03' }] }
const slot = { id: 's', activityId: 'a', label: '', weekday: 1, startTime: '18:00', endTime: '19:00' }
const activity = { id: 'a', name: 'A', category: '', runsSchoolHolidays: false, runsPublicHolidays: false }

describe('vacances et jours fériés', () => {
  it('calcule les jours fériés, mobiles compris', () => {
    expect(['2027-03-29', '2027-05-06', '2027-05-17', '2026-12-25'].map(publicHoliday))
      .toEqual(['Lundi de Pâques', 'Ascension', 'Lundi de Pentecôte', 'Noël'])
    expect(publicHoliday('2027-03-30')).toBeUndefined()
  })

  it('ferme par défaut, le créneau pouvant forcer le réglage de l’activité', () => {
    expect(isClosed('2026-12-21', slot, activity, calendar)).toBe(true)
    expect(isClosed('2027-01-04', slot, activity, calendar)).toBe(false)
    expect(isClosed('2026-12-21', { ...slot, runsSchoolHolidays: true }, activity, calendar)).toBe(false)
    const open = { ...activity, runsSchoolHolidays: true }
    expect(isClosed('2026-12-21', { ...slot, runsSchoolHolidays: null }, open, calendar)).toBe(false)
    expect(isClosed('2026-12-21', { ...slot, runsSchoolHolidays: false }, open, calendar)).toBe(true)
    // Ouvert pendant les vacances ne veut pas dire ouvert le jour de Noël.
    expect(isClosed('2026-12-25', slot, open, calendar)).toBe(true)
  })

  it('retire les jours fermés de la liste, sauf un appel déjà saisi', () => {
    const closed = (date: string) => isClosed(date, slot, activity, calendar)
    const list = (recorded: { id: string; slotId: string; date: string }[]) =>
      occurrences([slot], recorded, '2027-01-04', 3, (_slot, date) => closed(date)).map((o) => o.date)
    expect(list([])).toEqual(['2027-01-04'])
    expect(list([{ id: 'x', slotId: 's', date: '2026-12-21' }])).toEqual(['2027-01-04', '2026-12-21'])
  })
})

describe('créneau hebdomadaire', () => {
  const weekly = { id: 'w', activityId: 'a', label: '', weekday: null, startTime: null, endTime: null }
  const noel = { id: 'current', zone: 'C', holidays: [{ name: 'Noël', start: '2026-12-19', end: '2027-01-03' }] }

  it('n’a pas de feuille pour une semaine entière de vacances, mais en a une malgré un jour férié', () => {
    expect(isClosed('2026-12-21', weekly, undefined, noel)).toBe(true)
    expect(isClosed('2026-12-14', weekly, undefined, noel)).toBe(false)
    expect(isClosed('2027-05-03', weekly, undefined, noel)).toBe(false)
  })
})
