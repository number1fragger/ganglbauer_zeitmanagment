import { computed, ref, watch, type ComputedRef } from 'vue'
import type { Job } from '@/api/types'
import { useNow } from './useNow'

/**
 * Ist-Zeit einer Arbeit in Sekunden. Laeuft gerade ein Abschnitt, zaehlt sie
 * jede Sekunde weiter (Basis: Serverwert + Zeit seit dem Laden) – aber nur
 * bis runningUntil, wo die Zeit von selbst stoppt (z. B. 12:00 Mittagspause).
 */
export function useLiveSeconds(job: () => Job): ComputedRef<number> {
  const now = useNow(1000)
  const loadedAt = ref(Date.now())
  // Neue Serverdaten: ab hier weiterzaehlen, sonst wuerde doppelt gezaehlt.
  watch(
    () => [job().actualSeconds, job().running],
    () => (loadedAt.value = Date.now()),
  )

  return computed(() => {
    const { actualSeconds, running, runningUntil } = job()
    if (!running) return actualSeconds
    const until = runningUntil ? Math.min(now.value.getTime(), new Date(runningUntil).getTime()) : now.value.getTime()
    return actualSeconds + Math.max(0, Math.floor((until - loadedAt.value) / 1000))
  })
}
