<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { usersApi } from '@/api'
import { errorMessage } from '@/api/http'
import type { User, UserInput, WorkDays } from '@/api/types'
import { confirmAction } from '@/composables/useConfirm'
import { toast } from '@/composables/useToast'
import { roleOf, roles, worksInWorkshop } from '@/utils/domain'
import { describeWorkDays, workingHours } from '@/composables/useWorkingHours'
import AppIcon from './AppIcon.vue'
import BaseModal from './BaseModal.vue'

const props = defineProps<{ user?: User | null; isSelf?: boolean }>()
const emit = defineEmits<{ close: []; saved: []; deleted: [] }>()

const form = reactive({
  username: props.user?.username ?? '',
  firstName: props.user?.firstName ?? '',
  lastName: props.user?.lastName ?? '',
  role: props.user?.role ?? 'arbeiter',
  weeklyHours: props.user?.weeklyHours ?? 38.5,
  active: props.user?.active ?? true,
  password: '',
})

/**
 * Eigene Arbeitszeit (z. B. Teilzeit: Mo–Do bis 15:00, Freitag normal).
 * Vorbelegt mit der Arbeitszeit der Werkstatt; Mittagspause gilt fuer alle.
 * Nur an Arbeitstagen der Werkstatt und nur innerhalb ihrer Zeiten
 * (prueft das Backend genauso).
 */
const DAY_NAMES = ['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag']
const workshopDays = workingHours.value?.days ?? {}
const ownHours = ref(!!props.user?.workDays)
const week = reactive(
  DAY_NAMES.map((name, i) => {
    const key = String(i + 1)
    const own = props.user?.workDays ? props.user.workDays[key] : undefined
    const base = workshopDays[key]
    return {
      key,
      name,
      works: !!base && (own !== undefined ? own !== null : true),
      start: own?.start ?? base?.start ?? '07:30',
      end: own?.end ?? base?.end ?? '17:00',
      /** Normale Arbeitszeit des Tages – die eigene muss darin liegen. */
      min: base?.start ?? '',
      max: base?.end ?? '',
      // Nur Arbeitstage der Werkstatt (Mo–Fr).
      shown: !!base,
    }
  }),
)
const showsHours = computed(() => worksInWorkshop(form.role))

function workDays(): WorkDays | null {
  if (!showsHours.value || !ownHours.value) return null
  return Object.fromEntries(
    week.map((d) => [d.key, d.shown && d.works ? { start: d.start, end: d.end } : null]),
  )
}

/** Fehler in der eigenen Arbeitszeit – oder ''. */
const hoursError = computed(() => {
  if (!showsHours.value || !ownHours.value) return ''
  for (const day of week) {
    if (!day.shown || !day.works) continue
    if (!day.start || !day.end) return `${day.name}: bitte Beginn und Ende angeben.`
    if (day.end <= day.start) return `${day.name}: Das Ende muss nach dem Beginn liegen.`
    if (day.start < day.min || day.end > day.max)
      return `${day.name}: nur innerhalb der normalen Arbeitszeit (${day.min}–${day.max}) möglich.`
  }
  return ''
})
const hoursPreview = computed(() => {
  const days = workDays()
  return days ? describeWorkDays(days) || 'keine Arbeitstage' : ''
})

const error = ref('')
const busy = ref(false)

/** Das reine Anzeige-Konto braucht weder Namen noch Wochenstunden. */
const isViewer = computed(() => form.role === 'uebersicht')

/**
 * Endgueltig loeschen – mit Sicherheitsabfrage, die zeigt, was mit Auftraegen
 * und Historie passiert. Das Backend prueft die Berechtigung (nur Chef) erneut.
 */
async function remove(): Promise<void> {
  const user = props.user
  if (!user || props.isSelf) return
  error.value = ''
  try {
    const impact = await usersApi.deletionImpact(user.id)
    if (impact.running) {
      error.value = `${user.fullName} erfasst gerade Arbeitszeit. Bitte die Arbeit zuerst pausieren oder abschließen.`
      return
    }
    const details = [
      impact.openJobs
        ? `${impact.openJobs} offene(r) Auftrag/Aufträge bleiben erhalten und sind danach „Nicht zugeteilt“.`
        : null,
      impact.apprenticeJobs
        ? `Bei ${impact.apprenticeJobs} Auftrag/Aufträgen wird die Zuordnung als zweite Person entfernt.`
        : null,
      impact.timeEntries
        ? `${impact.timeEntries} erfasste Arbeitsabschnitte bleiben als Ist-Zeit-Nachweis mit dem Namen erhalten.`
        : null,
      impact.workRequests
        ? `${impact.workRequests} Arbeitsanfrage(n) bleiben für die Statistik erhalten (offene werden zurückgezogen).`
        : null,
      impact.absences ? `${impact.absences} Abwesenheit(en) werden gelöscht.` : null,
      'Die Anmeldung ist danach nicht mehr möglich. Das lässt sich nicht rückgängig machen.',
    ].filter((line): line is string => line !== null)

    const ok = await confirmAction({
      title: `${user.fullName} endgültig löschen?`,
      message: `Das Konto „${user.username}“ (${roleOf(user.role).label}) wird vollständig gelöscht – nicht nur deaktiviert.`,
      details,
      requireText: user.username,
      confirmLabel: 'Endgültig löschen',
      tone: 'danger',
    })
    if (!ok) return

    busy.value = true
    await usersApi.remove(user.id)
    toast(`${user.fullName} wurde gelöscht.`, 'success')
    emit('deleted')
  } catch (e) {
    error.value = errorMessage(e)
  } finally {
    busy.value = false
  }
}

