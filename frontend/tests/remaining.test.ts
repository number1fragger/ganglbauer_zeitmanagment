/**
 * Restzeit: geplant minus gearbeitete volle Minuten – zaehlt minuetlich
 * herunter und zeigt das Ueberziehen an.
 */
import { strict as assert } from 'node:assert'
import { test } from 'node:test'
import type { Job } from '../src/api/types.ts'
import { plannedMinutesOf, remainingMinutesOf } from '../src/utils/domain.ts'
import { formatRemaining } from '../src/utils/time.ts'

const job = (extra: Partial<Job>): Job =>
  ({ id: 1, status: 'in_arbeit', plannedMinutes: 120, workMinutes: 90, actualSeconds: 0, ...extra }) as Job

test('Geplant sind die angegebenen Stunden, sonst die Dauer des Termins', () => {
  assert.equal(plannedMinutesOf(job({})), 120)
  assert.equal(plannedMinutesOf(job({ plannedMinutes: null })), 90)
  assert.equal(plannedMinutesOf(job({ plannedMinutes: null, workMinutes: null })), null)
})

test('Jede volle gearbeitete Minute zieht eine Minute ab', () => {
  assert.equal(remainingMinutesOf(job({}), 0), 120)
  assert.equal(remainingMinutesOf(job({}), 59), 120, 'angefangene Minute zaehlt noch nicht')
  assert.equal(remainingMinutesOf(job({}), 60), 119)
  assert.equal(remainingMinutesOf(job({}), 61 * 60), 59)
  assert.equal(remainingMinutesOf(job({ actualSeconds: 30 * 60 })), 90, 'ohne Angabe: Serverwert')
})

test('Ueber der geplanten Zeit wird die Restzeit negativ', () => {
  assert.equal(remainingMinutesOf(job({}), 125 * 60), -5)
  assert.equal(formatRemaining(-5), '5 min über Plan')
  assert.equal(formatRemaining(119), 'noch 1 h 59 min')
  assert.equal(formatRemaining(0), 'noch 0 min')
})

test('Ohne Planung oder wenn erledigt: keine Restzeit', () => {
  assert.equal(remainingMinutesOf(job({ plannedMinutes: null, workMinutes: null }), 60), null)
  assert.equal(remainingMinutesOf(job({ status: 'erledigt' }), 60), null)
})
