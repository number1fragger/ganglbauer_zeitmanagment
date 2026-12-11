import type {
  Absence,
  Job,
  JobStatus,
  Priority,
  Role,
  ScheduledJob,
  User,
  UserRef,
} from '@/api/types'

/** Farben sind CSS-Variablen, damit sie im Dark Mode automatisch passen. */
export const priorities: { value: Priority; label: string; color: string }[] = [
  { value: 'hoch', label: 'Hoch', color: 'var(--prio-high)' },
  { value: 'mittel', label: 'Mittel', color: 'var(--prio-medium)' },
  { value: 'nieder', label: 'Nieder', color: 'var(--prio-low)' },
]

export const DONE_COLOR = 'var(--faint)'

export function priorityColor(priority: Priority): string {
  return priorities.find((p) => p.value === priority)?.color ?? DONE_COLOR
}

export function priorityLabel(priority: Priority): string {
  return priorities.find((p) => p.value === priority)?.label ?? priority
}

export function priorityWeight(priority: Priority): number {
  return { hoch: 3, mittel: 2, nieder: 1 }[priority]
}

/** Spalten der Aufgabenverwaltung – entsprechen den Status im Backend. */
export const statuses: { value: JobStatus; label: string; color: string }[] = [
  { value: 'offen', label: 'Offen', color: 'var(--status-open)' },
  { value: 'in_arbeit', label: 'In Bearbeitung', color: 'var(--status-progress)' },
  { value: 'erledigt', label: 'Abgeschlossen', color: 'var(--status-done)' },
]

/** Feiner als der Status: unterscheidet "laeuft" und "pausiert". */
export type WorkState = 'open' | 'running' | 'paused' | 'done'

export function workState(job: Job): WorkState {
  if (job.status === 'erledigt') return 'done'
  if (job.running) return 'running'
  if (job.status === 'in_arbeit') return 'paused'
  return 'open'
}

export const workStates: Record<WorkState, { label: string; color: string }> = {
  open: { label: 'Offen', color: 'var(--status-open)' },
  running: { label: 'Läuft', color: 'var(--status-progress)' },
  paused: { label: 'Pausiert', color: 'var(--status-paused)' },
  done: { label: 'Abgeschlossen', color: 'var(--status-done)' },
}

export const roles: { value: Role; label: string; color: string; description: string }[] = [
  {
    value: 'chef',
    label: 'Chef',
    color: 'var(--primary)',
    description:
      'Alle Arbeiten planen und zuteilen, Zeiten ändern, Abwesenheiten eintragen, Auswertung einsehen, Benutzer verwalten und löschen.',
  },
  {
    value: 'sekretaerin',
    label: 'Sekretärin',
    color: 'var(--prio-medium)',
    description:
      'Arbeiten planen und Zeiten ändern, Urlaub und persönliche Termine eintragen, Auswertung einsehen – keine Benutzerverwaltung.',
  },
  {
    value: 'arbeiter',
    label: 'Arbeiter',
    color: 'var(--success)',
    description:
      'Eigene Arbeiten sehen, starten, pausieren, abschließen, eigene Aufgaben anlegen und Arbeit anfordern. Kann als zweite Person bei einem Auftrag mitarbeiten (eigene Zeiterfassung).',
  },
  {
    value: 'lehrling',
    label: 'Lehrling',
    color: 'var(--worker-3)',
    description:
      'Wie ein Arbeiter: eigene Arbeiten, eigene Aufgaben anlegen und starten, Arbeit anfordern. Kann wie jeder Arbeiter als zweite Person bei einem Auftrag mitarbeiten.',
  },
  {
    value: 'uebersicht',
    label: 'Übersicht',
    color: 'var(--muted)',
    description:
      'Nur anzeigen, z. B. ein Bildschirm in der Werkstatt: sieht alle Kalender und Aufgaben, kann nichts ändern und keine Zeit erfassen. Braucht keinen Namen und keine Wochenstunden.',
  },
]

export function roleOf(role: Role | undefined) {
  return roles.find((r) => r.value === role) ?? roles[2]!
}

