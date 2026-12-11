<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { absencesApi, jobsApi, planningApi, requestsApi, settingsApi } from '@/api'
import { errorMessage } from '@/api/http'
import type { Absence, Job, Overview, OverviewWorker } from '@/api/types'
import { useAuthStore } from '@/stores/auth'
import AbsenceDialog from '@/components/AbsenceDialog.vue'
import AssignRequestDialog from '@/components/AssignRequestDialog.vue'
import AppIcon from '@/components/AppIcon.vue'
import AgendaList from '@/components/calendar/AgendaList.vue'
import DayCalendar from '@/components/calendar/DayCalendar.vue'
import DragGhost from '@/components/calendar/DragGhost.vue'
import DaySidebar from '@/components/calendar/DaySidebar.vue'
import MonthCalendar from '@/components/calendar/MonthCalendar.vue'
import ScheduleDialog from '@/components/calendar/ScheduleDialog.vue'
import TodoSidebar from '@/components/calendar/TodoSidebar.vue'
import WeekCalendar from '@/components/calendar/WeekCalendar.vue'
import WeekSidebar from '@/components/calendar/WeekSidebar.vue'
import JobDialog from '@/components/JobDialog.vue'
import { useBreakpoint } from '@/composables/useBreakpoint'
import { confirmAction } from '@/composables/useConfirm'
import { drag } from '@/composables/useJobDrag'
import { resize } from '@/composables/useJobResize'
import { rememberWorkDays } from '@/composables/useWorkingHours'
import { useStoredToggle } from '@/composables/useStoredToggle'
import {
  loadSchedulingSettings,
  overlapsAreConflicts,
  parallelScheduling,
} from '@/composables/useSchedulingSettings'
import { toast, toastSaved, toastShifted } from '@/composables/useToast'
import { endAfterMove, type MoveEvent, type ResizeEvent } from '@/utils/calendar'
import { findConflicts, isDone, isMovable, listConflicts } from '@/utils/domain'
import {
  addDays,
  formatDuration,
  formatLongDate,
  formatHours,
  formatMonth,
  formatRange,
  formatTime,
  fromDateKey,
  isoWeek,
  sameDay,
  startOfDay,
  startOfMonth,
  startOfWeek,
  toDateKey,
} from '@/utils/time'

type Mode = 'tag' | 'woche' | 'monat'

const modes: { value: Mode; label: string }[] = [
  { value: 'tag', label: 'Tag' },
  { value: 'woche', label: 'Woche' },
  { value: 'monat', label: 'Monat' },
]

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const { isMobile, isDesktop } = useBreakpoint()

// Ansicht und Datum stehen in der URL, damit Neuladen und Teilen funktionieren.
const mode = computed<Mode>(() => {
  const value = route.query.ansicht
  if (value === 'woche' || value === 'monat' || value === 'tag') return value
  return isMobile.value ? 'tag' : 'woche'
})
const anchor = computed(
  () => fromDateKey(route.query.datum as string | undefined) ?? startOfDay(new Date()),
)

function show(nextMode: Mode, date: Date): void {
  void router.replace({
    query: {
      ansicht: nextMode,
      datum: toDateKey(date),
      ...(selectedWorkerId.value !== null && { mitarbeiter: String(selectedWorkerId.value) }),
    },
  })
}

// ---- Mitarbeiter-Kalender -------------------------------------------------

/** Gewaehlter Mitarbeiter (Planung und Uebersicht); steht in der URL (?mitarbeiter=<id>). null = alle. */
const selectedWorkerId = computed<number | null>(() => {
  if (!auth.seesAll) return null
  const id = Number(route.query.mitarbeiter)
  return Number.isInteger(id) && id > 0 ? id : null
})

function selectWorker(value: string): void {
  const query = { ...route.query }
  delete query.mitarbeiter
  void router.replace({ query: { ...query, ...(value && { mitarbeiter: value }) } })
}

function step(direction: -1 | 1): void {
  const date = anchor.value
  if (mode.value === 'tag') show('tag', addDays(date, direction))
  if (mode.value === 'woche') show('woche', addDays(date, 7 * direction))
  if (mode.value === 'monat')
    show('monat', new Date(date.getFullYear(), date.getMonth() + direction, 1))
}

const range = computed(() => {
  if (mode.value === 'tag') return { from: anchor.value, to: addDays(anchor.value, 1) }
  if (mode.value === 'woche') {
    const monday = startOfWeek(anchor.value)
    return { from: monday, to: addDays(monday, 7) }
  }
  const first = startOfMonth(anchor.value)
  return {
    from: startOfWeek(first),
    to: addDays(startOfWeek(new Date(first.getFullYear(), first.getMonth() + 1, 0)), 7),
  }
})

const title = computed(() => {
  if (mode.value === 'tag') return formatLongDate(anchor.value)
  if (mode.value === 'monat') return formatMonth(anchor.value)
  const { from } = range.value
  const friday = addDays(from, 4)
  const day = (d: Date) =>
    d.toLocaleDateString('de-AT', { day: 'numeric', month: 'short' }).replace(/\.$/, '')
  return `KW ${isoWeek(from)} · ${day(from)} – ${day(friday)} ${friday.getFullYear()}`
})

