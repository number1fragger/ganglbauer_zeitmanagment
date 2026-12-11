<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { jobsApi } from '@/api'
import { errorMessage } from '@/api/http'
import type { Job, JobInput, Priority, ScheduleShift, ScheduleWarning, UserRef } from '@/api/types'
import { confirmAction } from '@/composables/useConfirm'
import { useJobActions } from '@/composables/useJobActions'
import { toast, toastSaved, toastShifted } from '@/composables/useToast'
import {
  fitToWork,
  nextWorkStart,
  workDuration,
  workEnd,
  workingHours,
  workStart,
  workTimeWarnings,
  rememberWorkDays,
  describeHours,
} from '@/composables/useWorkingHours'
import { useAuthStore } from '@/stores/auth'
import { DEFAULT_SLOT_MINUTES } from '@/utils/calendar'
import {
  canPause,
  canSendToTodo,
  canStart,
  canWorkOn,
  isDone,
  plannedMinutesOf,
  priorities,
  resumesFor,
  worksInWorkshop,
} from '@/utils/domain'
import {
  formatDateTimeShort,
  formatDuration,
  formatRange,
  formatTime,
  sameDay,
  spanDays,
  toLocalInput,
} from '@/utils/time'
import AppIcon from './AppIcon.vue'
import BaseModal from './BaseModal.vue'
import CustomerTag from './CustomerTag.vue'
import FollowUpDialog from './FollowUpDialog.vue'
import LiveDuration from './LiveDuration.vue'
import RemainingTime from './RemainingTime.vue'
import StatusChip from './StatusChip.vue'

/**
 * Detail-, Anlege- und Bearbeitungsdialog einer Arbeit (wie eine
 * Trello-Karte). Nur der Titel ist Pflicht – ein Termin ist optional.
 * Arbeiter sehen die Karte, koennen aber nur arbeiten (starten, pausieren,
 * abschliessen), nicht planen.
 *
 * Termin: Beginn, Ende und Dauer (Arbeitszeit) haengen zusammen –
 *  - Beginn geaendert: die Dauer bleibt, das Ende rueckt nach,
 *  - Ende geaendert: die Dauer wird neu berechnet,
 *  - Dauer geaendert: das Ende wird ab dem Beginn neu berechnet.
 * Mittagspause, Feierabend und Wochenenden zaehlen dabei nicht (Regeln und
 * Zeiten wie im Backend, siehe utils/workTime.ts).
 *
 * Neuer Auftrag: Solange Beginn bzw. Dauer nicht selbst eingetragen sind,
 * stellt sich das Zeitfenster von allein ein – Beginn in der Arbeitszeit,
 * fruehestens wenn der gewaehlte Mitarbeiter frei ist, Dauer = geplante Stunden.
 */
const props = defineProps<{
  job?: Job | null
  /** Vorbelegung beim Anlegen, z. B. aus einem Klick in den Kalender. */
  defaults?: { startsAt?: Date; assigneeId?: number | null }
  workers: UserRef[]
  /** Mitarbeiter-ID -> frei ab (laut Kalender), fuer den Vorschlag beim Anlegen. */
  availability?: Record<number, string>
}>()

const emit = defineEmits<{ close: []; saved: [job: Job]; deleted: [id: number]; changed: [] }>()

const auth = useAuthStore()
const current = ref<Job | null>(props.job ?? null)
const editing = computed(() => current.value !== null)
const canEdit = computed(() => auth.isPlanner)
const done = computed(() => current.value !== null && isDone(current.value))
const started = computed(() => current.value?.started ?? false)

// Bei eigener Arbeitszeit (Teilzeit) rechnet alles mit der des Zustaendigen.
rememberWorkDays(props.workers)
const initialPerson = props.job?.assignee?.id ?? props.defaults?.assigneeId ?? null
const initialStart = props.job?.startsAt
  ? new Date(props.job.startsAt)
  : props.defaults?.startsAt
    ? nextWorkStart(props.defaults.startsAt, initialPerson) // Klick in Pause oder Feierabend -> naechster Arbeitsbeginn
    : null
const initialEnd = props.job?.endsAt
  ? new Date(props.job.endsAt)
  : initialStart
    ? workEnd(initialStart, DEFAULT_SLOT_MINUTES, initialPerson)
    : null
const initialMinutes =
  initialStart && initialEnd
    ? workDuration(initialStart, initialEnd, initialPerson)
    : DEFAULT_SLOT_MINUTES

/** Minuten -> Stunden als Kommazahl fuer das Eingabefeld (3,25 h). */
const toHours = (minutes: number) => Math.round((minutes / 60) * 100) / 100

