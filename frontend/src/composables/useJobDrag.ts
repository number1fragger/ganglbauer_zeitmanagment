import { reactive } from 'vue'
import type { Job } from '@/api/types'
import {
  endAfterMove,
  gridEndHour,
  gridMoment,
  gridStartHour,
  HOUR_PX,
  type MoveEvent,
} from '@/utils/calendar'
import { canStartAt, closedReason, workStart } from '@/composables/useWorkingHours'
import { fromDateKey } from '@/utils/time'

const SNAP = 15
const THRESHOLD = 5
const PAD = 3

export interface DropTarget {
  /** slot = Platz im Kalender, unschedule = zurueck in die To-do-Liste */
  kind: 'slot' | 'unschedule'
  key: string
  assigneeId: number | null
  startsAt: Date
  endsAt: Date
  left: number
  top: number
  width: number
}

export const drag = reactive({
  job: null as Job | null,
  active: false,
  dropping: false,
  x: 0,
  y: 0,
  grabX: 0,
  grabY: 0,
  width: 0,
  height: 0,
  target: null as DropTarget | null,
  /** Lehrlings-Kopie eines Auftrags: nur die Zeit aendern, nie die Zustaendigkeit. */
  keepAssignee: false,
  /** Warum hier nicht abgelegt werden kann (z. B. Feierabend) – fuer die Anzeige. */
  blocked: null as string | null,
})

let origin = { x: 0, y: 0 }
let onDrop: ((event: MoveEvent) => void) | null = null

export function beginDrag(
  event: PointerEvent,
  job: Job,
  callback: (event: MoveEvent) => void,
  options: { keepAssignee?: boolean } = {},
): void {
  if (event.button !== 0 || drag.job) return
  const rect = (event.currentTarget as HTMLElement).getBoundingClientRect()

  origin = { x: event.clientX, y: event.clientY }
  Object.assign(drag, {
    job,
    active: false,
    dropping: false,
    target: null,
    grabX: event.clientX - rect.left,
    grabY: event.clientY - rect.top,
    x: rect.left,
    y: rect.top,
    width: rect.width,
    height: rect.height,
    keepAssignee: options.keepAssignee ?? false,
  })
  onDrop = callback
  window.addEventListener('pointermove', onMove)
  window.addEventListener('pointerup', onUp)
  window.addEventListener('pointercancel', cancel)
  window.addEventListener('keydown', onKey)
}

function updateTarget(event: PointerEvent): void {
  const job = drag.job
  const under = document.elementFromPoint(event.clientX, event.clientY)

  // Zurueck in die To-do-Liste: nur fuer eingeplante Arbeiten sinnvoll.
  drag.blocked = null
  const todo = under?.closest<HTMLElement>('[data-drop-unschedule]')
  if (job && todo) {
    const rect = todo.getBoundingClientRect()
    drag.target = job.scheduled
      ? {
          kind: 'unschedule',
          key: 'unschedule',
          assigneeId: null,
          startsAt: new Date(),
          endsAt: new Date(),
          left: rect.left + 12,
          top: event.clientY - drag.grabY,
          width: rect.width - 24,
        }
      : null
    return
  }

  const column = under?.closest<HTMLElement>('[data-drop-day]')
  const day = column ? fromDateKey(column.dataset.dropDay) : null
  if (!job || !column || !day) {
    drag.target = null
    return
  }

  const rect = column.getBoundingClientRect()
  const rawMinutes = ((event.clientY - drag.grabY - rect.top - PAD) / HOUR_PX) * 60
  const maxMinutes = (gridEndHour() - gridStartHour()) * 60 - SNAP
  const minutes = Math.min(Math.max(Math.round(rawMinutes / SNAP) * SNAP, 0), maxMinutes)
  const dropped = gridMoment(day, minutes)
  const owner = column.dataset.dropAssignee
  const keep = owner === 'keep' || drag.keepAssignee
  const assigneeId = keep ? (job.assignee?.id ?? null) : owner ? Number(owner) : null
  // Vor Arbeitsbeginn bzw. in die Mittagspause gezogen: der Termin beginnt danach.
  const startsAt = workStart(dropped, assigneeId)
  // In den Feierabend (auch den eigenen bei Teilzeit) oder aufs Wochenende kann nichts eingetragen werden.
  drag.blocked = canStartAt(startsAt, assigneeId) ? null : closedReason(startsAt, assigneeId)
  if (drag.blocked) {
    drag.target = null
    return
  }
  const top =
    rect.top + (minutes / 60 + (startsAt.getTime() - dropped.getTime()) / 3_600_000) * HOUR_PX + PAD

  drag.target = {
    kind: 'slot',
    key: column.dataset.dropKey ?? '',
    assigneeId,
    startsAt,
    // Die Dauer (Arbeitszeit) bleibt beim Verschieben gleich.
    endsAt: endAfterMove(job, startsAt, assigneeId),
    left: rect.left + 4,
    width: rect.width - 8,
    top,
  }
}

function onMove(event: PointerEvent): void {
  if (!drag.active) {
    if (Math.hypot(event.clientX - origin.x, event.clientY - origin.y) < THRESHOLD) return
    drag.active = true
  }
  drag.x = event.clientX - drag.grabX
  drag.y = event.clientY - drag.grabY
  updateTarget(event)
}

function onUp(): void {
  const { job, target, active } = drag
  removeListeners()
  if (!active || !job) return reset()

  const swallow = (event: Event) => event.stopPropagation()
  window.addEventListener('click', swallow, { capture: true, once: true })
  setTimeout(() => window.removeEventListener('click', swallow, true), 0)

  if (!target) return reset()
  drag.dropping = true
  const callback = onDrop
  setTimeout(() => {
    callback?.(
      target.kind === 'unschedule'
        ? { kind: 'unschedule', job }
        : { kind: 'slot', job, startsAt: target.startsAt, assigneeId: target.assigneeId },
    )
    reset()
  }, 180)
}

function cancel(): void {
  removeListeners()
  reset()
}

const onKey = (event: KeyboardEvent) => event.key === 'Escape' && cancel()

function removeListeners(): void {
  window.removeEventListener('pointermove', onMove)
  window.removeEventListener('pointerup', onUp)
  window.removeEventListener('pointercancel', cancel)
  window.removeEventListener('keydown', onKey)
}

function reset(): void {
  Object.assign(drag, {
    job: null,
    active: false,
    dropping: false,
    target: null,
    keepAssignee: false,
    blocked: null,
  })
  onDrop = null
}