// ---- Daten ---------------------------------------------------------------

const overview = ref<Overview | null>(null)
const jobs = ref<Job[]>([])
/** Urlaub und persoenliche Termine im Zeitraum (Mitarbeiter: nur die eigenen). */
const absences = ref<Absence[]>([])
/** To-do: offene Auftraege ohne Termin (Status und Einplanung sind getrennt). */
const todos = ref<Job[]>([])
const error = ref('')
const loading = ref(false)
const visibleWorkers = ref<number[]>([])

const workers = computed(() => overview.value?.workers ?? [])
const workerRefs = computed(() => workers.value.map((w) => w.user))
/** frei ab je Mitarbeiter – Vorschlag fuer den Beginn eines neuen Auftrags */
const availability = computed(() =>
  Object.fromEntries(workers.value.map((w) => [w.user.id, w.availableFrom])),
)

const involves = (job: Job, id: number) => job.assignee?.id === id || job.apprentice?.id === id

/** Angezeigte Auftraege/Abwesenheiten: alle oder nur die des gewaehlten Mitarbeiters. */
/** Waehrend am Rand gezogen wird: der Auftrag mit den neuen Zeiten – auch auf weiteren Tagen sichtbar. */
const liveJobs = computed(() => {
  const { job, active, startsAt, endsAt } = resize
  if (!active || !job || !startsAt || !endsAt) return jobs.value
  return jobs.value.map((item) =>
    item.id === job.id
      ? { ...item, startsAt: startsAt.toISOString(), endsAt: endsAt.toISOString() }
      : item,
  )
})
/** Abgeschlossene Auftraege ein-/ausblenden (im Browser gemerkt) – fuer mehr Uebersicht. */
const hideDone = useStoredToggle('werkstatt_hide_done')
const shownJobs = computed(() =>
  liveJobs.value.filter(
    (job) =>
      (!hideDone.value || !isDone(job)) &&
      (selectedWorkerId.value === null || involves(job, selectedWorkerId.value)),
  ),
)
const shownAbsences = computed(() =>
  selectedWorkerId.value === null
    ? absences.value
    : absences.value.filter((a) => a.user.id === selectedWorkerId.value),
)
/** Tagesansicht: nur die Spur des Mitarbeiters. Woche: ueber `visible`, damit die Farben stabil bleiben. */
const shownWorkers = computed(() =>
  selectedWorkerId.value === null
    ? workers.value
    : workers.value.filter((w) => w.user.id === selectedWorkerId.value),
)
const calendarVisible = computed(() =>
  selectedWorkerId.value === null ? visibleWorkers.value : [selectedWorkerId.value],
)
const conflictOptions = computed(() => ({ overlaps: overlapsAreConflicts() }))
const conflicts = computed(() =>
  findConflicts(shownJobs.value, shownAbsences.value, conflictOptions.value),
)

/** Hinweisleiste: wer ist gleichzeitig doppelt eingeplant oder abwesend? */
const conflictList = computed(() =>
  listConflicts(shownJobs.value, shownAbsences.value, conflictOptions.value).map((c) => ({
    job: c.kind === 'overlap' ? c.b : c.job,
    text:
      c.kind === 'overlap'
        ? `${c.person.fullName} ist ${formatDayTime(c.from)} gleichzeitig für „${c.a.title}“ und „${c.b.title}“ eingeplant`
        : `${c.person.fullName} ist abwesend (${c.absence.label}), aber für „${c.job.title}“ eingeplant`,
  })),
)

const formatDayTime = (date: Date) =>
  `${date.toLocaleDateString('de-AT', { weekday: 'short', day: '2-digit', month: '2-digit' })} ${formatTime(date)}`

// ---- Parallele Auftraege ------------------------------------------------------

/** Geteilt mit der Aufgabenseite; null = noch nicht geladen (Schalter ausgeblendet). */
const parallel = parallelScheduling
const parallelBusy = ref(false)

/** Zeile fuer die Rueckfrage: "Titel · Kunde · Zustaendiger → Di 17.11., 07:30 – 09:00" */
function shiftLine(job: Job): string {
  const parts = [job.title, job.customer, job.assignee?.fullName].filter(Boolean)
  const range =
    job.startsAt && job.endsAt ? formatRange(new Date(job.startsAt), new Date(job.endsAt)) : ''
  return range ? `${parts.join(' · ')} → ${range}` : parts.join(' · ')
}