const form = reactive({
  title: props.job?.title ?? '',
  description: props.job?.description ?? '',
  customer: props.job?.customer ?? '',
  /** Geplante Stunden (Aufwand), unabhaengig vom Termin */
  plannedHours: (props.job?.plannedMinutes ? toHours(props.job.plannedMinutes) : '') as number | '',
  priority: (props.job?.priority ?? 'mittel') as Priority,
  assigneeId: props.job?.assignee?.id ?? props.defaults?.assigneeId ?? null,
  apprenticeId: props.job?.apprentice?.id ?? null,
  scheduled: initialStart !== null,
  startsAt: initialStart ? toLocalInput(initialStart) : '',
  endsAt: initialEnd ? toLocalInput(initialEnd) : '',
  /** Dauer in Stunden (Arbeitszeit) */
  durationHours: toHours(initialMinutes) as number | '',
  unlockSchedule: false,
})

/** Der aktuelle Zustaendige muss auswaehlbar sein, auch wenn er nicht in der Liste steht. */
const workerOptions = computed(() => {
  const assignee = current.value?.assignee
  return assignee && !props.workers.some((w) => w.id === assignee.id)
    ? [...props.workers, assignee]
    : props.workers
})

/** Zweite Person: ein weiterer Arbeiter oder Lehrling (prueft auch das Backend). */
const apprenticeOptions = computed(() => {
  const assigned = currentApprentice()
  const options = props.workers.filter((w) => worksInWorkshop(w.role) && w.id !== form.assigneeId)
  return assigned && !options.some((w) => w.id === assigned.id) ? [...options, assigned] : options
})

function currentApprentice(): UserRef | null {
  return current.value?.apprentice ?? null
}

// Wird die zweite Person zum Zustaendigen, ist sie nicht mehr zusaetzlich eingetragen.
watch(
  () => form.assigneeId,
  (id) => {
    if (id !== null && id === form.apprenticeId) form.apprenticeId = null
  },
)

const scheduleLocked = computed(() => done.value || (started.value && !form.unlockSchedule))

/** Begonnene Arbeit neu terminieren: vorgeschlagen wird nur noch die Restzeit. */
watch(
  () => form.unlockSchedule,
  (unlocked) => {
    const rest = current.value?.remainingMinutes
    if (!unlocked || !rest || !form.startsAt) return
    form.durationHours = toHours(rest)
    onDurationChange()
  },
)
const error = ref('')
const busy = ref(false)

/** Erklaerung zum Termin: Dauer als Arbeitszeit, ggf. mehrtaegig bzw. mit Mittagspause. */
const calendarInfo = computed(() => {
  if (!form.scheduled || !form.startsAt || !form.endsAt) return null
  const start = new Date(form.startsAt)
  const end = new Date(form.endsAt)
  if (!(end > start)) return 'Das Ende muss nach dem Beginn liegen.'
  const days = spanDays(start, end)
  const work = workDuration(start, end, form.assigneeId)
  const clock = Math.round((end.getTime() - start.getTime()) / 60_000)
  const parts = [`${formatDuration(work * 60)} Arbeitszeit`]
  if (days > 1) parts.push(`über ${days} Kalendertage`)
  else if (clock > work) parts.push(`Mittagspause bzw. arbeitsfreie Zeit nicht mitgerechnet`)
  return parts.join(' · ')
})

/** Selbst eingetragen? Dann stellt sich nichts mehr von allein um. */
const startTouched = ref(initialStart !== null)
const durationTouched = ref(props.job != null)

function toggleSchedule(on: boolean): void {
  form.scheduled = on
  if (on && !form.startsAt) {
    const minutes = plannedMinutes.value ?? DEFAULT_SLOT_MINUTES
    form.durationHours = toHours(minutes)
    applyStart(props.defaults?.startsAt ?? suggestedStart())
  }
}

function nextHalfHour(): Date {
  const now = new Date()
  now.setMinutes(now.getMinutes() < 30 ? 30 : 60, 0, 0)
  return now
}

/** Vorschlag: ab der naechsten halben Stunde in der Arbeitszeit, fruehestens wenn der Zustaendige frei ist. */
function suggestedStart(): Date {
  const start = nextWorkStart(nextHalfHour(), form.assigneeId)
  const free = form.assigneeId !== null ? props.availability?.[form.assigneeId] : undefined
  return free && new Date(free) > start ? nextWorkStart(new Date(free), form.assigneeId) : start
}

