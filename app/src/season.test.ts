import { describe, expect, it } from 'vitest'
import { following } from './season'

describe('saison suivante', () => {
  it('décale d’un an la saison en cours', () => {
    expect(following({ id: 'a', label: '2026-2027', startsOn: '2026-07-01', endsOn: '2027-06-30' }))
      .toEqual({ label: '2027-2028', startsOn: '2027-07-01', endsOn: '2028-06-30' })
  })
})
