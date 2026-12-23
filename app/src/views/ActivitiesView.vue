<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { localDate, missingCalls } from '../call/call'
import { isClosed } from '../calendar'
import { db } from '../db/schema'
import { api } from '../api/client'
import type { Seasons } from '../season'
import { useSession } from '../stores/session'
import { useSync } from '../stores/sync'
import { useLive } from '../useLive'

// Le même écran sert aux feuilles de présence (accueil) et à la consultation : seule la destination change.
// Le composant est réutilisé d'une route à l'autre : la valeur doit suivre la route.
const route = useRoute()
const catalog = computed(() => route.meta.section === 'catalog')
const session = useSession()
// Invitation à préparer la saison suivante : en ligne seulement, rien n'est gardé.
const sync = useSync()
const preparation = ref('')
watch(() => sync.online, async (online) => {
  const seasons = online && !catalog.value ? await api<Seasons>('/season').catch(() => null) : null
  preparation.value = seasons?.canPrepare ? seasons.preparation?.label ?? '' : ''
}, { immediate: true })
const today = new Date().toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })

const { data, error } = useLive(() => null, async () => {
  const [activities, slots, enrollments, sessions, calendar] = await Promise.all([db.activities.toArray(),
    db.slots.toArray(), db.enrollments.toArray(), db.sessions.toArray(), db.calendar.get('current')])
  return activities
    .map((a) => {
      const own = new Set(slots.filter((s) => s.activityId === a.id).map((s) => s.id))
      const people = new Set(enrollments.filter((e) => own.has(e.slotId) && e.leftAt === null).map((e) => e.personId))
      const missing = missingCalls(slots.filter((s) => own.has(s.id)), sessions, localDate(),
        (slot, date) => isClosed(date, slot, a, calendar)).length
      return { ...a, count: people.size, missing }
    })
    // Tri en mémoire : `name` n'est pas un index IndexedDB.
    .sort((a, b) => a.name.localeCompare(b.name, 'fr'))
})

// Mes activités : celles où j'ai un rôle. À l'accueil, celles dont je remplis la feuille de présence sont à part de celles que je
// suis comme correspondant. L'administrateur consulte les autres, sans pouvoir pointer.
const groups = computed(() => {
  const roles = session.me?.roles ?? []
  const all = (data.value ?? []).map((a) => ({
    ...a,
    mine: roles.some((r) => r.activityId === a.id),
    team: roles.some((r) => r.activityId === a.id && r.role !== 'correspondant'),
    canWrite: session.canWrite(a.id),
  }))
  const mine = all.filter((a) => a.mine)
  const followed = mine.filter((a) => !a.team)
  const empty = "Aucune activité ne vous est affectée pour l'instant."
  return [
    ...(catalog.value || !followed.length
      ? [{ title: catalog.value ? 'Mes activités' : 'Mes feuilles de présence', items: mine, empty }]
      : [
          ...(followed.length < mine.length ? [{ title: 'Mes feuilles de présence', items: mine.filter((a) => a.team), empty }] : []),
          { title: 'Activités suivies', items: followed, empty },
        ]),
    ...(session.me?.isAdmin ? [{ title: 'Autres activités', items: all.filter((a) => !a.mine), empty: 'Aucune autre activité.' }] : []),
  ]
})
</script>

<template>
  <h1 v-if="catalog" class="mb-4 text-2xl font-bold">Activités</h1>
  <div v-else class="mb-4">
    <h1 class="text-2xl font-bold">Bonjour {{ session.me?.firstName }}</h1>
    <p class="text-sm text-muted first-letter:uppercase">{{ today }}</p>
  </div>
  <RouterLink v-if="preparation && !catalog" :to="{ name: 'preparation' }"
    class="mb-4 flex min-h-14 items-center gap-3 rounded-xl border border-primary/40 bg-primary/5 px-3 py-2 focus-visible:outline-2 focus-visible:outline-primary">
    <UIcon name="i-lucide-calendar-range" class="size-6 shrink-0 text-primary" />
    <span class="min-w-0 flex-1 font-semibold">Préparer la saison {{ preparation }}</span>
    <UIcon name="i-lucide-chevron-right" class="size-5 shrink-0 text-muted" />
  </RouterLink>
  <UAlert v-if="error" color="error" variant="subtle" :description="`Lecture des activités impossible : ${error}`" />
  <template v-else-if="data">
    <section v-for="g in groups" :key="g.title" class="mb-6">
      <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-muted">{{ g.title }}</h2>
      <p v-if="g.items.length === 0" class="rounded-xl border border-dashed border-default p-4 text-muted">{{ g.empty }}</p>
      <ul v-else class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
        <li v-for="a in g.items" :key="a.id">
          <RouterLink :to="{ name: catalog ? 'activity' : 'sessions', params: { activityId: a.id } }"
            class="flex h-full min-h-20 items-center gap-3 rounded-xl border border-default bg-default px-3 py-3 transition hover:border-primary active:scale-[.99] focus-visible:outline-2 focus-visible:outline-primary">
            <UAvatar :alt="a.name" size="lg" />
            <span class="min-w-0 flex-1">
              <strong class="block truncate font-semibold">{{ a.name }}</strong>
              <span class="block text-sm text-muted">
                {{ a.count }} adhérent{{ a.count > 1 ? 's' : '' }}<template v-if="!catalog && !a.mine"> · consultation</template>
              </span>
              <span v-if="!catalog && a.missing" class="flex items-center gap-1 text-sm font-semibold text-error">
                <UIcon name="i-lucide-triangle-alert" class="size-4 shrink-0" />
                {{ a.missing }} feuille{{ a.missing > 1 ? 's' : '' }} de présence à remplir
              </span>
            </span>
            <UIcon name="i-lucide-chevron-right" class="size-5 shrink-0 text-muted" />
          </RouterLink>
        </li>
      </ul>
    </section>
  </template>
</template>
