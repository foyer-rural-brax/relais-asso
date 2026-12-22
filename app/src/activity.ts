import type { Enrollment, Slot } from './db/schema'

export const DAYS = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche']

export function slotName(slot: Slot): string {
  return `${DAYS[slot.weekday - 1]} ${slot.startTime}${slot.label ? ` · ${slot.label}` : ''}`
}

/** Inscrits actuels, une fois par personne même sur plusieurs créneaux, triés par nom. */
export function members(enrollments: Enrollment[], slotId?: string): Enrollment[] {
  const byPerson = new Map(enrollments
    .filter((e) => e.leftAt === null && (!slotId || e.slotId === slotId))
    .map((e) => [e.personId, e]))
  return [...byPerson.values()]
    .sort((a, b) => a.lastName.localeCompare(b.lastName, 'fr') || a.firstName.localeCompare(b.firstName, 'fr'))
}
