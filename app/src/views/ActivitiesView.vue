<script setup lang="ts">
import { computed } from 'vue'
import { db } from '../db/schema'
import { useSession } from '../stores/session'
import { useLive } from '../useLive'

const session = useSession()
const today = new Date().toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })

const { data, error } = useLive(() => null, async () => {
  const [activities, slots, enrollments] = await Promise.all(
    [db.activities.toArray(), db.slots.toArray(), db.enrollments.toArray()])
  return activities
    .map((a) => {
      const own = new Set(slots.filter((s) => s.activityId === a.id).map((s) => s.id))
      const people = new Set(enrollments.filter((e) => own.has(e.slotId) && e.leftAt === null).map((e) => e.personId))
      return { ...a, count: people.size }
    })
    // Tri en mémoire : `name` n'est pas un index IndexedDB.
    .sort((a, b) => a.name.localeCompare(b.name, 'fr'))
})

// Mes activités : celles où j'ai un rôle. L'administrateur consulte les autres, sans pouvoir pointer.
const groups = computed(() => {
  const roles = session.me?.roles ?? []
  const all = (data.value ?? []).map((a) => ({
    ...a,
    mine: roles.some((r) => r.activityId === a.id),
    canWrite: session.canWrite(a.id),
  }))
  return [
    { title: 'Mes activités', items: all.filter((a) => a.mine), empty: "Aucune activité ne vous est affectée pour l'instant." },
    ...(session.me?.isAdmin ? [{ title: 'Autres activités', items: all.filter((a) => !a.mine), empty: 'Aucune autre activité.' }] : []),
  ]
})
</script>

<template>
  <p class="hello">Bonjour {{ session.me?.firstName }}<span>{{ today }}</span></p>
  <p v-if="error" class="error" role="alert">Lecture des activités impossible : {{ error }}</p>
  <template v-else-if="data">
    <section v-for="g in groups" :key="g.title">
      <h1>{{ g.title }}</h1>
      <p v-if="g.items.length === 0">{{ g.empty }}</p>
      <ul class="cards">
        <li v-for="a in g.items" :key="a.id">
          <RouterLink class="card" :to="{ name: 'call', params: { activityId: a.id } }">
            <strong>{{ a.name }}</strong>
            <span>{{ a.count }} adhérent{{ a.count > 1 ? 's' : '' }}</span>
            <span class="action">{{ a.canWrite ? "Faire l'appel" : 'Consulter' }}</span>
          </RouterLink>
        </li>
      </ul>
    </section>
  </template>
</template>

<style scoped>
.hello { display: flex; flex-wrap: wrap; gap: .25rem 1rem; justify-content: space-between; margin: 0; }
.cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(17rem, 100%), 1fr)); gap: .75rem; padding: 0; list-style: none; }
.card { display: grid; gap: .25rem; height: 100%; box-sizing: border-box; padding: 1rem; border: 1px solid #d5d5d5; border-radius: .5rem; color: inherit; text-decoration: none; }
.card:hover { border-color: #1f6f5c; }
.action { color: #1f6f5c; font-weight: 600; }
</style>
