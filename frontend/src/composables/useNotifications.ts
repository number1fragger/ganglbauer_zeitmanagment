import { computed, ref } from 'vue'
import { notificationsApi } from '@/api'
import type { AppNotification } from '@/api/types'
import { toast } from '@/composables/useToast'

/**
 * Meldungen (neue Arbeit, Zeitueberschreitung) – eine gemeinsame Abfrage alle
 * 30 Sekunden, egal wie viele Glocken (Seitenleiste, obere Leiste) angezeigt
 * werden. Neue Meldungen erscheinen als Hinweis und – falls erlaubt – als
 * Mitteilung am Geraet.
 */
const POLL_MS = 30_000

const items = ref<AppNotification[]>([])
const unread = computed(() => items.value.filter((item) => !item.readAt).length)
const permission = ref<NotificationPermission | 'unsupported'>(
  typeof Notification === 'undefined' ? 'unsupported' : Notification.permission,
)

let users = 0
let timer: number | undefined
let known: Set<number> | null = null

async function load(): Promise<void> {
  try {
    const latest = await notificationsApi.list()
    const fresh = known ? latest.filter((item) => !item.readAt && !known!.has(item.id)) : []
    known = new Set(latest.map((item) => item.id))
    items.value = latest
    fresh.reverse().forEach(announce)
  } catch {
    // Netzwerkfehler: beim naechsten Mal wieder versuchen.
  }
}

function announce(item: AppNotification): void {
  toast(item.message, item.type === 'zeitueberschreitung' ? 'warning' : 'info', undefined, 8000)
  if (permission.value === 'granted' && document.visibilityState !== 'visible') {
    new Notification('Ganglbauer Werkstatt', { body: item.message, tag: `meldung-${item.id}` })
  }
}

export function useNotifications() {
  return {
    items,
    unread,
    permission,
    /** Beim Einblenden einer Glocke: Abfrage starten (nur einmal fuer alle). */
    start(): void {
      if (users++ > 0) return
      void load()
      timer = window.setInterval(() => document.visibilityState === 'visible' && load(), POLL_MS)
    },
    stop(): void {
      if (--users > 0) return
      window.clearInterval(timer)
      known = null
      items.value = []
    },
    async markRead(): Promise<void> {
      if (!unread.value) return
      const now = new Date().toISOString()
      items.value = items.value.map((item) => ({ ...item, readAt: item.readAt ?? now }))
      await notificationsApi.markRead().catch(() => undefined)
    },
    /** Eine Meldung loeschen. */
    async remove(id: number): Promise<void> {
      items.value = items.value.filter((item) => item.id !== id)
      await notificationsApi.remove(id).catch(() => undefined)
    },
    /** Alle gelesenen Meldungen loeschen. */
    async removeRead(): Promise<void> {
      items.value = items.value.filter((item) => !item.readAt)
      await notificationsApi.removeRead().catch(() => undefined)
    },
    async askPermission(): Promise<void> {
      if (permission.value === 'unsupported') return
      permission.value = await Notification.requestPermission()
    },
  }
}
