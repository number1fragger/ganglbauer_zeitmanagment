<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { authApi, jobsApi, requestsApi } from '@/api'
import { errorMessage } from '@/api/http'
import type { Job, WorkerStatus, WorkRequest } from '@/api/types'
import AppIcon from '@/components/AppIcon.vue'
import JobDialog from '@/components/JobDialog.vue'
import LiveDuration from '@/components/LiveDuration.vue'
import RemainingTime from '@/components/RemainingTime.vue'
import PageHeader from '@/components/PageHeader.vue'
import TaskCard from '@/components/TaskCard.vue'
import { useJobActions } from '@/composables/useJobActions'
import { useNow } from '@/composables/useNow'
import { toast } from '@/composables/useToast'
import { useStoredToggle } from '@/composables/useStoredToggle'
import { useAuthStore } from '@/stores/auth'
import { describeFreeTime, workingHours } from '@/composables/useWorkingHours'
import { isDone, isRunningFor, plannedMinutesOf, priorityWeight, resumesFor } from '@/utils/domain'
import { windowsOn } from '@/utils/workTime'
import {
  addDays,
  describeMoment,
  formatDayMonth,
  formatRange,
  formatTime,
  fromDateKey,
  nextWorkday,
  relativeDay,
  startOfDay,
  toDateKey,
  weekdayName,
} from '@/utils/time'

/**
 * Arbeiter-Ansicht: eigene Arbeiten starten, pausieren, fortsetzen und
 * abschliessen, eigene Aufgabe anlegen und gleich anfangen, freie To-dos
 * nebenbei starten – plus "Ich brauche neue Arbeit" (F7/F8).
 */
const auth = useAuthStore()
const now = useNow(30_000)

const jobs = ref<Job[]>([])
const status = ref<WorkerStatus | null>(null)
const request = ref<WorkRequest | null>(null)
const error = ref('')
const loading = ref(true)
const busyKey = ref<string | null>(null)

async function load(): Promise<void> {
  try {
    ;[jobs.value, status.value, request.value] = await Promise.all([
      jobsApi.mine(),
      authApi.status(),
      requestsApi.mine(),
    ])
    error.value = ''
  } catch (e) {
    error.value = errorMessage(e)
  } finally {
    loading.value = false
  }
}

onMounted(load)

// Andere Geraete/Planung koennen etwas aendern – regelmaessig nachladen.
const refresh = window.setInterval(() => document.visibilityState === 'visible' && load(), 60_000)
onBeforeUnmount(() => window.clearInterval(refresh))

const actions = useJobActions(() => load())

// ---- Gruppen ---------------------------------------------------------------

const today = computed(() => startOfDay(now.value))
const tomorrow = computed(() => addDays(today.value, 1))

/** Arbeit, an der gerade die eigene Zeit laeuft (auch als zweite Person). */
const running = computed(() => jobs.value.find((job) => isRunningFor(job, auth.user)) ?? null)

/** In der Mittagspause gestoppt – laeuft nach der Pause von selbst weiter. */
const resuming = computed(() =>
  running.value ? null : (jobs.value.find((job) => resumesFor(job, auth.user)) ?? null),
)

const byImportance = (a: Job, b: Job) =>
  (a.startsAt ?? '9999').localeCompare(b.startsAt ?? '9999') ||
  priorityWeight(b.priority) - priorityWeight(a.priority)

/** Abgeschlossene ein-/ausblenden (im Browser gemerkt). */
const hideDone = useStoredToggle('werkstatt_hide_done')