/** Beginn setzen, Dauer behalten, Ende nachziehen. */
function applyStart(start: Date): void {
  const minutes = durationMinutes.value ?? DEFAULT_SLOT_MINUTES
  form.startsAt = toLocalInput(start)
  form.endsAt = toLocalInput(workEnd(start, minutes, form.assigneeId))
}

// Anderen Mitarbeiter gewaehlt: der Vorschlag richtet sich nach dessen freier Zeit.
watch(
  () => form.assigneeId,
  () => {
    if (!editing.value && form.scheduled && !startTouched.value) applyStart(suggestedStart())
  },
)

const plannedMinutes = computed(() => {
  const hours = Number(form.plannedHours)
  return form.plannedHours !== '' && Number.isFinite(hours) && hours > 0
    ? Math.round(hours * 60)
    : null
})

// Geplante Stunden eingetragen: die Dauer im Kalender zieht mit, solange sie nicht selbst geaendert wurde.
watch(plannedMinutes, (minutes) => {
  if (!form.scheduled || durationTouched.value || !minutes || !form.startsAt) return
  form.durationHours = toHours(minutes)
  form.endsAt = toLocalInput(workEnd(new Date(form.startsAt), minutes, form.assigneeId))
})

const hoursSummary = computed(
  () => describeHours(form.assigneeId) ?? workingHours.value?.summary ?? '',
)

const durationMinutes = computed(() => {
  const hours = Number(form.durationHours)
  return Number.isFinite(hours) && hours > 0 ? Math.round(hours * 60) : null
})

/** Beginn geaendert: die Dauer (Arbeitszeit) bleibt, das Ende rueckt nach. */
function onStartChange(): void {
  if (!form.startsAt) return
  startTouched.value = true
  const start = workStart(new Date(form.startsAt), form.assigneeId) // nicht in der Mittagspause beginnen
  const minutes = durationMinutes.value ?? DEFAULT_SLOT_MINUTES
  form.startsAt = toLocalInput(start)
  form.endsAt = toLocalInput(workEnd(start, minutes, form.assigneeId))
  form.durationHours = toHours(minutes)
}

/** Ende geaendert: die Dauer wird neu berechnet. */
function onEndChange(): void {
  if (!form.startsAt || !form.endsAt) return
  durationTouched.value = true
  const start = new Date(form.startsAt)
  const typed = new Date(form.endsAt)
  if (typed <= start) return
  const end = fitToWork(start, typed, form.assigneeId)[1] // nicht in der Mittagspause enden
  form.endsAt = toLocalInput(end)
  form.durationHours = toHours(workDuration(start, end, form.assigneeId))
}

/** Dauer geaendert: das Ende wird ab dem Beginn neu berechnet. */
function onDurationChange(): void {
  if (!form.startsAt || durationMinutes.value === null) return
  durationTouched.value = true
  form.endsAt = toLocalInput(
    workEnd(new Date(form.startsAt), durationMinutes.value, form.assigneeId),
  )
}

// ---- Hinweise vor dem Speichern ----------------------------------------------

/** Vom Server: Arbeitszeit, Ueberschneidungen, Abwesenheiten (wie beim Speichern). */
const serverWarnings = ref<ScheduleWarning[] | null>(null)
/** Vom Server: wohin der Auftrag bei deaktivierter Parallelarbeit kommt und was nach hinten rutscht. */
const serverShift = ref<ScheduleShift | null>(null)
let checkTimer = 0
let checkToken = 0

const scheduleKey = computed(() =>
  canEdit.value && form.scheduled && form.startsAt && form.endsAt
    ? [form.startsAt, form.endsAt, form.assigneeId, form.apprenticeId].join('|')
    : '',
)

watch(
  scheduleKey,
  (key) => {
    window.clearTimeout(checkTimer)
    serverWarnings.value = null
    serverShift.value = null
    if (!key) return
    const token = ++checkToken
    checkTimer = window.setTimeout(async () => {
      const start = new Date(form.startsAt)
      const end = new Date(form.endsAt)
      if (!(end > start)) return
      try {
        const result = await jobsApi.check({
          startsAt: start.toISOString(),
          endsAt: end.toISOString(),
          assigneeId: form.assigneeId,
          apprenticeId: form.apprenticeId,
          jobId: current.value?.id,
        })
        if (token === checkToken) {
          serverWarnings.value = result.warnings
          serverShift.value = result.shift ?? null
        }
      } catch {
        /* Hinweise sind nur Unterstuetzung – ohne Server bleiben die lokalen */
      }
    }, 350)
  },
  { immediate: true },
)
onBeforeUnmount(() => window.clearTimeout(checkTimer))

