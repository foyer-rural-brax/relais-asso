import { describe, expect, it } from 'vitest'
import { addMonths, dayMarks, eventDetails, leadingBlanks, monthDays, weekDays, weekNumber } from './agenda'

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

  it('numérote les semaines selon ISO 8601', () => {
    expect(['2026-01-01', '2026-12-24', '2027-01-03', '2027-01-04', '2027-03-29'].map(weekNumber)).toEqual([1, 52, 53, 1, 13])
  })

  it('montre d’abord ce qui est à faire quand la case déborde', () => {
    const events = (['done', 'done', 'upcoming', 'done', 'todo'] as const)
      .map((state) => ({ ...monthDays('2027-01', data, '2027-01-04')[3]!.events[0]!, state }))
    const full = dayMarks(events)
    expect([full.marks.map((e) => e.state), full.more]).toEqual([['todo'], 4])
    expect(dayMarks(events.slice(0, 3)).more).toBe(0)
  })

  it('met les activités suivies après les miennes, même plus urgentes', () => {
    const event = monthDays('2027-01', data, '2027-01-04')[3]!.events[0]!
    const events = [{ ...event, state: 'todo' as const }, { ...event, state: 'done' as const, activity: { ...event.activity, id: 'b' } }]
    expect(dayMarks(events, (e) => e.activity.id === 'a').marks.map((e) => e.state)).toEqual(['done', 'todo'])
  })

  it('ne colore pas le dimanche qui ouvre les vacances', () => {
    const days = monthDays('2026-12', data, '2026-12-22')
    expect([19, 20, 21, 27].map((d) => days[d - 1]!.schoolShade)).toEqual([false, false, true, true])
  })

  it('donne une semaine du lundi au dimanche, à cheval sur deux mois', () => {
    const dates = weekDays('2027-01-01', data, '2027-01-01').map((d) => d.date)
    expect([dates.length, dates[0], dates[6]]).toEqual([7, '2026-12-28', '2027-01-03'])
  })

  it('détaille une séance : présences ou motif d’annulation, rien avant qu’elle ait lieu', () => {
    const extra = { attendances: [{ id: 'm', sessionId: 'x', enrollmentId: 'e1', status: 'present' as const }], guests: [] }
    const [done, upcoming] = monthDays('2027-01', data, '2027-01-04').flatMap((d) => d.events)
    expect(eventDetails(done!, extra)).toEqual(['1 présent · 0 absent'])
    expect(eventDetails(upcoming!, extra)).toEqual([])
    const cancelled = { ...done!, state: 'cancelled' as const, session: { ...done!.session!, cancelReason: 'Salle fermée', toMakeUp: true } }
    expect(eventDetails(cancelled, extra)).toEqual(['Salle fermée · à rattraper'])
  })
})
