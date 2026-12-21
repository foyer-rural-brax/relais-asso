<script setup lang="ts">
import { OFFLINE_MESSAGE } from './api/client'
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
      {{ sync.online ? 'En ligne' : 'Hors ligne' }} · {{ sync.pending }} en attente<span v-if="sync.lastSync" class="last-sync"> · synchro {{ sync.lastSync }}</span>
    </span>
  </header>
  <template v-if="session.isAuthenticated">
    <p v-if="!sync.online" class="notice" role="status">{{ OFFLINE_MESSAGE }}</p>
    <p v-else-if="sync.expired" class="error" role="alert">
      Votre connexion a expiré : <RouterLink :to="{ name: 'login' }">reconnectez-vous</RouterLink>. Vos saisies sont conservées.
    </p>
    <p v-else-if="sync.error" class="error" role="alert">Synchronisation impossible : {{ sync.error }}</p>
  </template>
  <p v-if="sync.rejected" class="error" role="alert">{{ sync.rejected }} saisie(s) refusée(s) par le serveur : conservée(s) sur cet appareil, non enregistrée(s).</p>
  <main><RouterView /></main>
</template>

<style>
body { margin: 0; font-family: system-ui, sans-serif; color: #1c1c1c; }
.bar { display: flex; justify-content: space-between; padding: .75rem 1rem; background: #1f6f5c; color: #fff; }
.error { margin: 0; padding: .5rem 1rem; background: #fde8e8; color: #8a1c1c; font-size: .85rem; }
.notice { margin: 0; padding: .5rem 1rem; background: #fff4d6; color: #6b4e00; font-size: .85rem; }
.status { font-size: .85rem; opacity: .9; }
main { padding: 1rem; max-width: 70rem; margin: 0 auto; }
.bar { flex-wrap: wrap; gap: .25rem 1rem; }
/* Petit écran : la place va à la feuille d'appel. */
@media (max-width: 600px) {
  .bar { padding: .5rem .75rem; }
  .last-sync { display: none; }
  main { padding: .5rem .75rem; }
}
</style>
