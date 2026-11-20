<script setup lang="ts">
import { computed } from 'vue'
import type { Job } from '@/api/types'
import { useLiveSeconds } from '@/composables/useLiveSeconds'
import { remainingMinutesOf } from '@/utils/domain'
import { formatRemaining } from '@/utils/time'

/**
 * Restzeit = geplant minus gearbeitet. Waehrend der Arbeit zaehlt sie mit
 * jeder vollen Minute herunter, danach "… über Plan". Nichts ohne Planung
 * und bei erledigten Auftraegen.
 */
const props = defineProps<{ job: Job }>()

const seconds = useLiveSeconds(() => props.job)
const minutes = computed(() => remainingMinutesOf(props.job, seconds.value))
</script>

<template>
  <span
    v-if="minutes !== null"
    class="remaining tabular"
    :class="{ 'remaining--over': minutes < 0 }"
    :title="minutes < 0 ? 'Geplante Zeit überschritten' : 'Geplante Zeit minus bereits gearbeitete Zeit'"
    >{{ formatRemaining(minutes) }}</span
  >
</template>

<style scoped>
.remaining--over {
  color: var(--danger);
  font-weight: 600;
}
</style>
