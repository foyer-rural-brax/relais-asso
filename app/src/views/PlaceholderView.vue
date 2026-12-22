<script setup lang="ts">
import { useRoute } from 'vue-router'

// Écran d'attente : le titre, l'icône et la description viennent de la route.
const route = useRoute()
</script>

<template>
  <h1 class="mb-4 text-2xl font-bold">{{ route.meta.title }}</h1>
  <div class="flex flex-col items-center gap-3 rounded-xl border border-dashed border-default p-8 text-center">
    <UIcon :name="String(route.meta.icon)" class="size-10 text-muted" />
    <p class="font-semibold">Bientôt disponible</p>
    <p class="max-w-md text-sm text-muted">{{ route.meta.description }}</p>
  </div>
</template>
