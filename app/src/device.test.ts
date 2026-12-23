import { describe, expect, it } from 'vitest'
import { deviceName } from './device'

describe('nom d’un appareil', () => {
  it('reconnaît le navigateur et le système', () => {
    expect(deviceName('Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Mobile Safari/537.36'))
      .toBe('Chrome sur Android')
    expect(deviceName('Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1'))
      .toBe('Safari sur iPhone')
    expect(deviceName('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36 Edg/140.0'))
      .toBe('Edge sur Mac')
    expect(deviceName(null)).toBe('Appareil inconnu')
  })
})
