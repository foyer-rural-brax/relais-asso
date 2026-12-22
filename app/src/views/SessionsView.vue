<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'
import { localDate, occurrences } from '../call/call'
import { isClosed } from '../calendar'
import { db } from '../db/schema'
import { useLive } from '../useLive'

const activityId = useRoute().params.activityId as string
const today = localDate()
const weeks = ref(8)

const { data } = useLive(() => weeks.value, async (span) => {
  const activity = await db.activities.get(activityId)
  const slots = await db.slots.where('activityId').equals(activityId).toArray()
  const sessions = await db.sessions.where('slotId').anyOf(slots.map((s) => s.id)).toArray()
  const marks = await db.attendances.where('sessionId').anyOf(sessions.map((s) => s.id)).toArray()
  const calendar = await db.calendar.get('current')
  const closed = (slot: typeof slots[number], date: string) => isClosed(date, slot, activity, calendar)
  const items = occurrences(slots, sessions, today, span, closed).map(({ slot, date }) => {
    const session = sessions.find((s) => s.slotId === slot.id && s.date === date)
    const own = marks.filter((m) => m.sessionId === session?.id && m.present !== null)
    return {
      slot, date,
      present: own.filter((m) => m.present).length,
      absent: own.filter((m) => !m.present).length,
      state: session?.validatedAt ? 'done' as const : own.length ? 'started' as const : 'todo' as const,
    }
  })
  return { activity, items }
})

const STATES = {
  done: { label: 'Terminé', color: 'success' as const, icon: 'i-lucide-circle-check' },
  started: { label: 'En cours', color: 'warning' as const, icon: 'i-lucide-pencil' },
  todo: { label: 'À faire', color: 'neutral' as const, icon: 'i-lucide-circle-dashed' },
}
const longDate = (date: string) =>
  new Date(`${date}T12:00:00`).toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' })
const items = computed(() => data.value?.items ?? [])
</script>

<template>
  <UButton :to="{ name: 'activities' }" variant="link" color="neutral" icon="i-lucide-arrow-left" class="-ml-2">
    Mes activités
  </UButton>
  <p v-if="data && !data.activity">Activité introuvable.</p>
  <template v-else-if="data">
    <h1 class="text-xl font-bold sm:text-2xl">{{ data.activity?.name }}</h1>
    <p class="mb-3 text-sm text-muted">Les jours sans séance (vacances, jours fériés) ne sont pas listés.</p>
    <p v-if="items.length === 0">Aucune séance.</p>
    <ul class="grid gap-2">
      <li v-for="s in items" :key="`${s.slot.id}|${s.date}`">
        <RouterLink :to="{ name: 'call', params: { activityId, slotId: s.slot.id, date: s.date } }"
          class="flex min-h-16 items-center gap-3 rounded-xl border border-default bg-default px-3 py-2 active:scale-[.99] focus-visible:outline-2 focus-visible:outline-primary">
          <span class="min-w-0 flex-1">
            <strong class="block font-semibold first-letter:uppercase">
              {{ s.date === today ? "Aujourd'hui" : longDate(s.date) }}
            </strong>
            <span class="block truncate text-sm text-muted">
              {{ s.slot.startTime }} – {{ s.slot.endTime }}<template v-if="s.slot.label"> · {{ s.slot.label }}</template>
              <template v-if="s.state !== 'todo'"> · {{ s.present }} P, {{ s.absent }} A</template>
            </span>
          </span>
          <UBadge variant="subtle" :color="STATES[s.state].color" :icon="STATES[s.state].icon">{{ STATES[s.state].label }}</UBadge>
          <UIcon name="i-lucide-chevron-right" class="size-5 shrink-0 text-muted" />
        </RouterLink>
      </li>
    </ul>
    <UButton variant="ghost" color="neutral" class="mt-2 w-full justify-center" @click="weeks += 8">
      Séances plus anciennes
    </UButton>
  </template>
</template>