async function save(): Promise<void> {
  if (hoursError.value) {
    error.value = hoursError.value
    return
  }
  const input: UserInput = {
    firstName: isViewer.value ? '' : form.firstName,
    lastName: isViewer.value ? '' : form.lastName,
    role: form.role,
    weeklyHours: Number(form.weeklyHours),
    active: form.active,
    workDays: workDays(),
    ...(form.password ? { password: form.password } : {}),
  }

  error.value = ''
  busy.value = true
  try {
    if (props.user) await usersApi.update(props.user.id, input)
    else await usersApi.create({ ...input, username: form.username })
    emit('saved')
  } catch (e) {
    error.value = errorMessage(e)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <BaseModal
    :title="user ? 'Benutzer bearbeiten' : 'Benutzer anlegen'"
    :subtitle="
      user ? `Angemeldet als ${user.username}` : 'Zugang für eine neue Person in der Werkstatt'
    "
    :width="480"
    @close="emit('close')"
  >
    <form class="user-form" @submit.prevent="save">
      <label v-if="!user" class="field">
        <span class="field__label">Benutzername (z. B. a.huber oder jürgen)</span>
        <input
          v-model="form.username"
          class="input"
          autocapitalize="none"
          spellcheck="false"
          required
        />
      </label>

      <div v-if="!isViewer" class="user-form__pair">
        <label class="field">
          <span class="field__label">Vorname</span>
          <input v-model="form.firstName" class="input" required />
        </label>
        <label class="field">
          <span class="field__label">Nachname</span>
          <input v-model="form.lastName" class="input" required />
        </label>
      </div>

      <div class="user-form__pair">
        <label class="field">
          <span class="field__label">Rolle</span>
          <select v-model="form.role" class="input" :disabled="isSelf">
            <option v-for="role in roles" :key="role.value" :value="role.value">
              {{ role.label }}
            </option>
          </select>
        </label>
        <label v-if="!isViewer" class="field">
          <span class="field__label">Wochenstunden</span>
          <input
            v-model.number="form.weeklyHours"
            class="input"
            type="number"
            min="1"
            max="60"
            step="0.5"
            required
          />
        </label>
      </div>

      <p class="field__hint user-form__role-hint">{{ roleOf(form.role).description }}</p>

      <fieldset v-if="showsHours" class="user-form__hours">
        <label class="user-form__active">
          <input v-model="ownHours" type="checkbox" />
          Andere Arbeitszeiten für diese Person (z. B. Teilzeit) – sonst gelten die normalen
        </label>
        <template v-if="ownHours">
          <div v-for="day in week.filter((d) => d.shown)" :key="day.key" class="user-form__day">
            <label class="user-form__day-name">
              <input v-model="day.works" type="checkbox" />
              {{ day.name }}
            </label>
            <template v-if="day.works">
              <input
                v-model="day.start"
                class="input"
                type="time"
                step="900"
                :min="day.min"
                :max="day.max"
                required
                :aria-label="`${day.name} Beginn`"
              />
              <span>bis</span>
              <input
                v-model="day.end"
                class="input"
                type="time"
                step="900"
                :min="day.min"
                :max="day.max"
                required
                :aria-label="`${day.name} Feierabend`"
              />
            </template>
            <span v-else class="field__hint">frei</span>
          </div>
          <p v-if="hoursError" class="form-error" role="alert">{{ hoursError }}</p>
          <p class="field__hint">
            {{ hoursPreview }} · nur innerhalb der normalen Arbeitszeit, die Mittagspause gilt wie
            für alle. Kalender, Planung und Zeiterfassung richten sich danach.
          </p>
        </template>
      </fieldset>

      <label class="field">
        <span class="field__label">{{
          user ? 'Neues Passwort (leer lassen = unverändert)' : 'Passwort (mindestens 8 Zeichen)'
        }}</span>
        <input
          v-model="form.password"
          class="input"
          type="password"
          autocomplete="new-password"
          minlength="8"
          :required="!user"
        />
      </label>

      <label v-if="user && !isSelf" class="user-form__active">
        <input v-model="form.active" type="checkbox" />
        Konto aktiv (deaktivierte Konten können sich nicht anmelden)
      </label>

      <p v-if="error" class="form-error" role="alert">{{ error }}</p>

      <footer class="user-form__actions">
        <button
          v-if="user && !isSelf"
          type="button"
          class="btn btn--ghost user-form__delete"
          :disabled="busy"
          @click="remove"
        >
          <AppIcon name="trash" :size="15" /> Endgültig löschen
        </button>
        <button type="button" class="btn btn--large" @click="emit('close')">Abbrechen</button>
        <button class="btn btn--primary btn--large" :disabled="busy">Speichern</button>
      </footer>
    </form>
  </BaseModal>
</template>

<style scoped>
.user-form {
  display: grid;
  gap: 16px;
}

/* Gleich breite Spalten – auch wenn ein Feld ausgeblendet ist. */
.user-form__pair {
  display: grid;
  grid-auto-columns: 1fr;
  grid-auto-flow: column;
  gap: 16px;
}

.user-form__hours {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  border: 0;
}

.user-form__day {
  display: grid;
  grid-template-columns: 130px minmax(0, 120px) auto minmax(0, 120px);
  align-items: center;
  gap: 8px;
}

.user-form__day-name {
  display: flex;
  align-items: center;
  gap: 8px;
}

.user-form__active {
  display: flex;
  align-items: center;
  gap: 10px;
  color: var(--muted);
  font-size: 12px;
}

.user-form__active input {
  width: 18px;
  height: 18px;
  margin: 0;
  accent-color: var(--primary);
}

.user-form__role-hint {
  margin-top: -6px;
}

.user-form__delete {
  margin-right: auto;
  color: var(--danger);
}

.user-form__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 12px;
  padding-top: 20px;
  border-top: 1px solid var(--border);
}
</style>