/** Was jede Rolle darf – gespiegelt aus der Rechteprüfung im Backend. */
export const permissions: { key: string; label: string; roles: Role[] }[] = [
  { key: 'plan', label: 'Planung', roles: ['chef', 'sekretaerin'] },
  { key: 'view', label: 'Alle Kalender ansehen', roles: ['chef', 'sekretaerin', 'uebersicht'] },
  { key: 'own', label: 'Bekommt Arbeiten', roles: ['arbeiter', 'lehrling'] },
  { key: 'time', label: 'Zeit ändern', roles: ['chef', 'sekretaerin', 'arbeiter', 'lehrling'] },
  { key: 'timeAll', label: 'Zeit für alle starten/stoppen', roles: ['chef', 'sekretaerin'] },
  { key: 'assist', label: 'Als zweite Person einteilbar', roles: ['arbeiter', 'lehrling'] },
  { key: 'ownTask', label: 'Eigene Aufgabe anlegen', roles: ['arbeiter', 'lehrling'] },
  { key: 'absence', label: 'Abwesenheiten', roles: ['chef', 'sekretaerin'] },
  { key: 'report', label: 'Auswertung', roles: ['chef', 'sekretaerin'] },
  { key: 'users', label: 'Benutzer', roles: ['chef'] },
]

export function canPlan(role: Role | undefined): boolean {
  return role === 'chef' || role === 'sekretaerin'
}

/** Sieht alle Kalender und Aufgaben: die Planung und das Anzeige-Konto „Übersicht“. */
export function canSeeAll(role: Role | undefined): boolean {
  return canPlan(role) || role === 'uebersicht'
}

/** Bekommt selbst Arbeiten und erfasst Zeit (wie worksInWorkshop im Backend) – die Sekretärin plant nur. */
export function worksInWorkshop(role: Role | undefined): boolean {
  return role === 'arbeiter' || role === 'lehrling'
}

/** Farbe je Arbeiter in Wochen- und Monatsansicht. */
const WORKER_COLORS = 6

export function workerColor(index: number): string {
  if (index < 0) return 'var(--worker-none)'
  return `var(--worker-${(index % WORKER_COLORS) + 1})`
}

export function isDone(job: Job): boolean {
  return job.status === 'erledigt'
}

/** Geplanter Aufwand in Minuten: die angegebenen Stunden, sonst die Dauer des Termins. */
export function plannedMinutesOf(job: Job): number | null {
  return job.plannedMinutes ?? job.workMinutes
}

/**
 * Restzeit in Minuten: geplant minus gearbeitete volle Minuten (wie das
 * Backend), negativ wenn ueberzogen. null ohne Planung und wenn erledigt.
 */
export function remainingMinutesOf(job: Job, actualSeconds = job.actualSeconds): number | null {
  const planned = plannedMinutesOf(job)
  if (planned === null || isDone(job)) return null
  return planned - Math.floor(actualSeconds / 60)
}

export function isScheduled(job: Job): job is ScheduledJob {
  return job.startsAt !== null && job.endsAt !== null
}

/**
 * Darf diese Arbeit per Drag & Drop verschoben werden? Abgeschlossene und
 * gerade laufende nicht; eine pausierte nur mit Rückfrage (nur die Restzeit
 * wird eingeplant).
 */
export function isMovable(job: Job): boolean {
  return !isDone(job) && !job.running
}

/** Zuständig oder als zweite Person dabei. */
export function involves(job: Job, user: Pick<UserRef, 'id'> | null): boolean {
  return !!user && peopleOf(job).some((person) => person.id === user.id)
}

/** Läuft gerade Zeit für diese Person? (Zuständige und zweite Person getrennt.) */
export function isRunningFor(job: Job, user: Pick<UserRef, 'id'> | null): boolean {
  return !!user && (job.runningUserIds ?? []).includes(user.id)
}

/**
 * Darf der Benutzer die Arbeit starten bzw. fortsetzen? Zuständige und zweite
 * Person für sich selbst – aber nur, wenn sie im Kalender steht (anstempeln
 * nur laut Plan). Chef/Sekretärin für den Zuständigen, auch ohne Termin.
 */
export function canStart(job: Job, user: User | null): boolean {
  if (!user || isDone(job)) return false
  if (involves(job, user)) return !isRunningFor(job, user) && (job.scheduled || canPlan(user.role))
  if (job.running) return false
  return !!job.assignee && canPlan(user.role)
}

/** Arbeiter: zugeteilt, aber noch nicht im Kalender – anstempeln erst nach dem Einplanen. */
export function waitsForCalendar(job: Job, user: User | null): boolean {
  return !!user && !canPlan(user.role) && !isDone(job) && !job.scheduled && involves(job, user)
}

/** Pausieren: die eigene laufende Zeit – die Planung pausiert alle. */
export function canPause(job: Job, user: User | null): boolean {
  if (!user || isDone(job)) return false
  return involves(job, user) ? isRunningFor(job, user) : canPlan(user.role) && job.running
}

