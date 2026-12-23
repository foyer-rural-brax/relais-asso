<script setup lang="ts">
import { OFFLINE_MESSAGE } from './api/client'
import AppNav from './AppNav.vue'
import { useSession } from './stores/session'
import { useSync } from './stores/sync'

const session = useSession()
const sync = useSync()
session.restore()
sync.start()
</script>

<template>
  <UApp>
    <div class="md:flex">
    <AppNav v-if="session.isAuthenticated && $route.meta.auth" />
    <div class="min-w-0 flex-1" :class="{ 'max-md:pb-20': session.isAuthenticated && $route.meta.auth && !$route.meta.focus }">
    <header class="sticky top-0 z-10 flex items-center justify-between gap-3 border-b border-default bg-default px-4 pt-[calc(.5rem+env(safe-area-inset-top))] pb-2">
      <!-- Retour et titre de l'écran (PageHead), à la place de la marque quand le haut de la page a défilé. -->
      <div id="page-bar" class="peer flex min-w-0 flex-1 items-center gap-1 empty:hidden" />
      <strong class="flex h-8 items-center gap-2 text-primary peer-[:not(:empty)]:hidden">
        <img src="/icon.svg" alt="" class="size-8">
        Relais Asso
      </strong>
      <UBadge v-if="session.isAuthenticated" variant="subtle" :color="sync.online ? 'success' : 'warning'"
        :icon="sync.online ? 'i-lucide-cloud-check' : 'i-lucide-cloud-off'">
        {{ sync.online ? 'En ligne' : 'Hors ligne' }}<template v-if="sync.pending"> · {{ sync.pending }} en attente</template>
      </UBadge>
    </header>
    <div v-if="session.isAuthenticated" class="mx-auto max-w-5xl px-3 pt-2 empty:hidden">
      <UAlert v-if="!sync.online" color="warning" variant="subtle" :description="OFFLINE_MESSAGE" />
      <UAlert v-else-if="sync.expired" color="error" variant="subtle" title="Votre connexion a expiré"
        description="Vos saisies sont conservées." :actions="[{ label: 'Se reconnecter', to: { name: 'login' } }]" />
      <UAlert v-else-if="sync.error" color="error" variant="subtle" title="Synchronisation impossible" :description="sync.error" />
      <UAlert v-if="sync.rejected" color="error" variant="subtle"
        :description="`${sync.rejected} saisie(s) refusée(s) par le serveur : conservée(s) sur cet appareil, non enregistrée(s).`" />
      <UAlert v-for="(line, i) in sync.conflicts" :key="`${i}-${line}`" color="warning" variant="subtle" :description="line"
        close @update:open="sync.conflicts.splice(i, 1)" />
    </div>
    <main class="mx-auto max-w-5xl px-3 py-3 sm:px-4"><RouterView v-slot="{ Component }"><component :is="Component" :key="$route.path" /></RouterView></main>
    </div>
    </div>
  </UApp>
</template>
