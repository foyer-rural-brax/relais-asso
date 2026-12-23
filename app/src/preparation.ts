import { api } from './api/client'

export interface Times { weekday: number | null; startTime: string | null; endTime: string | null; label: string }
export interface CurrentSlot extends Times { id: string; kept: boolean }
export interface NextSlot extends Times {
  id: string; status: 'proposed' | 'approved' | 'rejected'; comment: string; reviewedBy: string | null
}
export interface Prepared {
  id: string; name: string; recurrence: 'fixed' | 'weekly'; canReview: boolean; current: CurrentSlot[]; next: NextSlot[]
}
export interface Person { id: string; firstName: string; lastName: string; hasEmail: boolean }
export type Role = 'animateur' | 'referent' | 'correspondant'

export const post = (path: string, body: object) => api(path, { method: 'POST', body: JSON.stringify(body) })

/** Ce qui manque à une équipe pour créer l'activité ; vide si elle est complète. */
export function missingRole(team: { role: Role }[]): string {
  if (!team.some((m) => m.role !== 'correspondant')) return 'Ajoutez un animateur ou un référent.'
  if (!team.some((m) => m.role === 'correspondant')) return 'Ajoutez un correspondant.'
  return ''
}
