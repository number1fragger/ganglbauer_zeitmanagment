<script setup lang="ts">
import type { Job } from '@/api/types'
import { useLiveSeconds } from '@/composables/useLiveSeconds'
import { formatClock, formatDuration } from '@/utils/time'

/** Ist-Zeit einer Arbeit; tickt jede Sekunde weiter, solange sie laeuft. */
const props = defineProps<{ job: Job; clock?: boolean }>()

const seconds = useLiveSeconds(() => props.job)
</script>

<template>
  <span class="tabular">{{ clock ? formatClock(seconds) : formatDuration(seconds) }}</span>
</template>