/** Angezeigte Hinweise: vom Server, solange die Antwort fehlt die lokale Arbeitszeitpruefung. */
const warnings = computed<ScheduleWarning[]>(() => {
  if (!form.scheduled || !form.startsAt || !form.endsAt || done.value) return []
  if (serverWarnings.value) return serverWarnings.value
  const start = new Date(form.startsAt)
  const end = new Date(form.endsAt)
  if (!(end > start)) return []
  return workTimeWarnings(start, end, form.assigneeId).map((message) => ({
    type: 'arbeitszeit',
    message,
  }))
})

/** Der Auftrag selbst wird verschoben: neuer Termin, sonst nichts. */
const ownMove = computed(() => {
  const shift = serverShift.value
  if (!shift || done.value || !form.scheduled) return null
  if (new Date(shift.startsAt).getTime() === new Date(form.startsAt).getTime()) return null
  return formatRange(new Date(shift.startsAt), new Date(shift.endsAt))
})

/** Andere Auftraege, die danach nach hinten rutschen. */
const movedJobs = computed(() => {
  if (!serverShift.value || done.value || !form.scheduled) return []
  return serverShift.value.moved.map((job) => ({
    id: job.id,
    text: `${job.title}${job.customer ? ` (${job.customer})` : ''} → ${formatRange(new Date(job.startsAt), new Date(job.endsAt))}`,
  }))
})

/** Warnungen ohne die "verschoben"-Meldung, die die Infobox ohnehin zeigt. */
const shownWarnings = computed(() =>
  ownMove.value ? warnings.value.filter((w) => w.type !== 'verschoben') : warnings.value,
)

function payload(): JobInput {
  const scheduled = form.scheduled && form.startsAt
  return {
    title: form.title,
    description: form.description || null,
    customer: form.customer || null,
    priority: form.priority,
    plannedMinutes: plannedMinutes.value,
    assigneeId: form.assigneeId,
    apprenticeId: form.apprenticeId,
    startsAt: scheduled ? new Date(form.startsAt).toISOString() : null,
    endsAt: scheduled && form.endsAt ? new Date(form.endsAt).toISOString() : null,
    confirmStartedChange: form.unlockSchedule,
  }
}

async function save(): Promise<void> {
  if (!canEdit.value) return
  error.value = ''
  busy.value = true
  try {
    const job = current.value
      ? await jobsApi.update(current.value.id, payload())
      : await jobsApi.create(payload())
    toastSaved(
      current.value
        ? 'Änderungen gespeichert.'
        : job.scheduled
          ? 'Auftrag eingeplant.'
          : 'Auftrag angelegt.',
      job.warnings,
    )
    toastShifted(job.shifted)
    emit('saved', job)
  } catch (e) {
    error.value = errorMessage(e)
  } finally {
    busy.value = false
  }
}

/** Termin entfernen – der Auftrag kehrt in die To-do-Liste zurueck, Ist-Zeit bleibt. */
async function unschedule(): Promise<void> {
  if (!current.value) return
  busy.value = true
  try {
    current.value = { ...current.value, ...(await jobsApi.unschedule(current.value.id)) }
    form.scheduled = false
    toast('Termin entfernt – der Auftrag steht wieder in der To-do-Liste.', 'success')
    emit('changed')
  } catch (e) {
    error.value = errorMessage(e)
  } finally {
    busy.value = false
  }
}

async function remove(): Promise<void> {
  if (!current.value) return
  const ok = await confirmAction({
    title: 'Arbeit löschen?',
    message: `„${current.value.title}“ und alle erfassten Arbeitsabschnitte werden endgültig gelöscht.`,
    confirmLabel: 'Löschen',
    tone: 'danger',
  })
  if (!ok) return
  try {
    await jobsApi.remove(current.value.id)
    toast('Arbeit gelöscht.', 'success')
    emit('deleted', current.value.id)
  } catch (e) {
    error.value = errorMessage(e)
  }
}

// ---- Arbeitsablauf (Start/Pause/Abschluss) --------------------------------

async function reload(): Promise<void> {
  if (!current.value) return
  try {
    current.value = await jobsApi.get(current.value.id)
  } catch {
    /* Anzeige bleibt beim letzten Stand */
  }
}

const actions = useJobActions(async () => {
  await reload()
  emit('changed')
})

onMounted(reload)

async function onFollowUpApplied(): Promise<void> {
  actions.followUp.value = null
  await reload()
  emit('changed')
}