const groups = computed(() => {
  const open = jobs.value.filter((job) => !isDone(job) && job.id !== running.value?.id)
  const isToday = (job: Job) =>
    !!job.startsAt &&
    new Date(job.startsAt) < tomorrow.value &&
    new Date(job.endsAt ?? job.startsAt) > today.value
  const overdue = (job: Job) => !!job.endsAt && new Date(job.endsAt) <= today.value

  return [
    {
      key: 'today',
      title: 'Heute im Kalender',
      hint: 'inkl. überfälliger und begonnener Arbeiten',
      jobs: open
        .filter(
          (job) => isToday(job) || overdue(job) || (job.status === 'in_arbeit' && !job.scheduled),
        )
        .sort(byImportance),
    },
    {
      key: 'unscheduled',
      title: 'Ohne Termin',
      hint: 'Aufgaben, die noch nicht eingeplant sind',
      jobs: open.filter((job) => !job.scheduled && job.status !== 'in_arbeit').sort(byImportance),
    },
    {
      key: 'later',
      title: 'Später im Kalender',
      hint: '',
      jobs: open
        .filter((job) => job.scheduled && !isToday(job) && !overdue(job))
        .sort(byImportance),
    },
    {
      key: 'done',
      title: 'Heute abgeschlossen',
      hint: '',
      jobs: jobs.value.filter(isDone),
    },
  ]
})

const todayLabel = computed(() =>
  now.value.toLocaleDateString('de-AT', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  }),
)

const finishText = computed(() =>
  status.value ? `Kalender frei ab ${describeMoment(new Date(status.value.availableFrom))}` : '',
)

// ---- Eigene Aufgabe: selbst anlegen und gleich anfangen ----------------------

const own = ref({ title: '', hours: '' })

async function startOwn(start: boolean): Promise<void> {
  const title = own.value.title.trim()
  if (!title) return
  const hours = Number(String(own.value.hours).replace(',', '.'))
  await act(
    'own',
    () =>
      jobsApi.createOwn({
        title,
        plannedMinutes: hours > 0 ? Math.round(hours * 60) : null,
        start,
      }),
    start
      ? `„${title}“ läuft – steht ab jetzt im Kalender.`
      : `„${title}“ angelegt – starten kannst du sie, sobald sie im Kalender steht.`,
  )
  own.value = { title: '', hours: '' }
}

// ---- Detail -----------------------------------------------------------------

const dialog = ref<Job | null>(null)

async function closeDialog(): Promise<void> {
  dialog.value = null
  await load()
}

// ---- "Ich brauche neue Arbeit" (F7/F8) --------------------------------------

interface Slot {
  key: string
  label: string
  detail: string
  at: Date
  locked: boolean
}

function slotLabel(at: Date): string {
  const day = relativeDay(at) ?? weekdayName(at)
  const part = at.getHours() < 12 ? 'früh' : 'Nachmittag'
  return `${day.charAt(0).toUpperCase()}${day.slice(1)} ${part}`
}

/**
 * Arbeitsbeginn, Beginn nach der Mittagspause und Arbeitsende eines Tages –
 * aus den zentralen Arbeitszeiten (GET /api/working-hours). Ohne Pause
 * (Freitag) gibt es keinen eigenen Nachmittag; arbeitsfreie Tage: null.
 */
function dayParts(day: Date): { morning: Date; afternoon: Date | null; end: Date } | null {
  const windows = workingHours.value ? windowsOn(workingHours.value, day) : []
  const first = windows[0]
  const last = windows[windows.length - 1]
  if (!first || !last) return null
  return { morning: first[0], afternoon: windows[1]?.[0] ?? null, end: last[1] }
}

function slotOf(at: Date): Slot {
  return {
    key: at.toISOString(),
    label: slotLabel(at),
    detail: `${formatDayMonth(at)} · ab ${formatTime(at)}`,
    at,
    locked: false,
  }
}

/** Drei waehlbare Zeitpunkte ab dem naechsten Werktag; heute ist zu kurzfristig. */
const slots = computed<Slot[]>(() => {
  const first = dayParts(nextWorkday(now.value))
  const second = dayParts(nextWorkday(nextWorkday(now.value)))
  const third = dayParts(nextWorkday(nextWorkday(nextWorkday(now.value))))
  const options = [
    first?.morning,
    first?.afternoon,
    second?.morning,
    second?.afternoon,
    third?.morning,
  ]
    .filter((date): date is Date => !!date)
    .slice(0, 3)
    .map(slotOf)

  const today = dayParts(startOfDay(now.value))
  if (today?.afternoon && now.value < today.end) {
    options.push({
      key: 'today',
      label: slotLabel(today.afternoon),
      detail: 'Zu kurzfristig',
      at: today.afternoon,
      locked: true,
    })
  }

  return options
})

