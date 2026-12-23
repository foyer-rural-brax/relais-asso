/**
 * Logique de l'appel (docs/specifications/pointage.md). Chaque saisie est écrite en local puis mise en file :
 * rien n'attend la validation.
 */
import { db, type Attendance, type Enrollment, type Session, type Slot } from '../db/schema'
import { attendanceId, sessionId } from '../sync/ids'
import { enqueue } from '../sync/outbox'

export interface Line { enrollment: Enrollment; present: boolean | null }

/** Date locale au format AAAA-MM-JJ (toISOString donnerait la date UTC). */
export function localDate(d = new Date()): string {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

/** Dernière date, au plus `today`, tombant le jour du créneau. */
export function lastOccurrence(weekday: number, today: string): string {
  const d = new Date(`${today}T12:00:00`)
  const isoWeekday = d.getDay() || 7
  d.setDate(d.getDate() - ((isoWeekday - weekday + 7) % 7))
  return localDate(d)
}

export interface Occurrence { slot: Slot; date: string }

function addDays(date: string, offset: number): string {
  const d = new Date(`${date}T12:00:00`)
  d.setDate(d.getDate() + offset)
  return localDate(d)
}

export type CallState = 'done' | 'started' | 'todo' | 'cancelled'

/** État de l'appel d'une séance : annulée, terminé (validé), commencé ou pas encore saisi. */
export function callState(session: Session | undefined, marks: Attendance[]): CallState {
  if (session?.cancelledAt) return 'cancelled'
  if (session?.validatedAt) return 'done'
  return marks.some((m) => m.sessionId === session?.id && m.present !== null) ? 'started' : 'todo'
}

/**
 * Séances à afficher, de la plus récente à la plus ancienne : les dates de chaque créneau sur les `weeks`
 * dernières semaines, plus les séances déjà saisies sur cette période. `closed` écarte les jours sans séance (vacances, jours fériés).
 */
export function occurrences(
  slots: Slot[], recorded: Session[], today: string, weeks: number,
  closed: (slot: Slot, date: string) => boolean = () => false,
): Occurrence[] {
  const oldest = addDays(today, -7 * weeks)
  const found = new Map<string, Occurrence>()
  for (const slot of slots) {
    for (let date = lastOccurrence(slot.weekday, today); date > oldest; date = addDays(date, -7)) {
      if (!closed(slot, date)) found.set(`${slot.id}|${date}`, { slot, date })
    }
    // Un appel déjà saisi reste visible, même un jour sans séance.
    for (const s of recorded) {
      if (s.slotId === slot.id && s.date > oldest && s.date <= today) found.set(`${slot.id}|${s.date}`, { slot, date: s.date })
    }
  }
  return [...found.values()]
    .sort((a, b) => b.date.localeCompare(a.date) || a.slot.startTime.localeCompare(b.slot.startTime))
}

/** Prochaines séances (après `today`) des `weeks` semaines à venir, de la plus proche à la plus lointaine. */
export function upcoming(
  slots: Slot[], today: string, weeks: number, closed: (slot: Slot, date: string) => boolean = () => false,
): Occurrence[] {
  const last = addDays(today, 7 * weeks)
  const found: Occurrence[] = []
  for (const slot of slots) {
    for (let date = addDays(lastOccurrence(slot.weekday, today), 7); date <= last; date = addDays(date, 7)) {
      if (!closed(slot, date)) found.push({ slot, date })
    }
  }
  return found.sort((a, b) => a.date.localeCompare(b.date) || a.slot.startTime.localeCompare(b.slot.startTime))
}

/** Les inscrits actuels, plus ceux partis depuis qui ont une ligne sur cette séance. */
export function sheet(enrollments: Enrollment[], attendances: Attendance[]): Line[] {
  const marks = new Map(attendances.map((a) => [a.enrollmentId, a.present]))
  return enrollments
    .filter((e) => e.leftAt === null || marks.has(e.id))
    .sort((a, b) => a.lastName.localeCompare(b.lastName, 'fr') || a.firstName.localeCompare(b.firstName, 'fr'))
    .map((enrollment) => ({ enrollment, present: marks.get(enrollment.id) ?? null }))
}

/** Non renseigné → présent → absent → non renseigné ; appel terminé : présent ↔ absent. */
export function nextState(present: boolean | null, validated: boolean): boolean | null {
  if (present === null) return true
  if (present) return false
  return validated ? true : null
}

// Les écritures se suivent : la séance est toujours mise en file avant ses présences.
let queue: Promise<unknown> = Promise.resolve()
function serially<T>(task: () => Promise<T>): Promise<T> {
  const result = queue.then(task)
  queue = result.catch(() => undefined)
  return result
}

async function ensureSession(slotId: string, date: string): Promise<string> {
  const id = await sessionId(slotId, date)
  if (!(await db.sessions.get(id))) {
    // La file d'abord : une réception concurrente n'écrase pas une ligne en attente.
    await enqueue('session.upsert', { id, slotId, date })
    await db.sessions.put({ id, slotId, date })
  }
  return id
}

async function write(session: string, enrollmentId: string, present: boolean | null): Promise<void> {
  const row: Attendance = { id: await attendanceId(session, enrollmentId), sessionId: session, enrollmentId, present }
  await enqueue('attendance.upsert', row)
  await db.attendances.put(row)
}

export function toggle(slotId: string, date: string, enrollmentId: string): Promise<void> {
  return serially(async () => {
    const session = await ensureSession(slotId, date)
    // Relu ici : deux touches rapprochées doivent avancer de deux états.
    const current = (await db.attendances.get(await attendanceId(session, enrollmentId)))?.present ?? null
    const validated = Boolean((await db.sessions.get(session))?.validatedAt)
    await write(session, enrollmentId, nextState(current, validated))
  })
}

export function markAllPresent(slotId: string, date: string, enrollmentIds: string[]): Promise<void> {
  return serially(async () => {
    const session = await ensureSession(slotId, date)
    for (const id of enrollmentIds) await write(session, id, true)
  })
}

/** Termine l'appel. Le serveur passe les non renseignés à absent ; on l'affiche sans attendre. */
export function validate(slotId: string, date: string, lines: Line[]): Promise<void> {
  return serially(async () => {
    const session = await ensureSession(slotId, date)
    await enqueue('session.validate', { id: session })
    for (const { enrollment, present } of lines) {
      if (present !== null || enrollment.leftAt !== null) continue
      const id = await attendanceId(session, enrollment.id)
      await db.attendances.put({ id, sessionId: session, enrollmentId: enrollment.id, present: false })
    }
    await db.sessions.update(session, { validatedAt: new Date().toISOString() })
  })
}

/** Déclare que la séance n'a pas eu (ou n'aura pas) lieu. Les présences déjà saisies sont conservées. */
export function cancelSession(slotId: string, date: string, reason: string): Promise<void> {
  return serially(async () => {
    const id = await ensureSession(slotId, date)
    await enqueue('session.cancel', { id, reason: reason.trim() })
    await db.sessions.update(id, { cancelledAt: new Date().toISOString(), cancelReason: reason.trim() })
  })
}

export function restoreSession(slotId: string, date: string): Promise<void> {
  return serially(async () => {
    const id = await ensureSession(slotId, date)
    await enqueue('session.restore', { id })
    await db.sessions.update(id, { cancelledAt: null, cancelReason: '' })
  })
}
