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

/**
 * Regulaere Arbeitszeiten vom Server (GET /api/working-hours) – im Frontend
 * steht keine eigene Kopie. Geladen wird einmal nach der Anmeldung
 * (auth.loadUser), bevor eine Ansicht angezeigt wird.
 */
export const workingHours = shallowRef<WorkingHoursConfig | null>(null)

export async function loadWorkingHours(): Promise<void> {
  if (!workingHours.value) workingHours.value = await configApi.workingHours()
}

function config(): WorkingHoursConfig {
  if (!workingHours.value) throw new Error('Die Arbeitszeiten sind noch nicht geladen.')
  return workingHours.value
}

/** Dauer eines Termins in Arbeitsminuten (Mittagspause, Abende, Wochenenden zaehlen nicht). */
export function workDuration(startsAt: Date, endsAt: Date): number {
  return durationMinutes(config(), startsAt, endsAt)
}

/** Ende aus Beginn und Dauer in Arbeitsminuten. */
export function workEnd(startsAt: Date, minutes: number): Date {
  return endFor(config(), startsAt, minutes)
}

/** Vor Arbeitsbeginn -> Arbeitsbeginn, in der Mittagspause -> Pausenende (vor dem Laden: unveraendert). */
export function workStart(moment: Date): Date {
  return workingHours.value ? startOnWorkday(workingHours.value, moment) : moment
}

/**
 * Darf hier ein Termin beginnen? Nicht im Feierabend, nicht am Wochenende
 * (prueft das Backend genauso). Vor dem Laden: ja.
 */
export function canStartAt(moment: Date): boolean {
  return !workingHours.value || isWorkingStart(workingHours.value, moment)
}

/** Grund, warum hier kein Termin beginnen darf – fuer die Anzeige beim Ziehen. */
export function closedReason(moment: Date): string {
  return workingHours.value && !windowsOn(workingHours.value, moment).length
    ? 'Kein Arbeitstag – hier nicht möglich'
    : 'Feierabend – hier nicht möglich'
}

/** Letztes moegliches Termin-Ende bis moment am selben Tag (Feierabend -> Arbeitsschluss). */
export function workEndBefore(moment: Date): Date | null {
  return workingHours.value ? workingEndBefore(workingHours.value, moment) : moment
}

/** Naechster Arbeitsbeginn ab moment (nach Feierabend: naechster Morgen). */
export function nextWorkStart(moment: Date): Date {
  return workingHours.value ? nextWorkingStart(workingHours.value, moment) : moment
}

/** Termin aus der Mittagspause heraushalten (wie das Backend beim Speichern). */
export function fitToWork(startsAt: Date, endsAt: Date): [Date, Date] {
  return workingHours.value ? fitAroundBreaks(workingHours.value, startsAt, endsAt) : [startsAt, endsAt]
}

/** Hinweise zu Beginn/Ende ausserhalb der Arbeitszeit. */
export function workTimeWarnings(startsAt: Date, endsAt: Date): string[] {
  return workingHours.value ? timeWarnings(workingHours.value, startsAt, endsAt) : []
}

/** "frei bis Mi 03.12. · 21,0 h Arbeitszeit" – fuer "Brauche Arbeit" mit Zeitraum. */
export function describeFreeTime(from: Date, until: Date): string {
  const minutes = workingHours.value ? durationMinutes(workingHours.value, from, until) : 0
  return `frei bis ${formatDayMonth(until)}${minutes > 0 ? ` · ${formatHours(minutes)} Arbeitszeit` : ''}`
}
