<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { jobsApi } from '@/api'
import { errorMessage } from '@/api/http'
import type { Job } from '@/api/types'
import AppIcon from '@/components/AppIcon.vue'
import CustomerTag from '@/components/CustomerTag.vue'
import PageHeader from '@/components/PageHeader.vue'
import { useJobActions } from '@/composables/useJobActions'
import { useAuthStore } from '@/stores/auth'
import { canWorkOn } from '@/utils/domain'
import { formatDateTimeShort, formatDuration } from '@/utils/time'

/**
 * Ausgeblendete abgeschlossene Auftraege – sie stehen nicht mehr in
 * Kalender, Aufgaben und "Meine Arbeiten" und lassen sich hier wieder
 * einblenden. Arbeiter sehen nur die eigenen.
 */
const auth = useAuthStore()
const jobs = ref<Job[]>([])
const loading = ref(true)
const error = ref('')
const query = ref('')

async function load(): Promise<void> {
  error.value = ''
  try {
    jobs.value = await jobsApi.hidden()
  } catch (e) {
    error.value = errorMessage(e)
  } finally {
    loading.value = false
  }
}
onMounted(load)

const actions = useJobActions(() => load())

const shown = computed(() => {
  const q = query.value.trim().toLowerCase()
  if (!q) return jobs.value
  return jobs.value.filter((job) =>
    [job.title, job.customer ?? '', job.assignee?.fullName ?? '', job.apprentice?.fullName ?? '']
      .join(' ')
      .toLowerCase()
      .includes(q),
  )
})

const people = (job: Job) =>
  [job.assignee?.fullName, job.apprentice?.fullName].filter(Boolean).join(' & ') ||
  'Nicht zugeteilt'
</script>

<template>
  <div class="hidden-jobs">
    <PageHeader
      title="Ausgeblendet"
      :subtitle="
        auth.seesAll
          ? 'Abgeschlossene Aufträge, die aus Kalender und Listen ausgeblendet sind'
          : 'Deine ausgeblendeten abgeschlossenen Aufträge'
      "
    >
      <template #actions>
        <input
          v-model="query"
          class="input hidden-jobs__search"
          type="search"
          placeholder="Suchen (Auftrag, Kunde, Person)"
          aria-label="Ausgeblendete Aufträge durchsuchen"
        />
      </template>
    </PageHeader>

    <main class="hidden-jobs__main">
      <p v-if="error" class="form-error" role="alert">{{ error }}</p>

      <template v-if="loading">
        <div v-for="n in 3" :key="n" class="skeleton hidden-jobs__skeleton" />
      </template>

      <p v-else-if="!jobs.length" class="empty">
        Keine ausgeblendeten Aufträge. Abgeschlossene Aufträge lassen sich über
        <AppIcon name="eye-off" :size="13" /> „Ausblenden“ hierher verschieben.
      </p>
      <p v-else-if="!shown.length" class="empty">Keine Treffer.</p>

      <ul v-else class="hidden-jobs__list">
        <li v-for="job in shown" :key="job.id" class="card hidden-jobs__item">
          <div class="hidden-jobs__info">
            <CustomerTag v-if="job.customer" :customer="job.customer" />
            <strong class="hidden-jobs__title">{{ job.title }}</strong>
            <small class="muted">
              {{ people(job) }}
              <template v-if="job.completedAt">
                · abgeschlossen {{ formatDateTimeShort(new Date(job.completedAt)) }}
              </template>
              · Ist-Zeit {{ formatDuration(job.actualSeconds) }}
            </small>
          </div>
          <button
            v-if="canWorkOn(job, auth.user)"
            type="button"
            class="btn btn--outline"
            :disabled="actions.busyId.value !== null"
            @click="actions.unhide(job)"
          >
            <AppIcon name="eye" :size="14" /> Wieder einblenden
          </button>
        </li>
      </ul>
    </main>
  </div>
</template>

<style scoped>
.hidden-jobs__main {
  display: grid;
  gap: 12px;
  padding: 0 28px 28px;
}

.hidden-jobs__search {
  width: 260px;
  max-width: 100%;
}

.hidden-jobs__list {
  display: grid;
  gap: 10px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.hidden-jobs__item {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 14px 16px;
}

.hidden-jobs__info {
  display: grid;
  gap: 4px;
  min-width: 0;
}

.hidden-jobs__title {
  overflow-wrap: anywhere;
}

.hidden-jobs__skeleton {
  height: 64px;
}

@media (max-width: 720px) {
  .hidden-jobs__main {
    padding: 0 14px 20px;
  }
}
</style>
