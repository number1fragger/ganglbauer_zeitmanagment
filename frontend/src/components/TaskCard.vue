<script setup lang="ts">
import { computed } from 'vue'
import type { Job, User } from '@/api/types'
import {
  canPause,
  canSendToTodo,
  canStart,
  canWorkOn,
  isDone,
  resumesFor,
  isOverdue,
  waitsForCalendar,
  priorityColor,
  workState,
} from '@/utils/domain'
import { formatDayMonth, formatRange, formatTime, sameDay, spanDays } from '@/utils/time'
import AppIcon from './AppIcon.vue'
import CustomerTag from './CustomerTag.vue'
import LiveDuration from './LiveDuration.vue'
import RemainingTime from './RemainingTime.vue'
import PriorityChip from './PriorityChip.vue'

/** Karte in der Aufgabenverwaltung (Kanban) und in "Meine Arbeiten". */
const props = defineProps<{
  job: Job
  user: User | null
  busy?: boolean
  draggable?: boolean
  conflict?: string[]
}>()
const emit = defineEmits<{
  open: [job: Job]
  start: [job: Job]
  pause: [job: Job]
  keepPaused: [job: Job]
  toTodo: [job: Job]
  complete: [job: Job]
  hide: [job: Job]
}>()

/** "13:00" – Zeitpunkt, zu dem die Zeit nach der Mittagspause weiterlaeuft. */
const resumeTime = computed(() =>
  props.job.resumesAt
    ? new Date(props.job.resumesAt).toLocaleTimeString('de-AT', {
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
      })
    : '',
)

const state = computed(() => workState(props.job))
const overdue = computed(() => isOverdue(props.job))

const when = computed(() => {
  const { startsAt, endsAt } = props.job
  if (!startsAt || !endsAt) return null
  const start = new Date(startsAt)
  const end = new Date(endsAt)
  const days = spanDays(start, end)
  if (days > 1)
    return {
      short: `${formatDayMonth(start)} – ${formatDayMonth(end)}`,
      long: formatRange(start, end),
    }
  const today = sameDay(start, new Date())
  return {
    short: `${today ? 'Heute' : formatDayMonth(start)}, ${formatTime(start)}–${formatTime(end)}`,
    long: formatRange(start, end),
  }
})
</script>

<template>
  <article
    class="task accent"
    :class="[`task--${state}`, { 'task--overdue': overdue, 'task--draggable': draggable }]"
    :style="{ '--accent': isDone(job) ? 'var(--faint)' : priorityColor(job.priority) }"
    :draggable="draggable"
    tabindex="0"
    :aria-label="`${job.title}, öffnen`"
    @click="emit('open', job)"
    @keydown.enter.self="emit('open', job)"
  >
    <header class="task__head">
      <div class="task__heading">
        <CustomerTag v-if="job.customer" :customer="job.customer" />
        <h3 class="task__title">{{ job.title }}</h3>
      </div>
      <span v-if="job.assignee" class="avatar avatar--small" :title="job.assignee.fullName">{{
        job.assignee.initials
      }}</span>
      <span
        v-if="job.apprentice"
        class="avatar avatar--small task__apprentice"
        :title="`Zweite Person: ${job.apprentice.fullName}`"
        >{{ job.apprentice.initials }}</span
      >
    </header>
    <p v-if="user && job.apprentice?.id === user.id" class="task__role">
      Als zweite Person eingeteilt · zuständig: {{ job.assignee?.fullName ?? 'noch niemand' }}
    </p>

    <div class="task__chips">
      <PriorityChip v-if="!isDone(job)" :priority="job.priority" />
      <span
        v-if="when"
        class="chip"
        :class="{ 'chip--plain': !overdue }"
        :style="overdue ? { '--chip': 'var(--danger)' } : undefined"
        :title="when.long"
      >
        <AppIcon :name="overdue ? 'alert' : 'calendar'" :size="11" /> {{ when.short }}
      </span>
      <span
        v-else-if="!isDone(job)"
        class="chip chip--plain"
        title="Noch nicht im Kalender eingeplant"
      >
        <AppIcon name="calendar-off" :size="11" /> Ohne Termin
      </span>
      <span
        v-if="conflict?.length"
        class="chip"
        style="--chip: var(--danger)"
        :title="`Überschneidung mit ${conflict.join(', ')}`"
      >
        <AppIcon name="layers" :size="11" /> Konflikt
      </span>
    </div>

    <footer v-if="job.started" class="task__foot">
      <span class="task__time" title="Tatsächlich erfasste Arbeitszeit (Ist-Zeit)">
        <span v-if="state === 'running'" class="task__live" aria-hidden="true" />
        <AppIcon v-else name="clock" :size="12" />
        <LiveDuration :job="job" /> erfasst
      </span>
      <RemainingTime :job="job" />
      <span
        v-if="state === 'paused' && resumesFor(job, user)"
        class="task__state task__state--resume"
        >Mittagspause · läuft um {{ resumeTime }} weiter</span
      >
      <span v-else-if="state === 'paused'" class="task__state">pausiert</span>
      <span v-else-if="waitsForCalendar(job, user)" class="task__state"
        >noch nicht im Kalender – Start nach dem Einplanen</span
      >
    </footer>

    <div v-if="isDone(job) && canWorkOn(job, user)" class="task__actions">
      <button
        type="button"
        class="task__action"
        :disabled="busy"
        aria-label="Ausblenden (steht dann unter „Ausgeblendet“)"
        data-tip="Ausblenden"
        @click.stop="emit('hide', job)"
      >
        <AppIcon name="eye-off" :size="13" />
      </button>
    </div>
    <div v-if="!isDone(job) && canWorkOn(job, user)" class="task__actions" @click.stop>
      <button
        v-if="canStart(job, user)"
        class="task__action task__action--start"
        :disabled="busy"
        :aria-label="job.status === 'in_arbeit' ? 'Fortsetzen' : 'Arbeit starten'"
        :data-tip="job.status === 'in_arbeit' ? 'Fortsetzen' : 'Starten'"
        @click="emit('start', job)"
      >
        <AppIcon name="play" :size="13" />
      </button>
      <button
        v-if="canPause(job, user)"
        class="task__action task__action--pause"
        :disabled="busy"
        aria-label="Pausieren"
        data-tip="Pausieren"
        @click="emit('pause', job)"
      >
        <AppIcon name="pause" :size="13" />
      </button>
      <button
        v-if="resumesFor(job, user)"
        class="task__action task__action--pause"
        :disabled="busy"
        :aria-label="`Pausiert lassen – läuft sonst um ${resumeTime} weiter`"
        data-tip="Pausiert lassen"
        @click="emit('keepPaused', job)"
      >
        <AppIcon name="pause" :size="13" />
      </button>
      <button
        v-if="canSendToTodo(job, user)"
        class="task__action task__action--todo"
        :disabled="busy"
        aria-label="Zurück in die To-do-Liste (nur der Rest wird später eingeplant)"
        data-tip="Zurück in To-do"
        @click="emit('toTodo', job)"
      >
        <AppIcon name="calendar-off" :size="13" />
      </button>
      <button
        class="task__action task__action--done"
        :disabled="busy"
        aria-label="Abschließen"
        data-tip="Abschließen"
        @click="emit('complete', job)"
      >
        <AppIcon name="check" :size="14" />
      </button>
    </div>
  </article>