async function setParallel(value: boolean): Promise<void> {
  const previous = parallel.value
  parallel.value = value
  parallelBusy.value = true
  try {
    if (!value && previous) {
      // Ausschalten: erst nachsehen, was sich verschieben wuerde, und nachfragen
      const preview = await settingsApi.update({ parallelScheduling: false, dryRun: true })
      if (preview.shifted.length) {
        const lines = preview.shifted.slice(0, 10).map(shiftLine)
        const rest = preview.shifted.length - lines.length
        if (rest > 0) lines.push(`… und ${rest} weitere`)
        const ok = await confirmAction({
          title: 'Parallele Aufträge ausschalten?',
          message:
            'Bestehende Überschneidungen werden aufgelöst: Spätere Aufträge rutschen auf die nächste freie Zeit. Arbeitszeiten, Mittagspause und Abwesenheiten werden beachtet, bereits begonnene Aufträge bleiben.',
          confirmLabel: 'Ausschalten und verschieben',
          details: lines,
        })
        if (!ok) {
          parallel.value = previous
          return
        }
      }
    }
    const result = await settingsApi.update({ parallelScheduling: value })
    parallel.value = result.parallelScheduling
    toast(
      parallel.value
        ? 'Parallele Aufträge sind erlaubt.'
        : 'Parallele Aufträge sind ausgeschaltet – spätere Aufträge werden automatisch verschoben.',
      'success',
    )
    if (result.shifted?.length) {
      toastShifted(result.shifted)
      await load()
    }
  } catch (e) {
    parallel.value = previous
    toast(errorMessage(e), 'error')
  } finally {
    parallelBusy.value = false
  }
}

let loadToken = 0
/** Laedt Kalender, To-do-Liste und Uebersicht – nach jeder Aenderung aufgerufen. */
async function load(): Promise<void> {
  const token = ++loadToken
  error.value = ''
  loading.value = true
  void loadSchedulingSettings() // kann inzwischen jemand anderer umgestellt haben
  try {
    const [nextJobs, nextOverview, board, nextAbsences] = await Promise.all([
      jobsApi.inRange(range.value.from, range.value.to),
      auth.seesAll ? planningApi.overview() : Promise.resolve(workerOverview()),
      jobsApi.board({ doneDays: 0 }),
      absencesApi.inRange(range.value.from, range.value.to),
    ])
    if (token !== loadToken) return // schon wieder weitergeblaettert
    if (!overview.value) visibleWorkers.value = nextOverview.workers.map((w) => w.user.id)
    overview.value = nextOverview
    jobs.value = nextJobs
    rememberWorkDays([
      ...nextOverview.workers.map((w) => w.user),
      ...nextJobs.flatMap((job) => [job.assignee, job.apprentice]),
    ])
    absences.value = nextAbsences
    todos.value = board.filter((job) => !job.scheduled && job.status !== 'erledigt')
  } catch (e) {
    error.value = errorMessage(e)
  } finally {
    if (token === loadToken) loading.value = false
  }

  function workerOverview(): Overview {
    const user = auth.user
    if (!user) throw new Error('Benutzer konnte nicht geladen werden.')
    const worker: OverviewWorker = {
      user,
      openJobs: 0,
      unscheduledJobs: 0,
      availableFrom: new Date().toISOString(),
    }
    return {
      generatedAt: new Date().toISOString(),
      workers: [worker],
      requests: [],
      conflicts: [],
      absenceConflicts: [],
      followUps: [],
    }
  }
}

watch(range, load, { immediate: true })

// Ueberzogene Arbeiten wachsen minuetlich – und andere planen mit. Nicht
// waehrend Ziehen oder Laengenaendern nachladen.
const refresh = window.setInterval(() => {
  if (document.visibilityState === 'visible' && !drag.job && !resize.job) void load()
}, 60_000)
onUnmounted(() => window.clearInterval(refresh))

// ---- To-do-Seitenleiste ---------------------------------------------------

const COLLAPSE_KEY = 'werkstatt_todo_collapsed'
function readCollapsed(): boolean {
  try {
    return localStorage.getItem(COLLAPSE_KEY) === '1'
  } catch {
    return false
  }
}

/** Desktop: eingeklappt ja/nein (gemerkt). Tablet/Handy: als Schublade geoeffnet ja/nein. */
const collapsed = ref(readCollapsed())
const drawerOpen = ref(false)

function setCollapsed(value: boolean): void {
  collapsed.value = value
  try {
    localStorage.setItem(COLLAPSE_KEY, value ? '1' : '0')
  } catch {
    /* nur fuer diese Sitzung */
  }
}

function toggleTodo(): void {
  if (isDesktop.value) setCollapsed(!collapsed.value)
  else drawerOpen.value = !drawerOpen.value
}

const showSidebar = computed(() => (isDesktop.value ? !collapsed.value : drawerOpen.value))

// Beim Ziehen aus der Schublade den Kalender freigeben.
watch(
  () => drag.active,
  (active) => {
    if (active && !isDesktop.value && !drag.job?.scheduled) drawerOpen.value = false
  },
)

const dropHint = computed(() =>
  mode.value === 'monat' && auth.isPlanner
    ? 'Zum Einplanen in die Tages- oder Wochenansicht wechseln – oder „Einplanen“ verwenden.'
    : null,
)

