<script lang="ts">
import { ref } from 'vue'

// Une seule tuile ouverte à la fois dans toute l'application.
const openTile = ref('')
</script>

<script setup lang="ts">
import { computed, onUnmounted, useId } from 'vue'
import type { Contact, FamilyContact } from './db/schema'

/**
 * Tuile d'une personne. La glisser vers la gauche découvre « Appeler » et « Écrire » ; un toucher, un clic ou la
 * touche Entrée font de même, pour la souris et le clavier.
 */
const props = defineProps<{ person: Contact & { firstName: string; lastName: string; contact?: FamilyContact | null } }>()

const id = useId()
const name = computed(() => `${props.person.firstName} ${props.person.lastName}`)
// Ses propres coordonnées d'abord, à défaut celles du proche qui l'a inscrite.
const phone = computed(() => props.person.phone || props.person.contact?.phone)
const email = computed(() => props.person.email || props.person.contact?.email)
const via = computed(() => {
  const c = props.person.contact
  return c && ((!props.person.phone && c.phone) || (!props.person.email && c.email)) ? `${c.firstName} ${c.lastName}` : ''
})
const actions = computed(() => [
  ...(phone.value ? [{ href: `tel:${phone.value.replace(/[^+\d]/g, '')}`, icon: 'i-lucide-phone', label: 'Appeler' }] : []),
  ...(email.value ? [{ href: `mailto:${email.value}`, icon: 'i-lucide-mail', label: 'Écrire' }] : []),
])
const width = computed(() => actions.value.length * 72)
const open = computed(() => openTile.value === id)

const drag = ref<number>()
let start: { x: number; y: number; from: number } | undefined
let moved = false
const offset = computed(() => drag.value ?? (open.value ? width.value : 0))

function down(e: PointerEvent) {
  moved = false
  start = { x: e.clientX, y: e.clientY, from: offset.value }
}
function move(e: PointerEvent) {
  if (!start || !actions.value.length) return
  const dx = e.clientX - start.x
  if (drag.value === undefined) {
    // Le défilement vertical garde la priorité.
    if (Math.abs(dx) < 8 || Math.abs(dx) < Math.abs(e.clientY - start.y)) return
    ;(e.currentTarget as HTMLElement).setPointerCapture(e.pointerId)
    moved = true
  }
  drag.value = Math.min(width.value, Math.max(0, start.from - dx))
}
function up() {
  if (drag.value !== undefined) openTile.value = drag.value > width.value / 2 ? id : ''
  drag.value = undefined
  start = undefined
}
function toggle() {
  if (!moved && actions.value.length) openTile.value = open.value ? '' : id
  moved = false
}
onUnmounted(() => { if (open.value) openTile.value = '' })
</script>

<template>
  <div class="relative overflow-hidden rounded-xl border border-default" @keydown.esc="openTile = ''">
    <div class="absolute inset-y-0 right-0 flex" :inert="!open" :class="{ invisible: !offset }">
      <a v-for="a in actions" :key="a.label" :href="a.href" :aria-label="`${a.label} : ${name}`"
        class="flex w-18 flex-col items-center justify-center gap-0.5 bg-primary text-xs text-inverted focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-white"
        @click="openTile = ''">
        <UIcon :name="a.icon" class="size-5" />{{ a.label }}
      </a>
    </div>
    <button type="button" :aria-expanded="actions.length ? open : undefined"
      class="relative flex min-h-14 touch-pan-y select-none items-center gap-3 bg-default px-3 py-2 text-left focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary"
      :class="{ 'transition-[width]': drag === undefined }" :style="{ width: `calc(100% - ${offset}px)` }"
      @pointerdown="down" @pointermove="move" @pointerup="up" @pointercancel="up" @click="toggle">
      <UAvatar :alt="name" :class="{ hidden: open }" />
      <span class="min-w-0 flex-1">
        <span class="block truncate">{{ person.firstName }} <strong class="font-semibold">{{ person.lastName }}</strong></span>
        <span v-if="!actions.length" class="block text-sm text-muted">Pas de coordonnées</span>
        <span v-else-if="via" class="block truncate text-sm text-muted">Contact : {{ via }}</span>
      </span>
      <UIcon v-if="actions.length" name="i-lucide-chevrons-left" class="size-4 shrink-0 text-muted" />
    </button>
  </div>
</template>
