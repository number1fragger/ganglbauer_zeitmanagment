<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { jobsApi, requestsApi } from '@/api'
import { errorMessage } from '@/api/http'
import type { Job, Overview } from '@/api/types'
import { toastSaved, toastShifted } from '@/composables/useToast'
import { describeFreeTime } from '@/composables/useWorkingHours'
import { plannedMinutesOf, priorityWeight } from '@/utils/domain'
import { describeMoment, formatDuration } from '@/utils/time'
import AppIcon from './AppIcon.vue'
import BaseModal from './BaseModal.vue'
import CustomerTag from './CustomerTag.vue'

/**
 * "… braucht Arbeit" zuteilen: einen Auftrag aus der To-do-Liste (ohne
 * Termin) zum gewuenschten Zeitpunkt fuer diese Person einplanen – oder
 * einen neuen Auftrag anlegen. Die Anfrage gilt danach als erledigt.
 */
const props = defineProps<{ request: Overview['requests'][number] }>()
const emit = defineEmits<{ close: []; assigned: [job: Job]; createNew: [] }>()

const todos = ref<Job[]>([])
const loading = ref(true)
const error = ref('')
const query = ref('')
const busyId = ref<number | null>(null)

const neededAt = computed(() => new Date(props.request.neededAt))
const subtitle = computed(() => {
  const free = props.request.freeUntil
    ? ` · ${describeFreeTime(neededAt.value, new Date(props.request.freeUntil), props.request.user.id)}`
    : ''
  return `braucht Arbeit ab ${describeMoment(neededAt.value)}${free}`
})

onMounted(async () => {
  try {
    const board = await jobsApi.board({ doneDays: 0 })
    todos.value = board
      .filter((job) => !job.scheduled && job.status !== 'erledigt' && !job.running)
      .sort((a, b) => priorityWeight(b.priority) - priorityWeight(a.priority))
  } catch (e) {
    error.value = errorMessage(e)
  } finally {
    loading.value = false
  }
})

const visible = computed(() => {
  const q = query.value.trim().toLowerCase()
  if (!q) return todos.value
  return todos.value.filter((job) =>
    [job.title, job.customer ?? '', job.assignee?.fullName ?? ''].some((text) =>
      text.toLowerCase().includes(q),
    ),
  )
})

function detail(job: Job): string {
  const planned = plannedMinutesOf(job)
  const parts = [planned ? `${formatDuration(planned * 60)} geplant` : 'ohne Dauer']
  if (job.assignee && job.assignee.id !== props.request.user.id)
    parts.push(`bisher ${job.assignee.shortName}`)
  return parts.join(' · ')
}

async function assign(job: Job): Promise<void> {
  if (busyId.value !== null) return
  busyId.value = job.id
  error.value = ''
  try {
    const saved = await jobsApi.schedule(job.id, {
      startsAt: neededAt.value.toISOString(),
      assigneeId: props.request.user.id,
      changeAssignee: true,
      confirmStartedChange: job.started,
    })
    await requestsApi.fulfil(props.request.id).catch(() => undefined)
    toastSaved(
      `„${saved.title}“ ${props.request.user.shortName} zugeteilt (${describeMoment(neededAt.value)}).`,
      saved.warnings,
    )
    toastShifted(saved.shifted)
    emit('assigned', saved)
  } catch (e) {
    error.value = errorMessage(e)
  } finally {
    busyId.value = null
  }
}
</script>

<template>
  <BaseModal
    :title="`Arbeit für ${request.user.fullName}`"
    :subtitle="subtitle"
    :width="520"
    @close="emit('close')"
  >
    <div class="assign">
      <input
        v-model="query"
        class="input"
        type="search"
        placeholder="To-do durchsuchen (Titel, Kunde, Person) …"
        aria-label="To-do durchsuchen"
      />

      <p v-if="loading" class="muted">Lädt …</p>
      <p v-else-if="!visible.length" class="muted assign__empty">
        {{ todos.length ? 'Keine Treffer.' : 'Keine offenen Aufträge ohne Termin.' }}
      </p>
      <ul v-else class="assign__list">
        <li v-for="job in visible" :key="job.id" class="assign__item">
          <span class="assign__main">
            <span class="assign__title">
              <CustomerTag v-if="job.customer" :customer="job.customer" />
              <strong>{{ job.title }}</strong>
            </span>
            <small class="muted">{{ detail(job) }}</small>
          </span>
          <button
            class="btn btn--primary btn--small"
            :disabled="busyId !== null"
            @click="assign(job)"
          >
            Zuteilen
          </button>
        </li>
      </ul>

      <p v-if="error" class="form-error" role="alert">{{ error }}</p>

      <footer class="assign__actions">
        <button type="button" class="btn btn--outline" @click="emit('createNew')">
          <AppIcon name="plus" :size="14" /> Neuen Auftrag anlegen
        </button>
        <button type="button" class="btn" @click="emit('close')">Abbrechen</button>
      </footer>
    </div>
  </BaseModal>
</template>

<style scoped>
.assign {
  display: grid;
  gap: 12px;
}

.assign__list {
  display: grid;
  gap: 8px;
  max-height: min(55vh, 420px);
  margin: 0;
  padding: 0;
  overflow-y: auto;
  list-style: none;
}

.assign__item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 10px 12px;
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
}

.assign__main {
  display: grid;
  gap: 3px;
  min-width: 0;
}

.assign__title {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
}

.assign__empty {
  padding: 12px 0;
}

.assign__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  gap: 10px;
  padding-top: 8px;
  border-top: 1px solid var(--border);
}
</style>
