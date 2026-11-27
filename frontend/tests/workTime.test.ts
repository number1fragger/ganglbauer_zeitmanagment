/**
 * Zeitberechnung im Frontend – dieselben Faelle wie WorkingHoursTest im Backend.
 * Ausfuehren: npm run test:unit
 */
import { strict as assert } from 'node:assert'
import { test } from 'node:test'
import {
  blockedRanges,
  dayBounds,
  durationMinutes,
  endFor,
  fitAroundBreaks,
  nextWorkingStart,
  skipBreak,
  startOnWorkday,
  workingEndBefore,
  timeWarnings,
  windowsOn,
  type WorkingHoursConfig,
} from '../src/utils/workTime.ts'

const config: WorkingHoursConfig = {
  timezone: 'Europe/Vienna',
  days: {
    '1': { start: '07:30', end: '17:00' },
    '2': { start: '07:30', end: '17:00' },
    '3': { start: '07:30', end: '17:00' },
    '4': { start: '07:30', end: '17:00' },
    '5': { start: '07:30', end: '13:15' },
    '6': null,
    '7': null,
  },
  breaks: [{ start: '12:00', end: '13:00', label: 'Mittagspause', days: [1, 2, 3, 4] }],
  summary: '',
}

/** Lokale Zeit "2026-09-28 10:00" (Montag) */
const d = (value: string) => {
  const [date, time = '00:00'] = value.split(' ')
  const [y, m, day] = date!.split('-').map(Number)
  const [h, min] = time.split(':').map(Number)
  return new Date(y!, m! - 1, day!, h!, min!)
}
const fmt = (date: Date) =>
  `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')} ${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`

test('Arbeitsfenster ohne Mittagspause, Freitag kürzer und ohne Pause, Wochenende frei', () => {
  const hhmm = (w: [Date, Date]) => [fmt(w[0]).slice(11), fmt(w[1]).slice(11)]
  assert.deepEqual(windowsOn(config, d('2026-09-28')).map(hhmm), [['07:30', '12:00'], ['13:00', '17:00']])
  assert.deepEqual(windowsOn(config, d('2026-10-02')).map(hhmm), [['07:30', '13:15']])
  assert.deepEqual(windowsOn(config, d('2026-10-03')), [])
})

test('Dauer ändern berechnet das Ende – Mittagspause wird übersprungen', () => {
  assert.equal(fmt(endFor(config, d('2026-09-28 10:00'), 180)), '2026-09-28 14:00')
  assert.equal(fmt(endFor(config, d('2026-09-28 10:00'), 120)), '2026-09-28 12:00')
})

test('mehrtägige Dauer läuft am nächsten Arbeitstag weiter', () => {
  assert.equal(fmt(endFor(config, d('2026-09-28 15:00'), 240)), '2026-09-29 09:30')
  assert.equal(fmt(endFor(config, d('2026-10-02 13:00'), 180)), '2026-10-05 10:15')
  assert.equal(fmt(endFor(config, d('2026-10-02 11:00'), 120)), '2026-10-02 13:00', 'freitags ohne Mittagspause')
})

test('Beginn außerhalb der Arbeitszeit rechnet nach Uhrzeit', () => {
  assert.equal(fmt(endFor(config, d('2026-10-03 09:00'), 120)), '2026-10-03 11:00')
  assert.equal(durationMinutes(config, d('2026-10-03 09:00'), d('2026-10-03 11:00')), 120)
})

test('Beginn/Ende ändern aktualisiert die Dauer', () => {
  assert.equal(durationMinutes(config, d('2026-09-28 11:00'), d('2026-09-28 14:00')), 120)
  assert.equal(durationMinutes(config, d('2026-10-02 13:00'), d('2026-10-05 10:15')), 180)
})

test('Dauer und Ende sind widerspruchsfrei', () => {
  for (const start of ['2026-09-28 07:30', '2026-09-28 11:15', '2026-09-29 16:45', '2026-10-02 13:30']) {
    for (const minutes of [15, 60, 210, 480, 1000]) {
      const end = endFor(config, d(start), minutes)
      assert.equal(durationMinutes(config, d(start), end), minutes, `${start} + ${minutes}`)
    }
  }
})

test('Warnungen für Mittagspause und außerhalb der Arbeitszeit', () => {
  assert.deepEqual(timeWarnings(config, d('2026-09-28 11:00'), d('2026-09-28 14:00')), [])
  assert.match(timeWarnings(config, d('2026-09-28 12:15'), d('2026-09-28 13:30'))[0]!, /Beginn in der Mittagspause/)
  assert.match(timeWarnings(config, d('2026-09-28 11:00'), d('2026-09-28 13:00'))[0]!, /Ende in der Mittagspause/)
  assert.match(timeWarnings(config, d('2026-10-02 13:00'), d('2026-10-02 15:00'))[0]!, /Freitag: 07:30–13:15/)
  assert.match(timeWarnings(config, d('2026-10-03 08:00'), d('2026-10-03 09:00'))[0]!, /arbeitsfreien Tag \(Samstag\)/)
})