// ---- Dialoge ----------------------------------------------------------------

interface DialogState {
  job: Job | null
  defaults?: { startsAt?: Date; assigneeId?: number | null }
  requestId?: number
}

const dialog = ref<DialogState | null>(null)
const planning = ref<Job | null>(null)
/** undefined = zu, null = neue Abwesenheit */
const absenceDialog = ref<Absence | null | undefined>(undefined)

function openAbsence(absence: Absence): void {
  if (auth.canManageAbsences) absenceDialog.value = absence
}

async function onAbsenceChanged(): Promise<void> {
  absenceDialog.value = undefined
  await load()
}

function openJob(job: Job): void {
  dialog.value = { job }
}

async function openJobById(id: number): Promise<void> {
  try {
    openJob(jobs.value.find((job) => job.id === id) ?? (await jobsApi.get(id)))
  } catch (e) {
    error.value = errorMessage(e)
  }
}

/** Neuer Auftrag: ohne Termin landet er in der To-do-Liste. Klick in den Kalender plant direkt ein. */
function createJob(defaults: DialogState['defaults'] = {}): void {
  if (!auth.isPlanner) return
  dialog.value = { job: null, defaults }
}

/** "… braucht Arbeit": zuerst ein To-do auswaehlen, sonst neuen Auftrag anlegen. */
const assigning = ref<Overview['requests'][number] | null>(null)

function assignRequest(request: Overview['requests'][number]): void {
  assigning.value = request
}

function createForRequest(): void {
  const request = assigning.value
  assigning.value = null
  if (!request) return
  dialog.value = {
    job: null,
    defaults: { startsAt: new Date(request.neededAt), assigneeId: request.user.id },
    requestId: request.id,
  }
}

/** "Braucht Arbeit" gelesen: ohne Zuteilung entfernen. */
async function dismissRequest(request: Overview['requests'][number]): Promise<void> {
  try {
    await requestsApi.dismiss(request.id)
    toast(`Anfrage von ${request.user.fullName} entfernt.`, 'success')
  } catch (e) {
    toast(errorMessage(e), 'error')
  }
  await load()
}

async function onAssigned(): Promise<void> {
  assigning.value = null
  await load()
}

/** Vom Server verschobene Auftraege sofort uebernehmen (load gleicht danach ab) und melden. */
function applyShifted(shifted: Job[] = []): void {
  if (!shifted.length) return
  const byId = new Map(shifted.map((job) => [job.id, job]))
  jobs.value = jobs.value.map((job) => byId.get(job.id) ?? job)
  toastShifted(shifted)
}

async function onSaved(job: Job): Promise<void> {
  const requestId = dialog.value?.requestId
  dialog.value = null
  jobs.value = jobs.value.map((item) => job.shifted?.find((s) => s.id === item.id) ?? item)
  if (requestId) await requestsApi.fulfil(requestId).catch(() => undefined)
  if (!job.scheduled && job.status !== 'erledigt') {
    if (isDesktop.value) setCollapsed(false)
    toast(`„${job.title}“ steht in der To-do-Liste – zum Einplanen in den Kalender ziehen.`, 'info')
  }
  await load()
}

async function closeAndReload(): Promise<void> {
  dialog.value = null
  planning.value = null
  await load()
}

// ---- Einplanen per Drag & Drop ------------------------------------------------

/**
 * Eine pausierte, schon begonnene Arbeit wird nur nach Rueckfrage verschoben
 * oder in der Laenge geaendert – eingeplant wird dann nur noch die Restzeit.
 */
async function confirmStartedChange(job: Job): Promise<boolean> {
  if (!job.started) return true
  const rest = job.remainingMinutes
    ? ` Eingeplant wird nur noch die Restzeit von ${formatDuration(job.remainingMinutes * 60)}.`
    : ''
  return confirmAction({
    title: 'Begonnene Arbeit ändern?',
    message: `An „${job.title}“ wurde schon ${formatDuration(job.actualSeconds)} gearbeitet.${rest}`,
    confirmLabel: 'Ändern',
  })
}

/**
 * Drag & Drop: aus der To-do-Liste einplanen, im Kalender verschieben oder
 * zurueck in die To-do-Liste ziehen. Abgeschlossene und gerade laufende
 * Arbeiten lassen sich nicht ziehen (isMovable), pausierte nur mit
 * Rueckfrage. Einplanen startet keine Zeiterfassung; Ausplanen loescht keine.
 */
