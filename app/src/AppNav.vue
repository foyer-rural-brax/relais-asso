<script setup lang="ts">
import { useRoute } from 'vue-router'
import { useSession } from './stores/session'

const ITEMS = [
  { section: 'call', to: { name: 'activities' }, label: 'Accueil', icon: 'i-lucide-house' },
  { section: 'catalog', to: { name: 'catalog' }, label: 'Activités', icon: 'i-lucide-layout-grid' },
  { section: 'calendar', to: { name: 'calendar' }, label: 'Calendrier', icon: 'i-lucide-calendar-days' },
  { section: 'account', to: { name: 'account' }, label: 'Compte', icon: 'i-lucide-circle-user' },
]
const route = useRoute()
const session = useSession()
</script>

<template>
  <!-- Barre en bas sur téléphone, colonne à gauche à partir de 768 px. Masquée sur téléphone pendant l'appel. -->
  <nav aria-label="Menu principal"
    class="fixed inset-x-0 bottom-0 z-20 border-t border-default bg-default pb-[env(safe-area-inset-bottom)] md:sticky md:top-0 md:h-dvh md:w-24 md:shrink-0 md:border-t-0 md:border-r md:pb-0"
    :class="{ 'max-md:hidden': route.meta.focus }">
    <ul class="flex md:flex-col md:gap-1 md:p-2">
      <li v-for="item in ITEMS" :key="item.section" class="flex-1 md:flex-none">
        <RouterLink :to="item.to" :aria-current="route.meta.section === item.section ? 'page' : undefined"
          class="flex min-h-14 flex-col items-center justify-center gap-0.5 rounded-lg text-xs focus-visible:outline-2 focus-visible:outline-primary"
          :class="route.meta.section === item.section ? 'font-bold text-primary' : 'text-muted'">
          <!-- L'onglet actif se repère à sa pastille pleine, pas seulement à sa couleur. -->
          <span class="flex h-8 w-14 items-center justify-center rounded-full"
            :class="{ 'bg-primary text-inverted': route.meta.section === item.section }">
            <UIcon :name="item.icon" class="size-6" />
          </span>
          {{ item.section === 'catalog' && session.soleActivity ? 'Mon activité' : item.label }}
        </RouterLink>
      </li>
    </ul>
  </nav>
</template>