// ---- Anderer Tag: z. B. naechsten Montag oder in drei Wochen ---------------

/** So weit voraus laesst sich Arbeit anfordern. */
const MAX_WEEKS_AHEAD = 12

const customDay = ref('')
const customPart = ref<'morning' | 'afternoon'>('morning')
const customMin = computed(() => toDateKey(nextWorkday(now.value)))
const customMax = computed(() => toDateKey(addDays(startOfDay(now.value), MAX_WEEKS_AHEAD * 7)))
const customParts = computed(() => {
  const day = fromDateKey(customDay.value)
  return day ? dayParts(day) : null
})

/** Gewaehlter Zeitpunkt – null, solange kein Werktag gewaehlt ist. */
const customAt = computed<Date | null>(() => {
  const parts = customParts.value
  if (!parts || customDay.value < customMin.value || customDay.value > customMax.value) return null
  return customPart.value === 'afternoon' && parts.afternoon ? parts.afternoon : parts.morning
})

const customHint = computed(() => {
  if (!customDay.value) return ''
  if (customDay.value < customMin.value) return 'Frühestens für den nächsten Werktag.'
  if (customDay.value > customMax.value) return `Höchstens ${MAX_WEEKS_AHEAD} Wochen im Voraus.`
  if (!customParts.value) return 'An diesem Tag wird nicht gearbeitet.'
  return customAt.value
    ? `${slotLabel(customAt.value)}, ${formatDayMonth(customAt.value)} ab ${formatTime(customAt.value)}`
    : ''
})

const requestCustom = () => customAt.value && requestWork(slotOf(customAt.value))

const isRequested = (slot: Slot) =>
  request.value !== null && new Date(request.value.neededAt).getTime() === slot.at.getTime()

async function act(key: string, action: () => Promise<unknown>, success: string): Promise<void> {
  if (busyKey.value) return
  busyKey.value = key
  try {
    await action()
    toast(success, 'success')
    await load()
  } catch (e) {
    toast(errorMessage(e), 'error')
  } finally {
    busyKey.value = null
  }
}

// ---- Frei bis: Arbeit fuer mehr Zeit, z. B. bis naechste Woche Mittwoch ------

const freeDay = ref('')

/** Feierabend des gewaehlten Tages – null ohne Angabe oder an arbeitsfreien Tagen. */
const freeUntil = computed<Date | null>(() => {
  const day = fromDateKey(freeDay.value)
  return day ? (dayParts(day)?.end ?? null) : null
})

const freeHint = computed(() => {
  if (!freeDay.value) return 'Optional – dann weiß die Planung, wie viel Arbeit du brauchst.'
  if (!freeUntil.value) return 'An diesem Tag wird nicht gearbeitet.'
  return `Gilt für die nächste Anfrage: ${describeFreeTime(slots.value[0]?.at ?? now.value, freeUntil.value)}.`
})

const requestWork = (slot: Slot) =>
  act(
    slot.key,
    () => requestsApi.create(slot.at, freeUntil.value),
    `Angefragt: ${slot.label}${freeUntil.value ? `, frei bis ${formatDayMonth(freeUntil.value)}` : ''}. Die Planung ist informiert.`,
  )

const withdraw = () =>
  request.value &&
  act('withdraw', () => requestsApi.withdraw(request.value!.id), 'Anfrage zurückgezogen.')
</script>