async function moveJob(event: MoveEvent): Promise<void> {
  const { job } = event
  if (!auth.isPlanner || !isMovable(job)) return
  if (!(await confirmStartedChange(job))) return

  if (event.kind === 'unschedule') {
    jobs.value = jobs.value.filter((item) => item.id !== job.id)
    todos.value = [{ ...job, scheduled: false, startsAt: null, endsAt: null }, ...todos.value]
    try {
      await jobsApi.unschedule(job.id)
      toast(`„${job.title}“ ist wieder in der To-do-Liste.`, 'success')
    } catch (e) {
      toast(errorMessage(e), 'error')
    }
    await load()
    return
  }

  const { startsAt, assigneeId } = event
  const wasScheduled = job.scheduled
  // Die Dauer (Arbeitszeit) bleibt erhalten – Pausen und Feierabend werden uebersprungen.
  const endsAt = endAfterMove(job, startsAt)
  const changeAssignee = assigneeId !== (job.assignee?.id ?? null)
  const moved: Job = {
    ...job,
    scheduled: true,
    startsAt: startsAt.toISOString(),
    endsAt: endsAt.toISOString(),
    assignee: changeAssignee
      ? (workerRefs.value.find((w) => w.id === assigneeId) ?? null)
      : job.assignee,
  }

  // Sofort anzeigen, danach mit dem Server abgleichen.
  jobs.value = [...jobs.value.filter((item) => item.id !== job.id), moved]
  todos.value = todos.value.filter((item) => item.id !== job.id)

  try {
    const saved = await jobsApi.schedule(job.id, {
      startsAt: moved.startsAt!,
      endsAt: moved.endsAt,
      assigneeId,
      changeAssignee,
      confirmStartedChange: job.started,
    })
    applyShifted(saved.shifted)
    toastSaved(
      `„${job.title}“ ${wasScheduled ? 'verschoben' : 'eingeplant'}: ${formatDayTime(startsAt)} Uhr.`,
      saved.warnings,
    )
  } catch (e) {
    // Fehlgeschlagen: Anzeige wird unten mit dem Stand des Servers ueberschrieben.
    toast(`Nicht gespeichert: ${errorMessage(e)}`, 'error')
  }
  await load()
}

/**
 * Termin am oberen/unteren Rand verlaengert oder verkuerzt: sofort anzeigen,
 * speichern und mit dem Server abgleichen (bei Fehler zurueck zum alten Stand).
 */
async function resizeJob(event: ResizeEvent): Promise<void> {
  const { job, startsAt, endsAt } = event
  if (!auth.isPlanner || !isMovable(job)) return
  if (!(await confirmStartedChange(job))) {
    await load()
    return
  }

  jobs.value = jobs.value.map((item) =>
    item.id === job.id
      ? { ...item, startsAt: startsAt.toISOString(), endsAt: endsAt.toISOString() }
      : item,
  )

  try {
    const saved = await jobsApi.schedule(job.id, {
      startsAt: startsAt.toISOString(),
      endsAt: endsAt.toISOString(),
      confirmStartedChange: job.started,
    })
    applyShifted(saved.shifted)
    const duration = saved.workMinutes ? ` (${formatHours(saved.workMinutes)} Arbeitszeit)` : ''
    toastSaved(
      sameDay(startsAt, endsAt)
        ? `„${job.title}“: ${formatTime(startsAt)} – ${formatTime(endsAt)} Uhr${duration}.`
        : `„${job.title}“: ${formatDayTime(startsAt)} – ${formatDayTime(endsAt)} Uhr${duration}.`,
      saved.warnings,
    )
  } catch (e) {
    toast(`Nicht gespeichert: ${errorMessage(e)}`, 'error')
  }
  await load()
}

const showRightPanel = computed(() => isDesktop.value && mode.value !== 'monat' && auth.seesAll)

// ---- Tastenkuerzel ---------------------------------------------------------

const jobDialogRef = ref<{ canDelete: boolean; remove: () => Promise<void> } | null>(null)
const absenceDialogRef = ref<{ canDelete: boolean; remove: () => Promise<void> } | null>(null)

/**
 * Pfeiltasten blaettern Tag/Woche/Monat weiter, "t" springt auf heute, Entf
 * loescht die gerade geoeffnete Arbeit bzw. Abwesenheit (wie der Loeschen-
 * Button im Dialog, mit derselben Rueckfrage). Wirkt nicht, waehrend in
 * einem Feld getippt wird oder ein anderer Dialog offen ist.
 */
