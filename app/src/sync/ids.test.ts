import { describe, expect, it } from 'vitest'
import { attendanceId, sessionId } from './ids'

// Mêmes valeurs que server (Ids::session, Ids::attendance) : les deux calculs doivent concorder.
describe('identifiants déterministes', () => {
  it('concordent avec le serveur', async () => {
    expect(await sessionId('sl1', '2026-12-17')).toBe('a942d7e5-752f-59f0-a832-e5236236cb0e')
    expect(await attendanceId('s1', 'm1')).toBe('a9675290-323c-53d0-b880-d6511996b030')
  })
})