<template>
  <div class="my-work">
    <PageHeader title="Meine Arbeiten" :subtitle="todayLabel" />

    <div class="my-work__layout">
      <main class="my-work__main">
        <p v-if="error" class="form-error" role="alert">
          {{ error }} <button class="link" @click="load">Erneut laden</button>
        </p>

        <!-- Laufende Arbeit -->
        <section v-if="running" class="now card" aria-live="polite">
          <div class="now__label"><span class="now__pulse" aria-hidden="true" /> Läuft gerade</div>
          <button class="now__title" @click="dialog = running">{{ running.title }}</button>
          <p v-if="running.customer" class="muted">{{ running.customer }}</p>
          <div class="now__clock">
            <LiveDuration :job="running" clock />
            <small
              >Ist-Zeit gesamt<template v-if="running.workedDays > 1">
                · an {{ running.workedDays }} Tagen</template
              ><template v-if="plannedMinutesOf(running) !== null">
                · <RemainingTime :job="running" /></template
            ></small>
          </div>
          <div class="now__actions">
            <button
              class="btn btn--warning btn--large"
              :disabled="actions.busyId.value !== null"
              @click="actions.pause(running)"
            >
              <AppIcon name="pause" :size="16" /> Pausieren
            </button>
            <button
              class="btn btn--success btn--large"
              :disabled="actions.busyId.value !== null"
              @click="actions.complete(running)"
            >
              <AppIcon name="check" :size="16" /> Abschließen
            </button>
          </div>
        </section>
        <section v-else-if="resuming" class="idle idle--lunch" aria-live="polite">
          <AppIcon name="timer" :size="20" />
          <p>
            <strong
              >Mittagspause – „{{ resuming.title }}“ läuft um
              {{ formatTime(new Date(resuming.resumesAt!)) }} von selbst weiter.</strong
            >
            <span class="muted"
              >Wenn du danach nicht weitermachst, tippe auf „Pausiert lassen“.</span
            >
          </p>
          <button
            class="btn btn--outline btn--small"
            :disabled="actions.busyId.value !== null"
            @click="actions.keepPaused(resuming)"
          >
            <AppIcon name="pause" :size="12" /> Pausiert lassen
          </button>
        </section>
        <section v-else-if="!loading" class="idle">
          <AppIcon name="timer" :size="20" />
          <p>
            <strong>Gerade läuft keine Zeiterfassung.</strong>
            <span class="muted"
              >Starte eine Arbeit mit <AppIcon name="play" :size="11" />, dann wird die Zeit
              erfasst.</span
            >
          </p>
        </section>

        <form v-if="!loading" class="own card" @submit.prevent="startOwn(true)">
          <span class="field__label">Eigene Aufgabe anfangen</span>
          <div class="own__row">
            <input
              v-model="own.title"
              class="input"
              maxlength="150"
              placeholder="z. B. Werkstatt aufräumen, Ersatzteil holen …"
              aria-label="Titel der eigenen Aufgabe"
            />
            <input
              v-model="own.hours"
              class="input own__hours"
              inputmode="decimal"
              placeholder="Std."
              aria-label="Geplante Stunden (optional)"
            />
            <button
              class="btn btn--primary btn--small"
              :disabled="!own.title.trim() || busyKey !== null"
            >
              <AppIcon name="play" :size="12" /> Jetzt starten
            </button>
          </div>
          <small class="muted"
            >Die Zeit läuft sofort und die Aufgabe steht ab jetzt in deinem Kalender.
            <button
              type="button"
              class="link"
              :disabled="!own.title.trim() || busyKey !== null"
              @click="startOwn(false)"
            >
              Nur anlegen (die Planung trägt sie ein)
            </button></small
          >
        </form>

        <template v-if="loading">
          <div v-for="n in 3" :key="n" class="skeleton my-work__skeleton" />
        </template>

        <template v-for="group in groups" :key="group.key">
          <section v-if="group.jobs.length || group.key === 'today'" class="group">
            <header class="group__head">
              <h2 class="section-title">{{ group.title }}</h2>
              <span class="group__count">{{ group.jobs.length }}</span>
              <small v-if="group.hint" class="muted">{{ group.hint }}</small>
              <button
                v-if="group.key === 'done'"
                class="link group__toggle"
                :aria-expanded="!hideDone"
                @click="hideDone = !hideDone"
              >
                {{ hideDone ? 'Anzeigen' : 'Ausblenden' }}
              </button>
            </header>
            <div
              v-if="group.jobs.length && !(group.key === 'done' && hideDone)"
              class="group__list"
            >
              <TaskCard
                v-for="job in group.jobs"
                :key="job.id"
                :job="job"
                :user="auth.user"
                :busy="actions.busyId.value === job.id"
                @open="dialog = $event"
                @start="actions.start"
                @pause="actions.pause"
                @keep-paused="actions.keepPaused"
                @to-todo="actions.toTodo"
                @complete="actions.complete"
              />
            </div>
            <p v-else-if="!loading && group.key === 'today'" class="empty">
              Für heute ist dir keine Arbeit zugeteilt.
            </p>
          </section>
        </template>
      </main>

      <aside class="my-work__side">
        <section v-if="status" class="remaining card">
          <span class="remaining__label">Offene Arbeiten</span>
          <strong>{{ status.openJobs }}</strong>
          <span class="muted"
            >{{ status.unscheduledJobs }} davon ohne Termin · {{ finishText }}</span
          >
        </section>

        <section class="card request">
          <h2 class="section-title"><AppIcon name="hand" :size="16" /> Ich brauche neue Arbeit</h2>
          <p class="section-sub">Anfrage frühestens einen Tag im Voraus möglich</p>

          <label class="request__free">
            <span class="field__label"
              >Frei bis <small>(optional, z. B. nächste Woche Mittwoch)</small></span
            >
            <input
              v-model="freeDay"
              class="input"
              type="date"
              :min="customMin"
              :max="customMax"
              aria-label="Frei bis einschließlich"
            />
            <small class="muted">{{ freeHint }}</small>
          </label>

          <ul class="slots">
            <li
              v-for="slot in slots"
              :key="slot.key"
              class="slot"
              :class="{ 'slot--locked': slot.locked }"
            >
              <span>
                <strong>{{ slot.label }}</strong>
                <small>{{ slot.detail }}</small>
              </span>
              <span v-if="slot.locked" class="chip chip--plain">gesperrt</span>
              <span v-else-if="isRequested(slot)" class="chip" style="--chip: var(--success)">
                <AppIcon name="check" :size="11" /> angefragt
              </span>
              <button
                v-else
                class="btn btn--outline btn--small"
                :disabled="busyKey !== null"
                @click="requestWork(slot)"
              >
                Anfragen
              </button>
            </li>
          </ul>

          <form class="request__custom" @submit.prevent="requestCustom">
            <span class="field__label">Anderer Tag</span>
            <div class="request__custom-row">
              <input
                v-model="customDay"
                class="input"
                type="date"
                :min="customMin"
                :max="customMax"
                aria-label="Tag, ab dem Arbeit gebraucht wird"
              />
              <select v-model="customPart" class="input" aria-label="Tageszeit">
                <option value="morning">früh</option>
                <option
                  value="afternoon"
                  :disabled="customParts !== null && !customParts.afternoon"
                >
                  Nachmittag
                </option>
              </select>
              <button class="btn btn--outline btn--small" :disabled="!customAt || busyKey !== null">
                Anfragen
              </button>
            </div>
            <small v-if="customHint" class="muted">{{ customHint }}</small>
          </form>

          <p v-if="request" class="request__current">
            Angefragt: {{ describeMoment(new Date(request.neededAt))
            }}<template v-if="request.freeUntil"
              >,
              {{
                describeFreeTime(new Date(request.neededAt), new Date(request.freeUntil))
              }}</template
            >.
            <button class="link" :disabled="busyKey !== null" @click="withdraw">
              Zurückziehen
            </button>
          </p>
        </section>

        <p v-if="running?.startsAt && running.endsAt" class="my-work__hint muted">
          Termin der laufenden Arbeit:
          {{ formatRange(new Date(running.startsAt), new Date(running.endsAt)) }}
        </p>
      </aside>
    </div>

    <JobDialog v-if="dialog" :job="dialog" :workers="[]" @close="closeDialog" @changed="load" />
  </div>
