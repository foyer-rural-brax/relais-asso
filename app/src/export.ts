import { send } from './api/client'

/** « Yoga du mardi » → « inscrits-yoga-du-mardi-2026-12-23.csv ». */
export function fileName(activity: string, date: string): string {
  const slug = activity.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '')
  return `inscrits-${slug || 'activite'}-${date}.csv`
}

/** Demande la liste au serveur et l'enregistre sur l'appareil, sans la garder dans l'application. */
export async function downloadMembers(activityId: string, name: string): Promise<void> {
  const res = await send('/activities/members.csv', { method: 'POST', body: JSON.stringify({ activityId }) })
  const url = URL.createObjectURL(await res.blob())
  const link = Object.assign(document.createElement('a'), { href: url, download: name })
  link.click()
  // Laisser au navigateur le temps de lire le fichier.
  setTimeout(() => URL.revokeObjectURL(url), 60_000)
}
