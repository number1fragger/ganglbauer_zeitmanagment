import { shallowRef } from 'vue'
import { configApi } from '@/api'
import {
  durationMinutes,
  endFor,
  fitAroundBreaks,
  nextWorkingStart,
  isWorkingStart,
  startOnWorkday,
  windowsOn,
  workingEndBefore,
  timeWarnings,
  type WorkingHoursConfig,
} from '@/utils/workTime'
import { formatDayMonth, formatHours } from '@/utils/time'
import type { WorkDays } from '@/api/types'

/**
 * Regulaere Arbeitszeiten vom Server (GET /api/working-hours) – im Frontend
 * steht keine eigene Kopie. Geladen wird einmal nach der Anmeldung
 * (auth.loadUser), bevor eine Ansicht angezeigt wird.
 */
export const workingHours = shallowRef<WorkingHoursConfig | null>(null)

export async function loadWorkingHours(): Promise<void> {
  if (!workingHours.value) workingHours.value = await configApi.workingHours()
}

/**
 * Eigene Arbeitszeiten (Teilzeit, z. B. Mo–Do bis 15:00) je Person-Id –
 * gemerkt aus der Uebersicht, dem eigenen Benutzer und den Auftraegen.
 */
const personal = shallowRef(new Map<number, WorkDays>())

export function rememberWorkDays(
  people: ({ id: number; workDays?: WorkDays | null } | null | undefined)[],
): void {
  const next = new Map(personal.value)
  for (const person of people) {
    if (!person) continue
    if (person.workDays) next.set(person.id, person.workDays)
    else if (person.workDays === null) next.delete(person.id)
  }
  personal.value = next
}

/**
 * Arbeitszeiten einer Person (eigene oder die der Werkstatt); ohne Person
 * die der Werkstatt. null, solange sie nicht geladen sind.
 */
export function hoursOf(personId?: number | null): WorkingHoursConfig | null {
  const base = workingHours.value
  const days = personId == null ? undefined : personal.value.get(personId)
  return base && days ? { ...base, days } : base
}

function config(personId?: number | null): WorkingHoursConfig {
  const hours = hoursOf(personId)
  if (!hours) throw new Error('Die Arbeitszeiten sind noch nicht geladen.')
  return hours
}

/** Dauer eines Termins in Arbeitsminuten (Mittagspause, Abende, Wochenenden zaehlen nicht). */
export function workDuration(startsAt: Date, endsAt: Date, personId?: number | null): number {
  return durationMinutes(config(personId), startsAt, endsAt)
}

/** Ende aus Beginn und Dauer in Arbeitsminuten. */
export function workEnd(startsAt: Date, minutes: number, personId?: number | null): Date {
  return endFor(config(personId), startsAt, minutes)
}

/** Vor Arbeitsbeginn -> Arbeitsbeginn, in der Mittagspause -> Pausenende (vor dem Laden: unveraendert). */
export function workStart(moment: Date, personId?: number | null): Date {
  const hours = hoursOf(personId)
  return hours ? startOnWorkday(hours, moment) : moment
}

/**
 * Darf hier ein Termin beginnen? Nicht im Feierabend, nicht am Wochenende
 * (prueft das Backend genauso). Vor dem Laden: ja.
 */
export function canStartAt(moment: Date, personId?: number | null): boolean {
  const hours = hoursOf(personId)
  return !hours || isWorkingStart(hours, moment)
}

/** Grund, warum hier kein Termin beginnen darf – fuer die Anzeige beim Ziehen. */
export function closedReason(moment: Date, personId?: number | null): string {
  const hours = hoursOf(personId)
  return hours && !windowsOn(hours, moment).length
    ? 'Kein Arbeitstag – hier nicht möglich'
    : 'Feierabend – hier nicht möglich'
}

/** Letztes moegliches Termin-Ende bis moment am selben Tag (Feierabend -> Arbeitsschluss). */
export function workEndBefore(moment: Date, personId?: number | null): Date | null {
  const hours = hoursOf(personId)
  return hours ? workingEndBefore(hours, moment) : moment
}

/** Naechster Arbeitsbeginn ab moment (nach Feierabend: naechster Morgen). */
export function nextWorkStart(moment: Date, personId?: number | null): Date {
  const hours = hoursOf(personId)
  return hours ? nextWorkingStart(hours, moment) : moment
}

/** Termin aus der Mittagspause heraushalten (wie das Backend beim Speichern). */
export function fitToWork(startsAt: Date, endsAt: Date, personId?: number | null): [Date, Date] {
  const hours = hoursOf(personId)
  return hours ? fitAroundBreaks(hours, startsAt, endsAt) : [startsAt, endsAt]
}

/** Hinweise zu Beginn/Ende ausserhalb der Arbeitszeit. */
export function workTimeWarnings(startsAt: Date, endsAt: Date, personId?: number | null): string[] {
  const hours = hoursOf(personId)
  return hours ? timeWarnings(hours, startsAt, endsAt) : []
}

/** "frei bis Mi 03.12. · 21,0 h Arbeitszeit" – fuer "Brauche Arbeit" mit Zeitraum. */
export function describeFreeTime(from: Date, until: Date, personId?: number | null): string {
  const hours = hoursOf(personId)
  const minutes = hours ? durationMinutes(hours, from, until) : 0
  return `frei bis ${formatDayMonth(until)}${minutes > 0 ? ` · ${formatHours(minutes)} Arbeitszeit` : ''}`
}

const SHORT_DAYS = ['', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So']

/** "Mo–Do 07:30–15:00, Fr 07:30–13:15" – zusammenhaengende Tage mit gleicher Zeit werden zusammengefasst. */
export function describeWorkDays(days: WorkDays): string {
  const groups: { from: number; to: number; range: string }[] = []
  for (let day = 1; day <= 7; day++) {
    const hours = days[String(day)]
    const range = hours ? `${hours.start}–${hours.end}` : ''
    const last = groups[groups.length - 1]
    if (range && last && last.range === range && last.to === day - 1) last.to = day
    else if (range) groups.push({ from: day, to: day, range })
  }
  return groups
    .map((g) => `${SHORT_DAYS[g.from]}${g.to > g.from ? `–${SHORT_DAYS[g.to]}` : ''} ${g.range}`)
    .join(', ')
}

/** Eigene Arbeitszeit einer Person als Text (Teilzeit) – null, wenn die der Werkstatt gilt. */
export function describeHours(personId?: number | null): string | null {
  const days = personId == null ? undefined : personal.value.get(personId)
  return days ? `${describeWorkDays(days) || 'keine Arbeitstage'} (eigene Arbeitszeit)` : null
}
