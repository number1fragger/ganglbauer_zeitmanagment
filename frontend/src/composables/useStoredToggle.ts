import { ref, watch, type Ref } from 'vue'

/** Ein-/Aus-Schalter, der sich im Browser merkt (z. B. "Abgeschlossene ausblenden"). */
export function useStoredToggle(key: string, initial = false): Ref<boolean> {
  let stored: string | null = null
  try {
    stored = localStorage.getItem(key)
  } catch {
    /* kein Speicher – nur fuer diese Sitzung */
  }
  const value = ref(stored === null ? initial : stored === '1')
  watch(value, (next) => {
    try {
      localStorage.setItem(key, next ? '1' : '0')
    } catch {
      /* nur fuer diese Sitzung */
    }
  })
  return value
}
