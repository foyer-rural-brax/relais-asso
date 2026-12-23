export interface Season {
  id: string; label: string; startsOn: string; endsOn: string
  slots?: { proposed: number; approved: number; rejected: number }
}
export interface Seasons { active: Season | null; preparation: Season | null; canPrepare?: boolean }

const nextYear = (date: string) => `${Number(date.slice(0, 4)) + 1}${date.slice(4)}`

/** Saison proposée à l'ouverture : un an après la saison en cours. */
export function following(active: Season): Pick<Season, 'label' | 'startsOn' | 'endsOn'> {
  const startsOn = nextYear(active.startsOn)
  const endsOn = nextYear(active.endsOn)
  return { label: `${startsOn.slice(0, 4)}-${endsOn.slice(0, 4)}`, startsOn, endsOn }
}
