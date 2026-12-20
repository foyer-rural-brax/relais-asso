<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { db, type Activity } from '../db/schema'

const activities = ref<Activity[]>([])
onMounted(async () => { activities.value = await db.activities.orderBy('name').toArray() })
</script>

<template>
  <h1>Mes activités</h1>
  <p v-if="activities.length === 0">Aucune activité pour l'instant.</p>
  <ul>
    <li v-for="a in activities" :key="a.id">{{ a.name }} <small>{{ a.category }}</small></li>
  </ul>
</template>
