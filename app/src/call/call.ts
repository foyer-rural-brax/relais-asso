/**
 * Logique de l'appel (docs/specifications/pointage.md). Chaque saisie est écrite en local puis mise en file :
 * rien n'attend la validation.
 */
import { db, isWeekly, type Attendance, type Enrollment, type Guest, type Session, type Slot, type Status } from '../db/schema'
import { attendanceId, sessionId } from '../sync/ids'
import { enqueue } from '../sync/outbox'

export interface Line { enrollment: Enrollment; status: Status | null; madeUpOn: string | null }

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

/** Lundi de la semaine de `date` : la date d'une feuille hebdomadaire. */
export const monday = (date: string) => lastOccurrence(1, date)
const startOrder = (a: Slot, b: Slot) => (a.startTime ?? '').localeCompare(b.startTime ?? '')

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
  return marks.some((m) => m.sessionId === session?.id && m.status !== null) ? 'started' : 'todo'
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
    for (let date = lastOccurrence(slot.weekday ?? 1, today); date > oldest; date = addDays(date, -7)) {
      if (!closed(slot, date)) found.set(`${slot.id}|${date}`, { slot, date })
    }
    // Un appel déjà saisi reste visible, même un jour sans séance.
    for (const s of recorded) {
      if (s.slotId === slot.id && s.date > oldest && s.date <= today) found.set(`${slot.id}|${s.date}`, { slot, date: s.date })
    }
  }
  return [...found.values()]
    .sort((a, b) => b.date.localeCompare(a.date) || startOrder(a.slot, b.slot))
}

/** Fenêtre des listes de séances et du décompte des appels manquants, en semaines. */
export const RECENT_WEEKS = 8

/** Passée (la semaine, pour un cours hebdomadaire), ni annulée ni validée : l'appel manque. */
export function isMissing(slot: Slot, date: string, session: Session | undefined, today: string): boolean {
  return date < (isWeekly(slot) ? monday(today) : today) && !session?.cancelledAt && !session?.validatedAt
}

/** Les appels manquants des dernières semaines, du plus récent au plus ancien. */
export function missingCalls(
  slots: Slot[], sessions: Session[], today: string, closed: (slot: Slot, date: string) => boolean = () => false,
): Occurrence[] {
  return occurrences(slots, sessions, today, RECENT_WEEKS, closed).filter(({ slot, date }) =>
    isMissing(slot, date, sessions.find((s) => s.slotId === slot.id && s.date === date), today))
}

/** Prochaines séances à jour fixe (après `today`) des `weeks` semaines à venir, de la plus proche à la plus lointaine. */
export function upcoming(
  slots: Slot[], today: string, weeks: number, closed: (slot: Slot, date: string) => boolean = () => false,
): Occurrence[] {
  const last = addDays(today, 7 * weeks)
  const found: Occurrence[] = []
  for (const slot of slots.filter((s) => !isWeekly(s))) {
    for (let date = addDays(lastOccurrence(slot.weekday!, today), 7); date <= last; date = addDays(date, 7)) {
      if (!closed(slot, date)) found.push({ slot, date })
    }
  }
  return found.sort((a, b) => a.date.localeCompare(b.date) || startOrder(a.slot, b.slot))
}

/** Les inscrits actuels, plus ceux partis depuis qui ont une ligne sur cette séance. */
export function sheet(enrollments: Enrollment[], attendances: Attendance[]): Line[] {
  const marks = new Map(attendances.map((a) => [a.enrollmentId, a]))
  return enrollments
    .filter((e) => e.leftAt === null || marks.has(e.id))
    .sort((a, b) => a.lastName.localeCompare(b.lastName, 'fr') || a.firstName.localeCompare(b.firstName, 'fr'))
    .map((enrollment) => ({
      enrollment, status: marks.get(enrollment.id)?.status ?? null, madeUpOn: marks.get(enrollment.id)?.madeUpOn ?? null,
    }))
}

/** Non renseigné → présent → absent → non renseigné ; appel terminé : présent ↔ absent. */
export function nextState(status: Status | null, validated: boolean): Status | null {
  if (status !== 'present' && status !== 'absent') return 'present'
  if (status === 'present') return 'absent'
  return validated ? 'present' : null
}

