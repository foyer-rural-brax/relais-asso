import { describe, expect, it } from 'vitest'
import { missingRole } from './preparation'

describe('équipe d’une nouvelle activité', () => {
  it('demande un animateur ou un référent, puis un correspondant', () => {
    expect(missingRole([{ role: 'correspondant' }])).toBe('Ajoutez un animateur ou un référent.')
    expect(missingRole([{ role: 'referent' }])).toBe('Ajoutez un correspondant.')
    expect(missingRole([{ role: 'animateur' }, { role: 'correspondant' }])).toBe('')
  })
})
