<script setup lang="ts">
import { computed } from 'vue'
import type { Absence, Job, OverviewWorker } from '@/api/types'
import { useNow } from '@/composables/useNow'
import { jobSegmentsOn } from '@/utils/calendar'
import { workerColor } from '@/utils/domain'
import { addDays, isWeekend, sameDay, startOfDay, startOfMonth, startOfWeek } from '@/utils/time'
import CustomerTag from '../CustomerTag.vue'

const MAX_CHIPS = 3
const WEEKDAYS = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So']

const props = defineProps<{
  month: Date
  workers: OverviewWorker[]
  jobs: Job[]
  absences?: Absence[]
  conflicts?: Map<number, string[]>
  canOpenAbsence?: boolean
}>()
defineEmits<{ open: [job: Job]; openAbsence: [absence: Absence]; showDay: [day: Date] }>()

const now = useNow()

const colorOf = (job: Job) => workerColor(props.workers.findIndex((w) => w.user.id === job.assignee?.id))

/** Ganze Wochen von Montag vor dem Monatsersten bis Sonntag nach dem Letzten. */
const cells = computed(() => {
  const first = startOfMonth(props.month)
  const last = addDays(new Date(first.getFullYear(), first.getMonth() + 1, 1), -1)
  const start = startOfWeek(first)
  const count = Math.round((startOfWeek(last).getTime() - start.getTime()) / 86_400_000) + 7

  return Array.from({ length: count }, (_, i) => {
    const day = addDays(start, i)
    const next = addDays(day, 1)
    // Wie Tag/Woche: ueber das Wochenende weiterlaufende Auftraege dort nicht zeigen.
    const jobs = props.jobs.filter((job) => jobSegmentsOn(job, day).length > 0)
    const absences = (props.absences ?? []).filter((a) => new Date(a.startsAt) < next && new Date(a.endsAt) > day)

    return {
      day,
      jobs,
      absences,
      inMonth: day.getMonth() === first.getMonth(),
      weekend: isWeekend(day),
      today: sameDay(day, now.value),
      free: jobs.length === 0 && !isWeekend(day) && day >= startOfDay(now.value),
    }
  })
})
</script>

<template>
  <div class="month">
    <div class="month__weekdays">
      <span v-for="(name, i) in WEEKDAYS" :key="name" :class="{ 'month__weekend-name': i >= 5 }">{{ name }}</span>
    </div>
    <div class="month__grid">
      <div
        v-for="cell in cells"
        :key="cell.day.toISOString()"
        class="month__cell"
        :class="{ 'month__cell--weekend': cell.weekend }"
        @click.self="$emit('showDay', cell.day)"
      >
        <button
          class="month__date"
          :class="{ 'month__date--today': cell.today, 'month__date--faded': !cell.inMonth || cell.weekend }"
          :aria-label="`Tagesansicht ${cell.day.toLocaleDateString('de-AT')}`"
          @click="$emit('showDay', cell.day)"
        >
          {{ cell.day.getDate() }}
        </button>

        <component
          :is="canOpenAbsence ? 'button' : 'span'"
          v-for="absence in cell.absences"
          :key="`a${absence.id}`"
          class="month__absence"
          :title="`${absence.user.fullName} – Abwesend: ${absence.label}`"
          @click="canOpenAbsence && $emit('openAbsence', absence)"
        >
          {{ absence.user.initials }} · {{ absence.label }}
        </component>

        <button
          v-for="job in cell.jobs.slice(0, MAX_CHIPS)"
          :key="job.id"
          class="month__chip accent tinted"
          :class="{ 'month__chip--done': job.status === 'erledigt', 'month__chip--conflict': conflicts?.has(job.id) }"
          :style="{ '--accent': colorOf(job) }"
          :title="`${job.title}${job.assignee ? ' · ' + job.assignee.fullName : ''}${job.apprentice ? ' + ' + job.apprentice.fullName : ''}${conflicts?.has(job.id) ? '\n' + conflicts.get(job.id)!.join('\n') : ''}`"
          @click="$emit('open', job)"
        >
          <CustomerTag v-if="job.customer" compact class="month__chip-tag" :customer="job.customer" />
          <span class="month__chip-title">{{ job.assignee?.initials ?? '–' }}<template v-if="job.apprentice">+{{ job.apprentice.initials }}</template> · {{ job.title }}</span>
        </button>

        <button v-if="cell.jobs.length > MAX_CHIPS" class="link month__more" @click="$emit('showDay', cell.day)">
          +{{ cell.jobs.length - MAX_CHIPS }} weitere
        </button>
        <span v-else-if="cell.free" class="month__free">noch frei</span>
      </div>
    </div>
  </div>
</template>

<style scoped>
.month {
  min-width: 840px;
}

.month__absence {
  display: block;
  width: 100%;
  margin-top: 4px;
  padding: 3px 6px;
  overflow: hidden;
  border: 1px dashed var(--absence);
  border-radius: var(--radius-sm);
  background: var(--absence-soft);
  color: var(--absence-ink);
  font: inherit;
  font-size: 10px;
  font-weight: 600;
  text-align: left;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.month__weekdays,
.month__grid {
  display: grid;
  grid-template-columns: repeat(7, minmax(0, 1fr));
}

.month__weekdays {
  border-bottom: 1px solid var(--border);
}

.month__weekdays span {
  padding: 14px;
  color: var(--muted);
  font-size: 11px;
  font-weight: 600;
}

.month__weekdays .month__weekend-name {
  color: var(--faint);
}

.month__cell {
  display: flex;
  flex-direction: column;
  gap: 5px;
  min-height: 172px;
  padding: 8px;
  border-bottom: 1px solid var(--grid);
  border-left: 1px solid var(--grid);
  background: var(--surface);
  cursor: pointer;
}

.month__cell--weekend {
  background: var(--surface-alt);
}

.month__date {
  align-self: flex-start;
  min-width: 26px;
  height: 24px;
  margin-bottom: 6px;
  padding: 0 6px;
  border: 0;
  border-radius: 12px;
  background: none;
  font-size: 12px;
  font-weight: 600;
}

.month__date--faded {
  color: var(--faint);
}

.month__date--today {
  background: var(--primary);
  color: var(--on-primary);
  font-weight: 700;
}

.month__chip {
  position: relative;
  display: flex;
  align-items: center;
  gap: 4px;
  height: 21px;
  padding: 0 8px;
  overflow: hidden;
  border: 0;
  border-radius: 5px;
  font-size: 10px;
  font-weight: 500;
  text-align: left;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.month__chip-title {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
}

.month__chip-tag {
  min-width: 0;
  max-width: 55%;
}

.month__chip--conflict {
  box-shadow: inset 0 0 0 1.5px var(--danger);
}

.month__chip--done {
  opacity: 0.55;
}

.month__more {
  align-self: flex-start;
  margin: 2px 0 0 6px;
  font-size: 10px;
  font-weight: 600;
}

.month__free {
  margin-left: 6px;
  color: var(--faint);
  font-size: 10px;
}
</style>
