import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it } from 'vitest'
import { useSession, type Role } from './session'

const profile = (...roles: [string, Role][]) => ({
  id: 'p', name: 'P', firstName: 'P', isAdmin: false, roles: roles.map(([activityId, role]) => ({ activityId, role })),
})

describe('activités suivies', () => {
  beforeEach(() => setActivePinia(createPinia()))

  it('ne repère une activité suivie que si la personne en anime aussi', () => {
    const session = useSession()
    session.me = profile(['a', 'animateur'], ['b', 'correspondant'], ['c', 'referent'], ['c', 'correspondant'])
    expect(['a', 'b', 'c', 'inconnue'].map(session.isFollowed)).toEqual([false, true, false, false])
    session.me = profile(['b', 'correspondant'])
    expect(session.isFollowed('b')).toBe(false)
  })
})

describe('activité unique', () => {
  beforeEach(() => setActivePinia(createPinia()))

  it('ne vaut que pour une activité, même avec deux rôles, et jamais pour un administrateur', () => {
    const session = useSession()
    session.me = profile(['a', 'animateur'], ['a', 'referent'])
    expect(session.soleActivity).toBe('a')
    session.me = { ...session.me!, isAdmin: true }
    expect(session.soleActivity).toBeNull()
    session.me = profile(['a', 'animateur'], ['b', 'correspondant'])
    expect(session.soleActivity).toBeNull()
    session.me = profile()
    expect(session.soleActivity).toBeNull()
  })
})
