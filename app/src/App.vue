<script setup lang="ts">
import { useSession } from './stores/session'
import { useSync } from './stores/sync'

const session = useSession()
const sync = useSync()
session.restore()
sync.start()
</script>

<template>
  <header class="bar">
    <strong>Relais Asso</strong>
    <span v-if="session.isAuthenticated" class="status">
      {{ sync.online ? 'En ligne' : 'Hors ligne' }} · {{ sync.pending }} en attente
    </span>
  </header>
  <main><RouterView /></main>
</template>

<style>
body { margin: 0; font-family: system-ui, sans-serif; color: #1c1c1c; }
.bar { display: flex; justify-content: space-between; padding: .75rem 1rem; background: #1f6f5c; color: #fff; }
.status { font-size: .85rem; opacity: .9; }
main { padding: 1rem; max-width: 40rem; margin: 0 auto; }
</style>
