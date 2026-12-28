<script setup lang="ts">
import { ref, watch } from 'vue'
import { api } from './api/client'
import type { Seasons } from './season'
import { useSync } from './stores/sync'

// Invitation à préparer la saison suivante : en ligne seulement, rien n'est gardé.
const sync = useSync()
const preparation = ref('')
watch(() => sync.online, async (online) => {
  const seasons = online ? await api<Seasons>('/season').catch(() => null) : null
  preparation.value = seasons?.canPrepare ? seasons.preparation?.label ?? '' : ''
}, { immediate: true })
</script>

<template>
  <RouterLink v-if="preparation" :to="{ name: 'preparation' }"
    class="mb-4 flex min-h-14 items-center gap-3 rounded-xl border border-primary/40 bg-primary/5 px-3 py-2 focus-visible:outline-2 focus-visible:outline-primary">
    <UIcon name="i-lucide-calendar-range" class="size-6 shrink-0 text-primary" />
    <span class="min-w-0 flex-1 font-semibold">Préparer la saison {{ preparation }}</span>
    <UIcon name="i-lucide-chevron-right" class="size-5 shrink-0 text-muted" />
  </RouterLink>
</template>
