import { isWeekly, type Activity, type Calendar, type Slot } from './db/schema'
import { localDate } from './call/call'

export function addDays(date: Date | string, days: number): string {
  const d = new Date(typeof date === 'string' ? `${date}T12:00:00` : date)
  d.setDate(d.getDate() + days)
  return localDate(d)
}

/** Dimanche de Pâques (calendrier grégorien, algorithme dit « anonyme »). */
function easter(year: number): Date {
  const a = year % 19, b = Math.floor(year / 100), c = year % 100
  const h = (19 * a + b - Math.floor(b / 4) - Math.floor((b - Math.floor((b + 8) / 25) + 1) / 3) + 15) % 30
  const l = (32 + 2 * (b % 4) + 2 * Math.floor(c / 4) - h - (c % 4)) % 7
  const m = Math.floor((a + 11 * h + 22 * l) / 451)
  const n = h + l - 7 * m + 114
  return new Date(year, Math.floor(n / 31) - 1, (n % 31) + 1, 12)
}

/** Jour férié de France métropolitaine (hors Alsace-Moselle), ou undefined. */
export function publicHoliday(date: string): string | undefined {
  const year = Number(date.slice(0, 4))
  const sunday = easter(year)
  const days: Record<string, string> = {
    [`${year}-01-01`]: 'Jour de l’an',
    [addDays(sunday, 1)]: 'Lundi de Pâques',
    [`${year}-05-01`]: 'Fête du travail',
    [`${year}-05-08`]: 'Victoire de 1945',
    [addDays(sunday, 39)]: 'Ascension',
    [addDays(sunday, 50)]: 'Lundi de Pentecôte',
    [`${year}-07-14`]: 'Fête nationale',
    [`${year}-08-15`]: 'Assomption',
    [`${year}-11-01`]: 'Toussaint',
    [`${year}-11-11`]: 'Armistice de 1918',
    [`${year}-12-25`]: 'Noël',
  }
  return days[date]
}

export function schoolHoliday(date: string, calendar: Calendar | undefined): string | undefined {
  return calendar?.holidays.find((h) => date >= h.start && date <= h.end)?.name
}

/** Réglage effectif d'un créneau : le sien s'il est forcé, sinon celui de l'activité. */
export function runs(slot: Slot, activity: Activity | undefined) {
  return {
    schoolHolidays: slot.runsSchoolHolidays ?? activity?.runsSchoolHolidays ?? false,
    publicHolidays: slot.runsPublicHolidays ?? activity?.runsPublicHolidays ?? false,
  }
}

/**
 * Pas de séance ce jour-là pour ce créneau. Créneau hebdomadaire (`date` = lundi) : seulement si la semaine
 * entière, du lundi au vendredi, est en vacances ; un jour férié ne la supprime pas.
 */
export function isClosed(date: string, slot: Slot, activity: Activity | undefined, calendar: Calendar | undefined): boolean {
  const open = runs(slot, activity)
  if (isWeekly(slot)) {
    return !open.schoolHolidays
      && [0, 1, 2, 3, 4].every((i) => schoolHoliday(addDays(date, i), calendar) !== undefined)
  }
  return (!open.publicHolidays && publicHoliday(date) !== undefined)
    || (!open.schoolHolidays && schoolHoliday(date, calendar) !== undefined)
}
