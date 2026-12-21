/**
 * Identifiants déterministes (UUID v5) : deux appareils hors ligne qui saisissent la même séance ou la même
 * présence produisent le même identifiant. Doit rester identique à server/src/Sync/Ids.php.
 * crypto.subtle demande un contexte sécurisé (HTTPS ou localhost).
 */
const NAMESPACE = '6f1c2a9e-3b4d-5e8f-9a0b-1c2d3e4f5a6b'

async function uuid5(name: string): Promise<string> {
  const namespace = NAMESPACE.replaceAll('-', '').match(/../g)!.map((h) => parseInt(h, 16))
  const input = new Uint8Array([...namespace, ...new TextEncoder().encode(name)])
  const bytes = new Uint8Array(await crypto.subtle.digest('SHA-1', input)).slice(0, 16)
  bytes[6] = (bytes[6]! & 0x0f) | 0x50
  bytes[8] = (bytes[8]! & 0x3f) | 0x80
  const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('')
  return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`
}

export const sessionId = (slotId: string, date: string) => uuid5(`session|${slotId}|${date}`)
export const attendanceId = (session: string, enrollmentId: string) => uuid5(`attendance|${session}|${enrollmentId}`)
