import { describe, expect, it } from 'vitest'
import { members, myPart, slotName } from './activity'

const e = (slotId: string, personId: string, lastName: string, leftAt: string | null = null) =>
  ({ id: `${slotId}-${personId}`, slotId, personId, firstName: 'A', lastName, leftAt })

describe('fiche d’activité', () => {
  const all = [e('s1', 'p2', 'Martin'), e('s1', 'p1', 'Durand'), e('s2', 'p1', 'Durand'), e('s2', 'p3', 'Petit', '2026-11-01')]

  it('compte chaque personne une fois, sans les partis', () => {
    expect(members(all).map((m) => m.lastName)).toEqual(['Durand', 'Martin'])
    expect(members(all, 's2').map((m) => m.lastName)).toEqual(['Durand'])
  })

  it('dit en une phrase la part de la personne connectée', () => {
    expect(myPart(['animateur'], false)).toBe('Vous animez cette activité.')
    expect(myPart(['referent'], true)).toBe('Vous assurez le rôle de référent de cette activité et faites partie des inscrits.')
    expect(myPart(['correspondant', 'animateur', 'referent'], false))
      .toBe('Vous animez cette activité et assurez le rôle de référent et de correspondant du CA.')
    expect(myPart([], false)).toBe('')
  })

  it('nomme un créneau', () => {
    const slot = { id: 's1', activityId: 'a', label: 'Débutants', weekday: 1, startTime: '17:30', endTime: '19:00' }
    expect(slotName(slot)).toBe('Lundi 17:30 · Débutants')
  })
})