test('Kalenderraster und schattierte Zeiten', () => {
  assert.deepEqual(dayBounds(config), { start: 7.5, end: 17 })
  assert.deepEqual(blockedRanges(config, d('2026-10-02'), 7, 17), [
    { from: 7, to: 7.5, label: '' },
    { from: 13.25, to: 17, label: 'Feierabend' },
  ])
  assert.deepEqual(blockedRanges(config, d('2026-10-01'), 7, 17)[1], { from: 12, to: 13, label: 'Mittagspause' })
})

test('Mittagspause zaehlt nie als Arbeitszeit – wie im Backend', () => {
  assert.equal(fmt(skipBreak(config, d('2026-09-28 12:30'))), '2026-09-28 13:00')
  assert.equal(durationMinutes(config, d('2026-09-28 12:30'), d('2026-09-28 15:00')), 120)
  assert.equal(fmt(endFor(config, d('2026-09-28 12:00'), 120)), '2026-09-28 15:00')
})

test('Termine werden aus der Mittagspause herausgehalten', () => {
  const fit = (from: string, to: string) =>
    fitAroundBreaks(config, d(from), d(to)).map(fmt).join(' – ')

  assert.equal(fit('2026-09-28 11:00', '2026-09-28 12:30'), '2026-09-28 11:00 – 2026-09-28 12:00')
  assert.equal(fit('2026-09-28 12:00', '2026-09-28 14:00'), '2026-09-28 13:00 – 2026-09-28 14:00')
  assert.equal(fit('2026-09-28 12:15', '2026-09-28 13:00'), '2026-09-28 13:00 – 2026-09-28 13:45')
  assert.equal(fit('2026-09-28 16:00', '2026-09-28 18:00'), '2026-09-28 16:00 – 2026-09-28 18:00')
  assert.equal(fit('2026-10-03 12:00', '2026-10-03 14:00'), '2026-10-03 12:00 – 2026-10-03 14:00')
})

test('Naechster Arbeitsbeginn: nach Feierabend, in der Pause und am Wochenende', () => {
  const next = (value: string) => fmt(nextWorkingStart(config, d(value)))
  assert.equal(next('2026-09-28 09:30'), '2026-09-28 09:30', 'in der Arbeitszeit bleibt es')
  assert.equal(next('2026-09-28 06:00'), '2026-09-28 07:30')
  assert.equal(next('2026-09-28 12:30'), '2026-09-28 13:00', 'Mittagspause')
  assert.equal(next('2026-09-28 17:30'), '2026-09-29 07:30', 'nach Feierabend')
  assert.equal(next('2026-10-02 13:30'), '2026-10-05 07:30', 'Freitag ab 13:15 -> Montag')
  assert.equal(next('2026-10-03 10:00'), '2026-10-05 07:30', 'Samstag -> Montag')
})

test('In den Kalender gezogen: Beginn vor 07:30 wird 07:30, in der Pause nach der Pause', () => {
  const start = (value: string) => fmt(startOnWorkday(config, d(value)))
  assert.equal(start('2026-09-28 07:00'), '2026-09-28 07:30', 'oberste Zeile im Kalender')
  assert.equal(start('2026-09-28 07:15'), '2026-09-28 07:30')
  assert.equal(start('2026-09-28 09:00'), '2026-09-28 09:00')
  assert.equal(start('2026-09-28 12:15'), '2026-09-28 13:00', 'Mittagspause')
  assert.equal(start('2026-10-02 07:00'), '2026-10-02 07:30', 'Freitag')
  assert.equal(start('2026-10-03 07:00'), '2026-10-03 07:00', 'Samstag bleibt')
})

test('Termin-Ende nicht im Feierabend: auf Arbeitsschluss bzw. Pausenbeginn begrenzt', () => {
  const end = (value: string) => {
    const result = workingEndBefore(config, d(value))
    return result ? fmt(result) : null
  }
  assert.equal(end('2026-09-28 16:00'), '2026-09-28 16:00', 'in der Arbeitszeit bleibt es')
  assert.equal(end('2026-09-28 18:30'), '2026-09-28 17:00', 'Feierabend -> Arbeitsschluss')
  assert.equal(end('2026-09-28 12:30'), '2026-09-28 12:00', 'Mittagspause -> Pausenbeginn')
  assert.equal(end('2026-10-02 15:00'), '2026-10-02 13:15', 'Freitag')
  assert.equal(end('2026-09-28 07:00'), null, 'vor Arbeitsbeginn')
  assert.equal(end('2026-10-03 10:00'), null, 'Samstag')
})
