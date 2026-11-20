import { computed, ref, watch, type ComputedRef } from 'vue'
import type { Job } from '@/api/types'
import { useNow } from './useNow'

/**
 * Ist-Zeit einer Arbeit in Sekunden. Laeuft gerade ein Abschnitt, zaehlt sie
 * jede Sekunde weiter (Basis: Serverwert + Zeit seit dem Laden).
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
    const { actualSeconds, running } = job()
    if (!running) return actualSeconds
    return actualSeconds + Math.max(0, Math.floor((now.value.getTime() - loadedAt.value) / 1000))
  })
}
