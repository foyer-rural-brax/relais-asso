<script setup lang="ts">
import { ref, onMounted, onUnmounted } from 'vue'
import { liveQuery } from 'dexie'
import { db, type Activity } from '../db/schema'

// liveQuery : la liste se met à jour toute seule quand la synchro écrit dans IndexedDB.
const activities = ref<Activity[]>([])
const error = ref('')
let sub: { unsubscribe(): void } | undefined
onMounted(() => {
  // Tri en mémoire : `name` n'est pas un index IndexedDB (orderBy('name') lèverait une SchemaError).
  sub = liveQuery(async () => (await db.activities.toArray()).sort((a, b) => a.name.localeCompare(b.name, 'fr'))).subscribe({
    next: (rows) => { activities.value = rows },
    error: (e: unknown) => { error.value = e instanceof Error ? e.message : String(e) },
  })
})
onUnmounted(() => sub?.unsubscribe())
</script>

<template>
  <h1>Mes activités</h1>
  <p v-if="error" role="alert">Lecture des activités impossible : {{ error }}</p>
  <p v-else-if="activities.length === 0">Aucune activité pour l'instant.</p>
  <ul>
    <li v-for="a in activities" :key="a.id">{{ a.name }} <small>{{ a.category }}</small></li>
  </ul>
</template>