</template>

<style scoped>
.my-work__layout {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 340px;
  align-items: start;
  gap: 24px;
  padding: 0 28px 32px;
}

.my-work__main,
.my-work__side {
  display: flex;
  flex-direction: column;
  gap: 20px;
  min-width: 0;
}

.my-work__side {
  position: sticky;
  top: 20px;
}

.my-work__skeleton {
  height: 96px;
}

.now {
  display: flex;
  flex-direction: column;
  gap: 6px;
  padding: 20px 22px;
  border-color: color-mix(in srgb, var(--primary) 40%, var(--border));
  background: linear-gradient(135deg, var(--primary-soft), var(--surface) 70%);
}

.now__label {
  display: flex;
  align-items: center;
  gap: 8px;
  color: var(--primary);
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.02em;
  text-transform: uppercase;
}

.now__pulse {
  width: 9px;
  height: 9px;
  border-radius: 50%;
  background: var(--primary);
  animation: pulse 1.6s ease-in-out infinite;
}

.now__title {
  padding: 0;
  border: 0;
  background: none;
  font-size: 20px;
  font-weight: 700;
  text-align: left;
}

.now__title:hover {
  color: var(--primary);
}

.now__clock {
  display: flex;
  align-items: baseline;
  flex-wrap: wrap;
  gap: 10px;
  margin-top: 6px;
  font-size: 40px;
  font-weight: 700;
  letter-spacing: -0.02em;
}