function onKeydown(event: KeyboardEvent): void {
  const target = event.target as HTMLElement | null
  const typing =
    !!target &&
    (['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName) || target.isContentEditable)

  if (event.key === 'Delete') {
    if (typing) return
    const open = jobDialogRef.value?.canDelete
      ? jobDialogRef.value
      : absenceDialogRef.value?.canDelete
        ? absenceDialogRef.value
        : null
    if (!open) return
    event.preventDefault()
    void open.remove()
    return
  }

  if (
    typing ||
    dialog.value ||
    assigning.value ||
    absenceDialog.value !== undefined ||
    planning.value
  )
    return

  if (event.key === 'ArrowLeft') {
    event.preventDefault()
    step(-1)
  } else if (event.key === 'ArrowRight') {
    event.preventDefault()
    step(1)
  } else if (event.key.toLowerCase() === 't') {
    event.preventDefault()
    show(mode.value, startOfDay(new Date()))
  }
}

onMounted(() => window.addEventListener('keydown', onKeydown))
onUnmounted(() => window.removeEventListener('keydown', onKeydown))
</script>

<template>
  <div class="planning">
    <DragGhost />
    <header class="toolbar">
      <button
        class="btn btn--outline toolbar__todo"
        :aria-expanded="showSidebar"
        aria-controls="todo-sidebar"
        @click="toggleTodo"
      >
        <AppIcon name="list" :size="16" />
        <span class="toolbar__todo-label">To-do</span>
        <span class="toolbar__badge">{{ todos.length }}</span>
      </button>
      <div class="toolbar__nav">
        <button class="btn btn--outline" @click="show(mode, startOfDay(new Date()))">Heute</button>
        <button
          class="btn btn--icon btn--ghost"
          aria-label="Zurück"
          data-tip="Zurück"
          @click="step(-1)"
        >
          <AppIcon name="chevron-left" />
        </button>
        <button
          class="btn btn--icon btn--ghost"
          aria-label="Weiter"
          data-tip="Weiter"
          @click="step(1)"
        >
          <AppIcon name="chevron-right" />
        </button>
        <h1 class="toolbar__title" aria-live="polite">{{ title }}</h1>
        <span v-if="loading" class="spinner" aria-label="Lädt" />
      </div>

      <div class="toolbar__right">
        <div class="segmented" role="group" aria-label="Ansicht">
          <button
            v-for="m in modes"
            :key="m.value"
            :aria-pressed="mode === m.value"
            @click="show(m.value, anchor)"
          >
            {{ m.label }}
          </button>
        </div>
        <label v-if="auth.seesAll && workerRefs.length" class="toolbar__select">
          <span class="toolbar__select-label">Kalender:</span>
          <select
            class="input"
            aria-label="Kalender"
            :value="selectedWorkerId ?? ''"
            @change="selectWorker(($event.target as HTMLSelectElement).value)"
          >
            <option value="">Alle Mitarbeiter</option>
            <option v-for="w in workerRefs" :key="w.id" :value="w.id">{{ w.fullName }}</option>
          </select>
        </label>
        <button
          class="btn btn--outline toolbar__done"
          :aria-pressed="hideDone"
          :data-tip="
            hideDone
              ? 'Abgeschlossene Aufträge wieder anzeigen'
              : 'Abgeschlossene Aufträge ausblenden'
          "
          @click="hideDone = !hideDone"
        >
          <AppIcon :name="hideDone ? 'eye-off' : 'eye'" :size="16" />
          <span class="toolbar__new-label">{{
            hideDone ? 'Abgeschlossene zeigen' : 'Abgeschlossene ausblenden'
          }}</span>
        </button>
        <label
          v-if="auth.isPlanner && parallel !== null"
          class="checkbox toolbar__parallel"
          title="Aus: Ein Mitarbeiter kann immer nur einen Auftrag gleichzeitig machen – später eingeplante Aufträge werden automatisch nach hinten verschoben."
        >
          <input
            type="checkbox"
            :checked="parallel"
            :disabled="parallelBusy"
            @change="setParallel(($event.target as HTMLInputElement).checked)"
          />
          Parallele Aufträge erlauben
        </label>
        <!-- Anlegen: immer rechts am Rand -->
        <div class="toolbar__actions">
          <button
            v-if="auth.canManageAbsences"
            class="btn btn--outline"
            data-tip="Urlaub oder persönlichen Termin eintragen"
            @click="absenceDialog = null"
          >
            <AppIcon name="calendar-off" :size="16" />
            <span class="toolbar__new-label">Abwesenheit</span>
          </button>
          <button v-if="auth.isPlanner" class="btn btn--primary" @click="createJob()">
            <AppIcon name="plus" :size="16" /> <span class="toolbar__new-label">Neuer Auftrag</span>
          </button>
        </div>
      </div>
    </header>

    <p v-if="error" class="form-error planning__error" role="alert">
      {{ error }} <button class="link" @click="load">Erneut laden</button>
    </p>

    <div v-if="conflictList.length" class="conflicts" role="status">
      <AppIcon name="layers" :size="16" />
      <span>
        <strong
          >{{ conflictList.length }} Konflikt{{ conflictList.length > 1 ? 'e' : '' }} – bitte
          prüfen:</strong
        >&nbsp;
        <template v-for="(item, i) in conflictList.slice(0, 3)" :key="i">
          <button class="link" @click="openJob(item.job)">{{ item.text }}</button
          ><template v-if="i < Math.min(conflictList.length, 3) - 1">; </template>
        </template>
        <template v-if="conflictList.length > 3"> …</template>
      </span>
    </div>

    <div
      class="planning__body"
      :class="{
        'planning__body--todo': isDesktop && !collapsed,
        'planning__body--rail': isDesktop && collapsed,
      }"
    >
      <!-- Desktop eingeklappt: schmale Leiste mit Zaehler -->
      <button
        v-if="isDesktop && collapsed"
        class="todo-rail"
        aria-label="To-do-Liste ausklappen"
        data-tip="To-do-Liste"
        @click="setCollapsed(false)"
      >
        <AppIcon name="chevron-right" :size="16" />
        <span class="todo-rail__count">{{ todos.length }}</span>
        <span class="todo-rail__label">To-do</span>
      </button>

      <!-- Tablet/Handy: Schublade ueber dem Kalender -->
      <div v-if="!isDesktop && drawerOpen" class="todo-backdrop" @click="drawerOpen = false" />
      <div
        v-show="showSidebar"
        id="todo-sidebar"
        class="planning__todo"
        :class="{ 'planning__todo--drawer': !isDesktop }"
      >
        <TodoSidebar
          :jobs="todos"
          :workers="auth.seesAll ? workerRefs : []"
          :can-plan="auth.isPlanner"
          :drop-hint="dropHint"
          @open="openJob"
          @plan="planning = $event"
          @move="moveJob"
          @create="createJob()"
          @collapse="isDesktop ? setCollapsed(true) : (drawerOpen = false)"
        />
        <details v-if="showRightPanel && overview" class="planning__more">
          <summary>{{ mode === 'tag' ? 'Kapazität & Anfragen' : 'Arbeiter & Auslastung' }}</summary>
          <DaySidebar
            v-if="mode === 'tag'"
            :overview="overview"
            :can-plan="auth.isPlanner"
            @assign="assignRequest"
            @dismiss="dismissRequest"
            @open-job="openJobById"
          />
          <WeekSidebar
            v-else
            v-model:visible="visibleWorkers"
            :week-start="range.from"
            :workers="workers"
            :jobs="jobs"
          />
        </details>
      </div>

      <section class="planning__calendar" aria-label="Kalender">
        <AgendaList
          v-if="isMobile"
          :from="range.from"
          :to="range.to"
          :jobs="shownJobs"
          :absences="shownAbsences"
          :conflicts="conflicts"
          :can-open-absence="auth.canManageAbsences"
          @open-absence="openAbsence"
          @open="openJob"
          @create="createJob({ startsAt: $event, assigneeId: null })"
        />
        <DayCalendar
          v-else-if="mode === 'tag'"
          :day="anchor"
          :workers="shownWorkers"
          :jobs="shownJobs"
          :absences="shownAbsences"
          :draggable="auth.isPlanner"
          :can-drag="isMovable"
          :conflicts="conflicts"
          :can-open-absence="auth.canManageAbsences"
          @open="openJob"
          @open-absence="openAbsence"
          @create="createJob"
          @move="moveJob"
          @resize="resizeJob"
        />
        <WeekCalendar
          v-else-if="mode === 'woche'"
          :week-start="range.from"
          :workers="workers"
          :visible="calendarVisible"
          :jobs="shownJobs"
          :absences="shownAbsences"
          :draggable="auth.isPlanner"
          :can-drag="isMovable"
          :conflicts="conflicts"
          :can-open-absence="auth.canManageAbsences"
          @open="openJob"
          @open-absence="openAbsence"
          @create="createJob"
          @move="moveJob"
          @resize="resizeJob"
        />
        <MonthCalendar
          v-else
          :month="anchor"
          :workers="workers"
          :jobs="shownJobs"
          :absences="shownAbsences"
          :conflicts="conflicts"
          :can-open-absence="auth.canManageAbsences"
          @open="openJob"
          @open-absence="openAbsence"
          @show-day="show('tag', $event)"
        />
      </section>
    </div>

    <AssignRequestDialog
      v-if="assigning"
      :request="assigning"
      @close="assigning = null"
      @assigned="onAssigned"
      @create-new="createForRequest"
    />
    <JobDialog
      v-if="dialog"
      ref="jobDialogRef"
      :job="dialog.job"
      :defaults="dialog.defaults"
      :workers="workerRefs"
      :availability="availability"
      @close="dialog = null"
      @saved="onSaved"
      @deleted="closeAndReload"
      @changed="load"
    />
    <AbsenceDialog
      v-if="absenceDialog !== undefined"
      ref="absenceDialogRef"
      :absence="absenceDialog"
      :workers="workerRefs"
      :defaults="{ day: mode === 'tag' ? anchor : undefined }"
      @close="absenceDialog = undefined"
      @saved="onAbsenceChanged"
      @deleted="onAbsenceChanged"
    />
    <ScheduleDialog
      v-if="planning"
      :job="planning"
      :workers="workerRefs"
      :date="mode === 'tag' ? anchor : undefined"
      @close="planning = null"
      @scheduled="closeAndReload"
    />
  </div>
</template>

<style scoped>
.planning {
  --todo-width: clamp(260px, 21vw, 320px);
  display: flex;
  flex-direction: column;
  height: 100dvh;
}

.toolbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px 16px;
  padding: 12px 20px;
  border-bottom: 1px solid var(--border);
  background: var(--surface);
}