</template>

<style scoped>
.task {
  position: relative;
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 12px 12px 12px 15px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  background: var(--surface);
  box-shadow: var(--shadow-sm);
  cursor: pointer;
  transition:
    box-shadow 0.15s,
    border-color 0.15s,
    transform 0.15s;
}

.task:hover {
  border-color: var(--border-strong);
  box-shadow: var(--shadow);
}

.task--draggable {
  cursor: grab;
}

.task--done {
  background: var(--surface-alt);
}

.task--done .task__title {
  color: var(--muted);
  text-decoration: line-through;
  text-decoration-color: var(--faint);
}

.task--running {
  border-color: color-mix(in srgb, var(--primary) 45%, var(--border));
}

.task__head {
  display: flex;
  align-items: flex-start;
  gap: 6px;
  min-width: 0;
}

.task__heading {
  display: flex;
  flex: 1;
  flex-direction: column;
  align-items: flex-start;
  gap: 3px;
  min-width: 0;
}

.task__title {
  max-width: 100%;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  font-size: 13px;
  font-weight: 600;
  line-height: 1.35;
  overflow-wrap: anywhere;
}

.task__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}

.task__foot {
  min-height: 28px;
  padding-right: 96px;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  color: var(--muted);
  font-size: 11px;
  font-weight: 500;
}

.task__time {
  display: inline-flex;
  align-items: center;
  gap: 5px;
}

.task__time--over {
  color: var(--danger);
}

.task__live {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: var(--primary);
  animation: pulse 1.6s ease-in-out infinite;
}

.task__state {
  color: var(--warning-ink);
}

.task__state--resume {
  color: var(--primary);
}

.task__actions {
  position: absolute;
  right: 8px;
  bottom: 8px;
  display: flex;
  gap: 4px;
  opacity: 0;
  transition: opacity 0.15s;
}

.task:hover .task__actions,
.task:focus-within .task__actions,
.task--running .task__actions {
  opacity: 1;
}

.task__action {
  display: grid;
  place-items: center;
  width: 28px;
  height: 28px;
  border: 1px solid var(--border);
  border-radius: 50%;
  background: var(--surface);
  color: var(--muted);
}

.task__action:hover:not(:disabled) {
  color: var(--text);
  background: var(--surface-muted);
}

.task__action--start {
  color: var(--primary);
}

.task__action--pause {
  color: var(--warning-ink);
}

.task__action--todo:hover:not(:disabled) {
  border-color: var(--primary);
  background: var(--primary-soft);
  color: var(--primary);
}

.task__action--done:hover:not(:disabled) {
  border-color: var(--success);
  background: var(--success-soft);
  color: var(--success);
}

@keyframes pulse {
  50% {
    opacity: 0.3;
  }
}

/* Touch: Aktionen immer sichtbar und groesser */
@media (hover: none) {
  .task__foot {
    padding-right: 0;
  }

  .task__actions {
    position: static;
    justify-content: flex-end;
    opacity: 1;
  }

  .task__action {
    width: 40px;
    height: 40px;
  }
}
.task__apprentice {
  margin-left: -6px;
  outline: 2px solid var(--surface);
  background: color-mix(in srgb, var(--worker-3) 18%, var(--surface));
  color: var(--worker-3);
}

.task__role {
  margin: 2px 0 0;
  color: var(--worker-3);
  font-size: 11px;
  font-weight: 600;
}
</style>
