import { describe, expect, it } from 'vitest'
import { addMonths, leadingBlanks, monthDays } from './agenda'

const data = {
  activities: [{ id: 'a', name: 'Gym', category: '' }],
  slots: [{ id: 's', activityId: 'a', label: '', weekday: 1, startTime: '18:00', endTime: '19:00' }],
  sessions: [{ id: 'x', slotId: 's', date: '2027-01-04', validatedAt: '2027-01-04T19:00:00Z' }],
  attendances: [],
  calendar: { id: 'current', zone: 'C', holidays: [{ name: 'Vacances de Noël', start: '2026-12-20', end: '2027-01-03' }] },
}

describe('calendrier', () => {
  it('passe d’un mois à l’autre et commence la semaine le lundi', () => {
    expect([addMonths('2026-12', 1), addMonths('2027-01', -1)]).toEqual(['2027-01', '2026-12'])
    expect(leadingBlanks('2027-01')).toBe(4) // le 1er janvier 2027 est un vendredi
  })

  it('distingue les appels faits, manquants et à venir', () => {
    const states = monthDays('2027-01', data, '2027-01-11').flatMap((d) => d.events.map((e) => [e.date, e.state]))
    expect(states).toEqual([['2027-01-04', 'done'], ['2027-01-11', 'todo'], ['2027-01-18', 'upcoming'], ['2027-01-25', 'upcoming']])
  })

  it('signale vacances et jours fériés, sans séance ces jours-là', () => {
    const days = monthDays('2026-12', data, '2026-12-22')
    expect(days[24]).toMatchObject({ publicHoliday: 'Noël', schoolHoliday: 'Vacances de Noël' })
    expect(days.flatMap((d) => d.events.map((e) => e.date))).toEqual(['2026-12-07', '2026-12-14'])
  })
})
