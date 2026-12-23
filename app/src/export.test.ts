import { describe, expect, it } from 'vitest'
import { fileName } from './export'

describe('export des inscrits', () => {
  it('nomme le fichier d’après l’activité et la date', () => {
    expect(fileName('Théâtre ados (12-17)', '2026-12-23')).toBe('inscrits-theatre-ados-12-17-2026-12-23.csv')
  })
})