.toolbar__todo {
  gap: 8px;
}

.toolbar__badge {
  min-width: 20px;
  padding: 1px 6px;
  border-radius: 10px;
  background: var(--primary-soft);
  color: var(--primary);
  font-size: 11px;
  font-weight: 700;
}

.toolbar__nav {
  display: flex;
  flex: 1 1 320px;
  align-items: center;
  gap: 4px;
  min-width: 0;
}

.toolbar__nav .btn--outline {
  margin-right: 6px;
}

.toolbar__title {
  margin: 0 10px 0 8px;
  overflow: hidden;
  font-size: 17px;
  font-weight: 600;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.toolbar__right {
  display: flex;
  flex-grow: 1; /* bricht als Ganzes um und fuellt dann die Zeile */
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
}

.toolbar__actions {
  display: flex;
  gap: 10px;
  margin-left: auto;
}

.toolbar__select {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 13px;
  color: var(--muted);
}

.toolbar__select .input {
  width: auto;
  min-width: 150px;
  padding-block: 6px;
}

.toolbar__parallel {
  font-size: 13px;
  white-space: nowrap;
}

.planning__error {
  margin: 12px 20px 0;
}

.conflicts {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 9px 20px;
  border-bottom: 1px solid var(--border);
  background: var(--danger-soft);
  color: var(--danger);
  font-size: 12px;
}

.conflicts .link {
  color: var(--danger);
  font-weight: 600;
}

/* ---- Layout: To-do links, Kalender rechts --------------------------------- */

.planning__body {
  position: relative;
  display: grid;
  flex: 1;
  grid-template-columns: minmax(0, 1fr);
  min-height: 0;
}

.planning__body--todo {
  grid-template-columns: var(--todo-width) minmax(0, 1fr);
}

.planning__body--rail {
  grid-template-columns: 44px minmax(0, 1fr);
}

.planning__todo {
  display: flex;
  flex-direction: column;
  min-height: 0;
  overflow: hidden;
  border-right: 1px solid var(--border);
  background: var(--sidebar);
}

.planning__todo > :first-child {
  flex: 1;
}

.planning__more {
  flex: none;
  max-height: 45%;
  overflow-y: auto;
  border-top: 1px solid var(--border);
}

.planning__more summary {
  position: sticky;
  z-index: 1;
  top: 0;
  padding: 12px 16px;
  background: var(--sidebar);
  color: var(--muted);
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
}

.planning__more summary:hover {
  color: var(--text);
}

.todo-rail {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 10px;
  padding: 14px 0;
  border: 0;
  border-right: 1px solid var(--border);
  background: var(--sidebar);
  color: var(--muted);
}

.todo-rail:hover {
  background: var(--surface-muted);
  color: var(--text);
}

.todo-rail__count {
  min-width: 22px;
  padding: 1px 6px;
  border-radius: 10px;
  background: var(--primary-soft);
  color: var(--primary);
  font-size: 11px;
  font-weight: 700;
}

.todo-rail__label {
  font-size: 12px;
  font-weight: 600;
  writing-mode: vertical-rl;
  transform: rotate(180deg);
}

.planning__calendar {
  min-width: 0;
  overflow: auto;
  background: var(--surface);
}

/* Tablet/Handy: To-do als Schublade ueber dem Kalender */
.planning__todo--drawer {
  position: fixed;
  z-index: 60;
  top: 0;
  bottom: 0;
  left: 0;
  width: min(360px, 88vw);
  border-right: 1px solid var(--border);
  box-shadow: var(--shadow-lg);
  animation: drawer-in 0.18s ease-out;
}

.todo-backdrop {
  position: fixed;
  z-index: 59;
  inset: 0;
  background: var(--overlay);
}

@keyframes drawer-in {
  from {
    transform: translateX(-24px);
    opacity: 0;
  }
}

@media (max-width: 899px) and (min-width: 700px) {
  .planning {
    height: auto;
    min-height: 100dvh;
  }

  .planning__calendar {
    max-height: calc(100dvh - 70px);
  }
}

@media (max-width: 699px) {
  .planning {
    height: auto;
  }

  .toolbar {
    position: sticky;
    z-index: 5;
    top: 56px;
    gap: 10px;
    padding: 10px 16px;
  }

  .toolbar__nav {
    flex-basis: 100%;
    order: -1;
  }

  .toolbar__title {
    font-size: 14px;
  }

  .toolbar__right {
    flex: 1;
  }

  .toolbar__right .segmented {
    flex: 1;
  }

  .toolbar__right .segmented button {
    flex: 1;
    min-width: 0;
  }

  .toolbar__select-label,
  .toolbar__new-label,
  .toolbar__todo-label {
    display: none;
  }

  .conflicts {
    padding: 9px 16px;
  }

  .planning__calendar {
    overflow: visible;
    background: none;
  }

  .planning__todo--drawer {
    top: auto;
    width: 100vw;
    height: 82dvh;
    border-right: 0;
    border-radius: 16px 16px 0 0;
    animation-name: sheet-in;
  }
}

@keyframes sheet-in {
  from {
    transform: translateY(24px);
    opacity: 0;
  }
}
</style>