.now__clock small {
  color: var(--muted);
  font-size: 13px;
  font-weight: 500;
  letter-spacing: 0;
}

.now__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  margin-top: 10px;
}

.now__actions .btn {
  flex: 1 1 140px;
}

.idle {
  display: flex;
  align-items: center;
  gap: 14px;
  padding: 14px 18px;
  border: 1px dashed var(--border-strong);
  border-radius: var(--radius-lg);
  color: var(--muted);
}

.idle p {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.idle strong {
  color: var(--text);
}

.idle--lunch {
  border-style: solid;
  border-color: color-mix(in srgb, var(--primary) 35%, var(--border));
  background: var(--primary-soft);
}

.idle--lunch p {
  flex: 1;
}

.group__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin-bottom: 10px;
}

.group__toggle {
  margin-left: auto;
}

.group__count {
  padding: 1px 7px;
  border-radius: 10px;
  background: var(--surface-muted);
  color: var(--muted);
  font-size: 11px;
  font-weight: 600;
}

.group__list {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
  gap: 10px;
}

.remaining {
  display: flex;
  flex-direction: column;
  gap: 4px;
  padding: 16px 18px;
  font-size: 12px;
}

.remaining__label {
  color: var(--primary);
  font-weight: 600;
}

.remaining strong {
  font-size: 24px;
  font-weight: 700;
}

.request {
  padding: 16px 18px;
}

.request .section-title {
  display: flex;
  align-items: center;
  gap: 8px;
}

.own {
  display: grid;
  gap: 8px;
  padding: 14px 16px;
}

.own__row {
  display: grid;
  grid-template-columns: 1fr 70px auto;
  gap: 8px;
}

@media (max-width: 520px) {
  .own__row {
    grid-template-columns: 1fr 70px;
  }

  .own__row .btn {
    grid-column: 1 / -1;
  }
}

.request__free {
  display: grid;
  gap: 6px;
  margin-bottom: 14px;
}

.request__custom {
  display: grid;
  gap: 6px;
  margin-top: 14px;
  padding-top: 14px;
  border-top: 1px solid var(--border);
}

.request__custom-row {
  display: grid;
  grid-template-columns: 1fr auto auto;
  gap: 8px;
}

.slots {
  display: grid;
  gap: 8px;
  margin: 14px 0 0;
  padding: 0;
  list-style: none;
}

.slot {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  min-height: 52px;
  padding: 8px 10px 8px 14px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
}

.slot strong {
  display: block;
  font-size: 13px;
  font-weight: 600;
}

.slot small {
  display: block;
  margin-top: 2px;
  color: var(--muted);
  font-size: 11px;
}

.slot--locked {
  background: var(--surface-alt);
}

.slot--locked strong,
.slot--locked small {
  color: var(--faint);
}

.request__current {
  margin-top: 12px;
  color: var(--muted);
  font-size: 12px;
}

.my-work__hint {
  font-size: 12px;
}

@keyframes pulse {
  50% {
    opacity: 0.3;
  }
}

@media (max-width: 1099px) {
  .my-work__layout {
    grid-template-columns: 1fr;
  }

  .my-work__side {
    position: static;
  }
}

@media (max-width: 699px) {
  .my-work__layout {
    padding: 0 16px 24px;
  }

  .now__clock {
    font-size: 34px;
  }

  .slot .btn {
    height: 40px;
    padding: 0 14px;
  }
}
</style>