const entries = computed(() => current.value?.timeEntries ?? [])

function entryLabel(startedAt: string, endedAt: string | null): string {
  const start = new Date(startedAt)
  if (!endedAt) return `${formatDateTimeShort(start)} – läuft`
  const end = new Date(endedAt)
  return sameDay(start, end)
    ? `${formatDateTimeShort(start)} – ${formatTime(end)}`
    : `${formatDateTimeShort(start)} – ${formatDateTimeShort(end)}`
}

/** Fuer die Tastenkombination Entf im Kalender (PlanningView). */
defineExpose({ canDelete: computed(() => editing.value && canEdit.value), remove })
</script>

<template>
  <BaseModal
    :title="editing ? (canEdit ? 'Auftrag bearbeiten' : 'Auftrag') : 'Neuer Auftrag'"
    :subtitle="
      editing
        ? undefined
        : 'Nur der Titel ist Pflicht. Ohne Termin landet der Auftrag in der To-do-Liste neben dem Kalender.'
    "
    :width="860"
    @close="emit('close')"
  >
    <!-- Kunde ganz oben links, waehrend der Eingabe live -->
    <template v-if="form.customer.trim()" #eyebrow>
      <CustomerTag class="job-customer" :customer="form.customer.trim()" />
    </template>

    <template v-if="current" #header>
      <div class="job-head">
        <StatusChip :job="current" />
        <span v-if="current.scheduled" class="chip chip--plain">
          <AppIcon name="calendar" :size="11" /> Im Kalender
        </span>
        <span v-else-if="!done" class="chip chip--plain">
          <AppIcon name="list" :size="11" /> In der To-do-Liste
        </span>
      </div>
    </template>

    <form class="job-form" @submit.prevent="save">
      <div class="job-form__main">
        <label class="field">
          <span class="field__label">Kunde</span>
          <input
            v-model="form.customer"
            class="input"
            maxlength="150"
            autofocus
            :disabled="!canEdit"
            placeholder="optional"
          />
        </label>

        <label class="field">
          <span class="field__label">Titel</span>
          <input
            v-model="form.title"
            class="input job-form__title"
            maxlength="150"
            required
            :disabled="!canEdit"
            placeholder="z. B. Bremsen hinten tauschen"
          />
        </label>

        <label class="field">
          <span class="field__label">Beschreibung</span>
          <textarea
            v-model="form.description"
            class="input"
            rows="4"
            maxlength="5000"
            :disabled="!canEdit"
            placeholder="Was ist zu tun? Teile, Hinweise, Kundenwünsche …"
          />
        </label>

        <!-- Ist-Zeit: nur die erfassten Arbeitsabschnitte, unabhaengig vom Kalender -->
        <section v-if="current" class="time-box">
          <h3 class="section-title">Zeiterfassung</h3>
          <dl class="time-box__stats">
            <div>
              <dt>Ist-Zeit</dt>
              <dd>
                <LiveDuration :job="current" />
              </dd>
            </div>
            <template v-if="plannedMinutesOf(current) !== null && !isDone(current)">
              <div>
                <dt>Geplant</dt>
                <dd>{{ formatDuration((plannedMinutesOf(current) ?? 0) * 60) }}</dd>
              </div>
              <div>
                <dt>Restzeit</dt>
                <dd class="time-box__small"><RemainingTime :job="current" /></dd>
              </div>
            </template>
            <div>
              <dt>Erster Start</dt>
              <dd class="time-box__small">
                {{
                  current.firstStartedAt
                    ? formatDateTimeShort(new Date(current.firstStartedAt))
                    : '–'
                }}
              </dd>
            </div>
            <div>
              <dt>Abschnitte</dt>
              <dd>
                {{ current.entryCount
                }}<small v-if="current.workedDays > 1"> an {{ current.workedDays }} Tagen</small>
              </dd>
            </div>
          </dl>

          <ul v-if="entries.length" class="entries">
            <li
              v-for="entry in entries"
              :key="entry.id"
              :class="{ 'entries--running': entry.running }"
            >
              <span class="tabular">{{ entryLabel(entry.startedAt, entry.endedAt) }}</span>
              <span class="entries__who">{{ entry.user?.shortName ?? entry.userName }}</span>
              <span class="tabular entries__dur">{{
                entry.running ? 'läuft' : formatDuration(entry.durationSeconds)
              }}</span>
              <span
                v-if="entry.autoClosed"
                class="chip"
                style="--chip: var(--warning)"
                title="Nicht pausiert – automatisch am Abend beendet"
              >
                auto. beendet
              </span>
            </li>
          </ul>
          <p v-else class="time-box__empty">
            Noch nicht gestartet – es wurde keine Arbeitszeit erfasst.
          </p>

          <div class="time-box__actions">
            <button
              v-if="canStart(current, auth.user)"
              type="button"
              class="btn btn--primary"
              :disabled="actions.busyId.value !== null"
              @click="actions.start(current)"
            >
              <AppIcon name="play" :size="14" />
              {{ current.status === 'in_arbeit' ? 'Fortsetzen' : 'Arbeit starten' }}
            </button>
            <button
              v-if="canPause(current, auth.user)"
              type="button"
              class="btn btn--warning"
              :disabled="actions.busyId.value !== null"
              @click="actions.pause(current)"
            >
              <AppIcon name="pause" :size="14" /> Pausieren
            </button>
            <button
              v-if="resumesFor(current, auth.user)"
              type="button"
              class="btn btn--warning"
              :disabled="actions.busyId.value !== null"
              title="In der Mittagspause gestoppt – läuft sonst nach der Pause von selbst weiter"
              @click="actions.keepPaused(current)"
            >
              <AppIcon name="pause" :size="14" /> Pausiert lassen
            </button>
            <button
              v-if="canSendToTodo(current, auth.user) && current.started"
              type="button"
              class="btn btn--outline"
              :disabled="actions.busyId.value !== null"
              title="Termin entfernen – später wird nur noch die Restzeit eingeplant"
              @click="actions.toTodo(current)"
            >
              <AppIcon name="calendar-off" :size="14" /> Zurück in To-do (nur Rest)
            </button>
            <button
              v-if="!done && canWorkOn(current, auth.user)"
              type="button"
              class="btn btn--success"
              :disabled="actions.busyId.value !== null"
              @click="actions.complete(current)"
            >
              <AppIcon name="check" :size="14" /> Abschließen
            </button>
            <button
              v-if="done && canWorkOn(current, auth.user)"
              type="button"
              class="btn btn--outline"
              :disabled="actions.busyId.value !== null"
              @click="actions.reopen(current)"
            >
              <AppIcon name="reopen" :size="14" /> Wieder öffnen
            </button>
            <button
              v-if="done && canWorkOn(current, auth.user)"
              type="button"
              class="btn btn--outline"
              :disabled="actions.busyId.value !== null"
              :title="
                current.hiddenAt
                  ? 'Wieder in Kalender und Listen anzeigen'
                  : 'Aus Kalender und Listen ausblenden – bleibt unter „Ausgeblendet“'
              "
              @click="current.hiddenAt ? actions.unhide(current) : actions.hide(current)"
            >
              <AppIcon :name="current.hiddenAt ? 'eye' : 'eye-off'" :size="14" />
              {{ current.hiddenAt ? 'Wieder einblenden' : 'Ausblenden' }}
            </button>
          </div>
        </section>
      </div>

      <aside class="job-form__side">
        <label class="field">
          <span class="field__label">Zuständig</span>
          <select v-model="form.assigneeId" class="input" :disabled="!canEdit || current?.running">
            <option :value="null">Noch niemand</option>
            <option v-for="worker in workerOptions" :key="worker.id" :value="worker.id">
              {{ worker.fullName }}{{ worker.role === 'lehrling' ? ' (Lehrling)' : '' }}
            </option>
          </select>
        </label>

        <label class="field">
          <span class="field__label">Zweite Person <small>(optional, arbeitet mit)</small></span>
          <select v-model="form.apprenticeId" class="input" :disabled="!canEdit">
            <option :value="null">Niemand</option>
            <option v-for="person in apprenticeOptions" :key="person.id" :value="person.id">
              {{ person.fullName }}{{ person.role === 'lehrling' ? ' (Lehrling)' : '' }}
            </option>
          </select>
          <span v-if="canEdit && form.apprenticeId" class="field__hint"
            >Beide sehen den Auftrag im Kalender und erfassen ihre eigene Zeit.</span
          >
        </label>

        <fieldset class="field job-form__plain">
          <legend class="field__label">Priorität</legend>
          <div class="segmented job-form__priorities">
            <button
              v-for="p in priorities"
              :key="p.value"
              type="button"
              :aria-pressed="form.priority === p.value"
              :disabled="!canEdit"
              @click="form.priority = p.value"
            >
              <span class="dot" :style="{ '--dot': p.color }" />{{ p.label }}
            </button>
          </div>
        </fieldset>

        <label class="field">
          <span class="field__label">Geplante Stunden <small>(optional)</small></span>
          <input
            v-model="form.plannedHours"
            class="input"
            type="number"
            min="0.25"
            step="0.25"
            inputmode="decimal"
            :disabled="!canEdit"
            placeholder="z. B. 2,5"
          />
          <span class="field__hint">Erwarteter Aufwand – gilt auch ohne Termin.</span>
        </label>

        <div class="field schedule">
          <label class="checkbox schedule__toggle">
            <input
              type="checkbox"
              :checked="form.scheduled"
              :disabled="!canEdit || scheduleLocked"
              @change="toggleSchedule(($event.target as HTMLInputElement).checked)"
            />
            <AppIcon name="calendar" :size="15" /> Im Kalender einplanen
          </label>

          <template v-if="form.scheduled">
            <label class="field">
              <span class="field__label">Beginn</span>
              <input
                v-model="form.startsAt"
                class="input"
                type="datetime-local"
                step="900"
                required
                :disabled="!canEdit || scheduleLocked"
                @change="onStartChange"
              />
            </label>
            <label class="field">
              <span class="field__label">Ende</span>
              <input
                v-model="form.endsAt"
                class="input"
                type="datetime-local"
                step="900"
                :min="form.startsAt"
                required
                :disabled="!canEdit || scheduleLocked"
                @change="onEndChange"
              />
            </label>
            <label class="field">
              <span class="field__label">Dauer <small>(Stunden Arbeitszeit)</small></span>
              <input
                v-model="form.durationHours"
                class="input"
                type="number"
                min="0.25"
                step="0.25"
                inputmode="decimal"
                :disabled="!canEdit || scheduleLocked"
                @change="onDurationChange"
              />
            </label>
            <p v-if="calendarInfo" class="field__hint">{{ calendarInfo }}</p>
            <p v-if="hoursSummary" class="field__hint schedule__hours">
              Arbeitszeit: {{ hoursSummary }}
            </p>
            <div v-if="ownMove || movedJobs.length" class="schedule__shift" role="status">
              <p v-if="ownMove">
                Parallele Aufträge sind aus – dieser Auftrag wird auf {{ ownMove }} gelegt.
              </p>
              <template v-if="movedJobs.length">
                <p>Danach rutschen nach hinten:</p>
                <ul>
                  <li v-for="job in movedJobs" :key="job.id">{{ job.text }}</li>
                </ul>
              </template>
            </div>
            <ul v-if="shownWarnings.length" class="schedule__warnings" role="status">
              <li v-for="(w, i) in shownWarnings" :key="i" :class="`schedule__warning--${w.type}`">
                <AppIcon
                  :name="
                    w.type === 'arbeitszeit'
                      ? 'clock'
                      : w.type === 'abwesenheit'
                        ? 'calendar-off'
                        : 'layers'
                  "
                  :size="13"
                />
                <span>{{ w.message }}</span>
              </li>
            </ul>
          </template>
          <p v-else class="field__hint">
            Ohne Termin steht der Auftrag in der To-do-Liste und kann in den Kalender gezogen
            werden.
          </p>
          <button
            v-if="current?.scheduled && !done && canEdit"
            type="button"
            class="link schedule__remove"
            :disabled="busy"
            @click="unschedule"
          >
            <AppIcon name="calendar-off" :size="13" /> Aus dem Kalender nehmen (zurück in die
            To-do-Liste)
          </button>

          <p v-if="done && canEdit" class="field__hint schedule__lock">
            <AppIcon name="info" :size="13" /> Abgeschlossen – Termin ist gesperrt.
          </p>
          <label v-else-if="started && canEdit" class="checkbox schedule__lock">
            <input v-model="form.unlockSchedule" type="checkbox" />
            Bereits begonnen – Termin trotzdem ändern
          </label>
        </div>
      </aside>

      <p v-if="error" class="form-error job-form__wide" role="alert">{{ error }}</p>

      <footer class="job-form__actions job-form__wide">
        <button
          v-if="editing && canEdit"
          type="button"
          class="btn btn--ghost job-form__delete"
          :disabled="busy"
          @click="remove"
        >
          <AppIcon name="trash" :size="15" /> Löschen
        </button>
        <button type="button" class="btn btn--outline" @click="emit('close')">
          {{ canEdit ? 'Abbrechen' : 'Schließen' }}
        </button>
        <button v-if="canEdit" class="btn btn--primary" :disabled="busy">
          {{ editing ? 'Speichern' : form.scheduled ? 'Einplanen' : 'In To-do-Liste anlegen' }}
        </button>
      </footer>
    </form>

    <FollowUpDialog
      v-if="actions.followUp.value && current"
      :follow-up="actions.followUp.value"
      :title="current.title"
      @close="actions.followUp.value = null"
      @applied="onFollowUpApplied"
    />
  </BaseModal>
