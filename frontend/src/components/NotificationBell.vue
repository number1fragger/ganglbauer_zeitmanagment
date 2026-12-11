<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useNotifications } from '@/composables/useNotifications'
import { formatDateTimeShort } from '@/utils/time'
import AppIcon from './AppIcon.vue'
import CustomerTag from './CustomerTag.vue'

/**
 * Glocke mit Meldungen (neue Arbeit, Zeitueberschreitung). Beim Oeffnen
 * gelten alle als gelesen. placement: "side" = neben der Seitenleiste,
 * "down" = unter der oberen Leiste (Smartphone).
 */
const props = withDefaults(defineProps<{ placement?: 'side' | 'down'; label?: boolean }>(), {
  placement: 'side',
  label: false,
})

const notifications = useNotifications()
const { items, unread, permission } = notifications
const open = ref(false)
const button = ref<HTMLButtonElement | null>(null)
const position = ref<Record<string, string>>({})

onMounted(notifications.start)
onBeforeUnmount(notifications.stop)

/** Das Fenster liegt ueber allem (an <body>), ausgerichtet an der Glocke. */
function place(): void {
  const rect = button.value?.getBoundingClientRect()
  if (!rect) return
  position.value =
    props.placement === 'side'
      ? {
          left: `${rect.right + 8}px`,
          bottom: `${Math.max(8, window.innerHeight - rect.bottom)}px`,
        }
      : { right: '16px', top: `${rect.bottom + 6}px` }
}

function toggle(): void {
  open.value = !open.value
  if (!open.value) return
  place()
  void notifications.markRead()
}
</script>

<template>
  <div class="bell">
    <button
      ref="button"
      class="bell__button"
      :class="{ 'bell__button--label': label }"
      :aria-expanded="open"
      :aria-label="unread ? `Meldungen, ${unread} neu` : 'Meldungen'"
      @click="toggle"
    >
      <span class="bell__icon">
        <AppIcon name="bell" :size="18" />
        <span v-if="unread" class="bell__badge">{{ unread > 9 ? '9+' : unread }}</span>
      </span>
      <span v-if="label" class="bell__label">Meldungen</span>
    </button>

    <Teleport to="body">
      <div v-if="open" class="bell__backdrop" @click="open = false" />
      <div
        v-if="open"
        class="bell__panel"
        :style="position"
        role="dialog"
        aria-label="Meldungen"
        @click.stop
      >
        <header class="bell__head">
          <strong>Meldungen</strong>
          <button
            v-if="permission === 'default'"
            class="link"
            title="Auch Mitteilungen am Gerät anzeigen, wenn die Seite im Hintergrund ist"
            @click="notifications.askPermission()"
          >
            Am Gerät benachrichtigen
          </button>
          <button
            v-if="items.some((item) => item.readAt)"
            class="link bell__clear"
            @click="notifications.removeRead()"
          >
            Gelesene löschen
          </button>
        </header>
        <ul v-if="items.length" class="bell__list">
          <li
            v-for="item in items"
            :key="item.id"
            class="bell__item"
            :class="{ 'bell__item--new': !item.readAt }"
          >
            <AppIcon
              :name="item.type === 'zeitueberschreitung' ? 'timer' : 'briefcase'"
              :size="15"
              :style="{
                color:
                  item.type === 'zeitueberschreitung' ? 'var(--warning-ink)' : 'var(--primary)',
              }"
            />
            <span>
              <CustomerTag v-if="item.customer" :customer="item.customer" class="bell__customer" />
              {{ item.message }}
              <small class="muted">{{ formatDateTimeShort(new Date(item.createdAt)) }}</small>
            </span>
            <button
              class="bell__remove"
              aria-label="Meldung löschen"
              data-tip="Löschen"
              @click="notifications.remove(item.id)"
            >
              <AppIcon name="x" :size="14" />
            </button>
          </li>
        </ul>
        <p v-else class="muted bell__empty">Keine Meldungen.</p>
      </div>
    </Teleport>
  </div>
</template>

<style scoped>
.bell {
  position: relative;
}

.bell__button {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 8px;
  border: 0;
  border-radius: var(--radius);
  background: none;
  color: inherit;
  font: inherit;
  cursor: pointer;
}

.bell__button--label {
  width: 100%;
  padding: 9px 12px;
  color: var(--muted);
  font-weight: 600;
}

.bell__button:hover {
  background: var(--surface-hover);
}

.bell__icon {
  position: relative;
  display: inline-flex;
}

.bell__badge {
  position: absolute;
  top: -6px;
  right: -8px;
  min-width: 17px;
  padding: 0 4px;
  border-radius: 999px;
  background: var(--danger);
  color: #fff;
  font-size: 10.5px;
  font-weight: 700;
  line-height: 17px;
  text-align: center;
}

.bell__panel {
  position: fixed;
  z-index: 91;
  width: 330px;
  max-width: calc(100vw - 32px);
  max-height: min(440px, 70vh);
  overflow: auto;
  padding: 8px;
  border: 1px solid var(--border);
  border-radius: var(--radius-lg);
  background: var(--surface);
  box-shadow: var(--shadow-lg);
}

.bell__backdrop {
  position: fixed;
  z-index: 90;
  inset: 0;
}

.bell__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding: 4px 6px 8px;
  font-size: 13px;
}

.bell__list {
  display: flex;
  flex-direction: column;
  gap: 2px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.bell__item {
  display: flex;
  gap: 10px;
  padding: 8px;
  border-radius: var(--radius-sm);
  font-size: 13px;
  line-height: 1.4;
}

.bell__item > :first-child {
  flex: none;
  margin-top: 2px;
}

.bell__item > span {
  flex: 1;
  min-width: 0;
}

.bell__remove {
  flex: none;
  align-self: flex-start;
  display: grid;
  place-items: center;
  width: 24px;
  height: 24px;
  padding: 0;
  border: 0;
  border-radius: var(--radius-sm);
  background: none;
  color: var(--muted);
  cursor: pointer;
}

.bell__remove:hover {
  background: var(--surface-hover);
  color: var(--text);
}

.bell__clear {
  margin-left: auto;
}

.bell__item small {
  display: block;
}

.bell__customer {
  display: flex;
  width: fit-content;
  margin: 0 0 3px;
}

.bell__item--new {
  background: var(--primary-soft);
}

.bell__empty {
  padding: 8px 6px;
  font-size: 13px;
}

@media (max-width: 1099px) and (min-width: 700px) {
  .bell__label {
    display: none;
  }

  .bell__button--label {
    justify-content: center;
  }
}
</style>
