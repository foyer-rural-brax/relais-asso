import { isWeekly, type Enrollment, type Slot, type TeamMember } from './db/schema'

/** Ce que la personne connectée est pour l'activité, en une phrase ; vide si elle n'y a aucune part. */
export function myPart(roles: TeamMember['role'][], enrolled: boolean): string {
  const parts: string[] = []
  if (roles.includes('animateur')) parts.push('animez cette activité')
  const others = [
    ...(roles.includes('referent') ? ['de référent'] : []),
    ...(roles.includes('correspondant') ? ['de correspondant du CA'] : []),
  ]
  if (others.length) {
    parts.push(`assurez le rôle ${others.join(' et ')}${parts.length ? '' : ' de cette activité'}`)
  }
  if (enrolled) parts.push(parts.length ? 'faites partie des inscrits' : 'faites partie des inscrits de cette activité')
  if (!parts.length) return ''
  const last = parts.pop()!
  return `Vous ${parts.length ? `${parts.join(', ')} et ${last}` : last}.`
}

export const DAYS = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche']

export function slotName(slot: Slot): string {
  const when = isWeekly(slot) ? 'Chaque semaine' : `${DAYS[slot.weekday! - 1]} ${slot.startTime}`
  return `${when}${slot.label ? ` · ${slot.label}` : ''}`
}

/** « 17:00 – 18:30 », ou « Dans la semaine » pour un créneau hebdomadaire. */
export function slotTime(slot: Slot): string {
  return isWeekly(slot) ? 'Dans la semaine' : `${slot.startTime} – ${slot.endTime}`
}

/** Inscrits actuels, une fois par personne même sur plusieurs créneaux, triés par nom. */
export function members(enrollments: Enrollment[], slotId?: string): Enrollment[] {
  const byPerson = new Map(enrollments
    .filter((e) => e.leftAt === null && (!slotId || e.slotId === slotId))
    .map((e) => [e.personId, e]))
  return [...byPerson.values()]
    .sort((a, b) => a.lastName.localeCompare(b.lastName, 'fr') || a.firstName.localeCompare(b.firstName, 'fr'))
}