</template>

<style scoped>
.job-customer {
  margin-bottom: 6px;
  font-size: 12px;
}

.job-head {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 8px;
}

.job-form {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 280px;
  gap: 18px 28px;
}

.job-form__main,
.job-form__side {
  display: flex;
  flex-direction: column;
  gap: 16px;
  min-width: 0;
}

.job-form__wide {
  grid-column: 1 / -1;
}

.job-form__title {
  height: 44px;
  font-size: 15px;
  font-weight: 600;
}

.job-form__plain {
  margin: 0;
  padding: 0;
  border: 0;
}

.job-form__plain legend {
  margin-bottom: 6px;
}

.job-form__priorities {
  display: flex;
}

.job-form__priorities button {
  display: inline-flex;
  flex: 1;
  align-items: center;
  justify-content: center;
  gap: 6px;
  min-width: 0;
}

.field__label small {
  color: var(--faint);
  font-weight: 500;
}

.schedule {
  gap: 10px;
  padding: 12px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  background: var(--surface-alt);
}

.schedule__toggle {
  font-weight: 600;
}

.schedule .input[type='datetime-local'] {
  font-size: 12px;
}

.schedule__hours {
  color: var(--faint);
}

.schedule__warnings {
  display: grid;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.schedule__warnings li {
  display: flex;
  align-items: flex-start;
  gap: 6px;
  padding: 7px 9px;
  border-radius: var(--radius-sm);
  background: var(--warning-soft);
  color: var(--warning-ink);
  font-size: 11px;
  line-height: 1.4;
}

.schedule__warnings li :deep(svg) {
  flex: none;
  margin-top: 1px;
}

.schedule__warnings .schedule__warning--ueberschneidung,
.schedule__warnings .schedule__warning--abwesenheit {
  background: var(--danger-soft);
  color: var(--danger);
}

.schedule__shift {
  display: grid;
  gap: 4px;
  padding: 7px 9px;
  border-radius: var(--radius-sm);
  background: var(--warning-soft);
  color: var(--warning-ink);
  font-size: 11px;
  line-height: 1.4;
}

.schedule__shift p {
  margin: 0;
}

.schedule__shift ul {
  display: grid;
  gap: 2px;
  margin: 0;
  padding-left: 16px;
}

.schedule__remove {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  align-self: flex-start;
  font-size: 12px;
  text-align: left;
}

.schedule__lock {
  display: flex;
  align-items: center;
  gap: 6px;
  color: var(--warning-ink);
  font-size: 11px;
}

.time-box {
  display: flex;
  flex-direction: column;
  gap: 12px;
  padding: 16px;
  border: 1px solid var(--border);
  border-radius: var(--radius-lg);
  background: var(--surface-alt);
}

.time-box__stats {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(110px, 1fr));
  gap: 10px;
  margin: 0;
}