/** Läuft die eigene Zeit (bzw. für die Planung irgendeine) nach der Mittagspause von selbst weiter? */
export function resumesFor(job: Job, user: User | null): boolean {
  if (!user || !job.resumesAt) return false
  return involves(job, user) ? (job.resumingUserIds ?? []).includes(user.id) : canPlan(user.role)
}

/**
 * Zurück in die To-do-Liste: eine begonnene, pausierte Arbeit (Zuständige,
 * zweite Person) – die Planung jede eingeplante, nicht laufende Arbeit.
 */
export function canSendToTodo(job: Job, user: User | null): boolean {
  if (!user || isDone(job) || !job.scheduled || job.running) return false
  return canPlan(user.role) || (involves(job, user) && job.started)
}

/** Starten/Pausieren/Abschließen anbieten: eingeteilte Personen, Planung, freie Aufgaben. */
export function canWorkOn(job: Job, user: User | null): boolean {
  if (!user) return false
  return canPlan(user.role) || involves(job, user)
}

/** Überfällig: Termin-Ende vorbei und nicht abgeschlossen. */
export function isOverdue(job: Job, now = new Date()): boolean {
  return !isDone(job) && job.endsAt !== null && new Date(job.endsAt) < now
}

/** Zustaendige und zweite Person eines Auftrags. */
export function peopleOf(job: Job): UserRef[] {
  return [job.assignee, job.apprentice].filter((p): p is UserRef => p !== null)
}

/** Ein Konflikt: eine Person ist zur selben Zeit doppelt eingeplant bzw. abwesend. */
export type ConflictInfo =
  | { kind: 'overlap'; person: UserRef; a: ScheduledJob; b: ScheduledJob; from: Date }
  | { kind: 'absence'; person: UserRef; job: ScheduledJob; absence: Absence; from: Date }

export interface ConflictOptions {
  /**
   * Ueberschneidungen zweier Auftraege als Konflikt werten? Nur wenn parallele
   * Auftraege ausgeschaltet sind – sonst ist das ausdruecklich erlaubt.
   */
  overlaps: boolean
}

/**
 * Alle Konflikte im geladenen Zeitraum – wie die Hinweise im Backend
 * (ScheduleChecker): zustaendige Person oder Lehrling ist abwesend oder –
 * nur bei ausgeschalteten parallelen Auftraegen – zur selben Zeit fuer einen
 * anderen Auftrag eingeplant. Nichts wird verhindert, alles wird angezeigt.
 */
export function listConflicts(
  jobs: Job[],
  absences: Absence[],
  options: ConflictOptions,
): ConflictInfo[] {
  const relevant = jobs.filter(
    (job): job is ScheduledJob => isScheduled(job) && !isDone(job) && peopleOf(job).length > 0,
  )
  const overlaps = (s1: string, e1: string, s2: string, e2: string) =>
    new Date(s1) < new Date(e2) && new Date(s2) < new Date(e1)
  const later = (x: string, y: string) =>
    new Date(Math.max(new Date(x).getTime(), new Date(y).getTime()))

  const result: ConflictInfo[] = []
  relevant.forEach((a, i) => {
    for (const b of options.overlaps ? relevant.slice(i + 1) : []) {
      if (!overlaps(a.startsAt, a.endsAt, b.startsAt, b.endsAt)) continue
      for (const person of peopleOf(a)) {
        if (peopleOf(b).some((p) => p.id === person.id))
          result.push({ kind: 'overlap', person, a, b, from: later(a.startsAt, b.startsAt) })
      }
    }
    for (const absence of absences) {
      const person = peopleOf(a).find((p) => p.id === absence.user.id)
      if (person && overlaps(a.startsAt, a.endsAt, absence.startsAt, absence.endsAt))
        result.push({
          kind: 'absence',
          person,
          job: a,
          absence,
          from: later(a.startsAt, absence.startsAt),
        })
    }
  })
  return result
}

/** Je Auftrag die Hinweise als Text – fuer Markierung und Tooltip im Kalender. */
export function findConflicts(
  jobs: Job[],
  absences: Absence[],
  options: ConflictOptions,
): Map<number, string[]> {
  const result = new Map<number, string[]>()
  const add = (id: number, message: string) => result.set(id, [...(result.get(id) ?? []), message])

  for (const c of listConflicts(jobs, absences, options)) {
    if (c.kind === 'overlap') {
      add(c.a.id, `${c.person.shortName} gleichzeitig bei „${c.b.title}“`)
      add(c.b.id, `${c.person.shortName} gleichzeitig bei „${c.a.title}“`)
    } else {
      add(c.job.id, `${c.person.shortName} abwesend: ${c.absence.label}`)
    }
  }
  return result
}