/** Ce qui reste à rattraper : séances annulées « à rattraper » et cours individuels annulés sans date. */
export function dues(slots: Slot[], sessions: Session[], attendances: Attendance[], enrollments: Enrollment[]) {
  const slot = new Map(slots.map((s) => [s.id, s]))
  const settled = new Set(sessions.filter((s) => !s.cancelledAt).map((s) => s.makesUpSessionId))
  const session = new Map(sessions.map((s) => [s.id, s]))
  const person = new Map(enrollments.map((e) => [e.id, e]))
  const whole = sessions
    .filter((s) => s.cancelledAt && s.toMakeUp && !settled.has(s.id) && slot.has(s.slotId))
    .map((s) => ({ slot: slot.get(s.slotId)!, date: s.date, enrollment: undefined as Enrollment | undefined }))
  const lessons = attendances.flatMap((a) => {
    const s = session.get(a.sessionId)
    const enrollment = person.get(a.enrollmentId)
    return a.status === 'cancelled' && !a.madeUpOn && s && slot.has(s.slotId) && enrollment
      ? [{ slot: slot.get(s.slotId)!, date: s.date, enrollment }] : []
  })
  return [...whole, ...lessons].sort((a, b) => a.date.localeCompare(b.date)
    || (a.enrollment?.lastName ?? '').localeCompare(b.enrollment?.lastName ?? '', 'fr'))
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

async function write(session: string, enrollmentId: string, status: Status | null, madeUpOn: string | null = null): Promise<void> {
  const row: Attendance = { id: await attendanceId(session, enrollmentId), sessionId: session, enrollmentId, status, madeUpOn }
  // `previous` : ce qui était à l'écran, pour que le serveur signale une marque remplacée sans avoir été vue.
  await enqueue('attendance.upsert', { ...row, previous: (await db.attendances.get(row.id))?.status ?? null })
  await db.attendances.put(row)
}

export function toggle(slotId: string, date: string, enrollmentId: string): Promise<void> {
  return serially(async () => {
    const session = await ensureSession(slotId, date)
    // Relu ici : deux touches rapprochées doivent avancer de deux états.
    const current = (await db.attendances.get(await attendanceId(session, enrollmentId)))?.status ?? null
    const validated = Boolean((await db.sessions.get(session))?.validatedAt)
    await write(session, enrollmentId, nextState(current, validated))
  })
}

/** Choix explicite d'un état, pour les cours individuels (« pas de cours », « annulé » et son rattrapage). */
export function setStatus(
  slotId: string, date: string, enrollmentId: string, status: Status | null, madeUpOn: string | null = null,
): Promise<void> {
  return serially(async () => {
    const session = await ensureSession(slotId, date)
    await write(session, enrollmentId, status, status === 'cancelled' ? madeUpOn : null)
  })
}

export function markAll(slotId: string, date: string, enrollmentIds: string[], status: Status): Promise<void> {
  return serially(async () => {
    const session = await ensureSession(slotId, date)
    for (const id of enrollmentIds) await write(session, id, status)
  })
}

export const markAllPresent = (slotId: string, date: string, enrollmentIds: string[]) =>
  markAll(slotId, date, enrollmentIds, 'present')

/** Termine l'appel. Le serveur passe les non renseignés à absent ; on l'affiche sans attendre. */
export function validate(slotId: string, date: string, lines: Line[]): Promise<void> {
  return serially(async () => {
    const session = await ensureSession(slotId, date)
    await enqueue('session.validate', { id: session })
    for (const { enrollment, status } of lines) {
      if (status !== null || enrollment.leftAt !== null) continue
      const id = await attendanceId(session, enrollment.id)
      await db.attendances.put({ id, sessionId: session, enrollmentId: enrollment.id, status: 'absent' })
    }
    await db.sessions.update(session, { validatedAt: new Date().toISOString() })
  })
}

/** Note une personne présente mais non inscrite. */
export function addGuest(
  slotId: string, date: string, person: Pick<Guest, 'firstName' | 'lastName' | 'comment'>,
): Promise<void> {
  return serially(async () => {
    const guest: Guest = {
      id: crypto.randomUUID(), sessionId: await ensureSession(slotId, date),
      firstName: person.firstName.trim(), lastName: person.lastName.trim(), comment: person.comment.trim(),
    }
    await enqueue('guest.upsert', guest)
    await db.guests.put(guest)
  })
}

export function removeGuest(id: string): Promise<void> {
  return serially(async () => {
    await enqueue('guest.delete', { id })
    await db.guests.delete(id)
  })
}

/** Déclare que la séance n'a pas eu (ou n'aura pas) lieu. Les présences déjà saisies sont conservées. */
export function cancelSession(slotId: string, date: string, reason: string, toMakeUp = false): Promise<void> {
  return serially(async () => {
    const id = await ensureSession(slotId, date)
    await enqueue('session.cancel', { id, reason: reason.trim(), toMakeUp })
    await db.sessions.update(id, { cancelledAt: new Date().toISOString(), cancelReason: reason.trim(), toMakeUp })
  })
}

/** Programme le rattrapage d'une séance annulée, à une autre date du même créneau. */
export function scheduleMakeUp(slotId: string, date: string, cancelledId: string): Promise<void> {
  return serially(async () => {
    const id = await sessionId(slotId, date)
    const existing = await db.sessions.get(id)
    const marked = await db.attendances.where('sessionId').equals(id).count()
    if (existing?.cancelledAt || existing?.makesUpSessionId || marked) {
      throw new Error('Une séance existe déjà ce jour-là : choisissez une autre date.')
    }
    await enqueue('session.upsert', { id, slotId, date, makesUpSessionId: cancelledId })
    // Un rattrapage annulé auparavant ne désigne plus la séance.
    await db.sessions.where('slotId').equals(slotId)
      .filter((s) => s.makesUpSessionId === cancelledId).modify({ makesUpSessionId: null })
    await db.sessions.put({ ...existing, id, slotId, date, makesUpSessionId: cancelledId })
  })
}

export function restoreSession(slotId: string, date: string): Promise<void> {
  return serially(async () => {
    const id = await ensureSession(slotId, date)
    await enqueue('session.restore', { id })
    await db.sessions.update(id, { cancelledAt: null, cancelReason: '', toMakeUp: false })
  })
}