.time-box__stats dt {
  color: var(--muted);
  font-size: 11px;
  font-weight: 600;
}

.time-box__stats dd {
  margin: 2px 0 0;
  font-size: 17px;
  font-weight: 700;
}

.time-box__stats small {
  color: var(--muted);
  font-size: 11px;
  font-weight: 500;
}

.time-box__small {
  font-size: 13px !important;
  font-weight: 600 !important;
}

.time-box__empty {
  color: var(--muted);
  font-size: 12px;
}

.time-box__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.entries {
  display: grid;
  gap: 4px;
  max-height: 180px;
  margin: 0;
  padding: 0;
  overflow-y: auto;
  list-style: none;
}

.entries li {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 6px 10px;
  border-radius: var(--radius-sm);
  background: var(--surface);
  font-size: 12px;
}

.entries--running {
  box-shadow: inset 3px 0 0 var(--primary);
}

.entries__who {
  color: var(--muted);
}

.entries__dur {
  margin-left: auto;
  font-weight: 600;
}

.job-form__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 10px;
  padding-top: 18px;
  border-top: 1px solid var(--border);
}

.job-form__actions .btn {
  min-width: 104px;
}

.job-form__delete {
  margin-right: auto;
  color: var(--danger);
}

@media (max-width: 760px) {
  .job-form {
    grid-template-columns: 1fr;
  }

  .job-form__actions .btn {
    flex: 1;
  }

  .job-form__delete {
    flex-basis: 100%;
    order: 3;
  }
}
</style>
