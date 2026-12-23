/** Réglage des séances pendant les vacances et les jours fériés, en ligne seulement. */
import { api } from './api/client'
import { db } from './db/schema'

export interface HolidaySettings {
  activityId: string
  runsSchoolHolidays: boolean
  runsPublicHolidays: boolean
  /** null = comme l'activité. */
  slots: { id: string; runsSchoolHolidays: boolean | null; runsPublicHolidays: boolean | null }[]
}

/** Enregistre sur le serveur, puis dans la base locale pour que l'écran suive sans attendre la synchronisation. */
export async function saveHolidays(settings: HolidaySettings): Promise<void> {
  await api('/activities/holidays', { method: 'POST', body: JSON.stringify(settings) })
  const { activityId, slots, ...activity } = settings
  await db.transaction('rw', db.activities, db.slots, async () => {
    await db.activities.update(activityId, activity)
    for (const { id, ...own } of slots) await db.slots.update(id, own)
  })
}
