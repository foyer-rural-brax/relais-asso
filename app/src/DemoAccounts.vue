<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { api } from './api/client'

/** Sur une instance de démonstration, les comptes fictifs disponibles ; ailleurs le serveur n'en donne aucun. */
const emit = defineEmits<{ pick: [email: string] }>()
const accounts = ref<{ email: string; description: string }[]>([])

onMounted(async () => {
  accounts.value = await api<typeof accounts.value>('/demo-accounts').catch(() => [])
})
</script>

<template>
  <UCard v-if="accounts.length" class="mt-4">
    <h2 class="font-bold">Comptes de démonstration</h2>
    <p class="text-sm text-muted">Données fictives. Touchez un compte pour reprendre son adresse ; le code de connexion vous est donné par la personne qui présente la démonstration.</p>
    <ul class="mt-2 divide-y divide-default">
      <li v-for="a in accounts" :key="a.email">
        <button type="button" class="block min-h-11 w-full py-2 text-left focus-visible:outline-2 focus-visible:outline-primary"
          @click="emit('pick', a.email)">
          <span class="block font-semibold break-all text-primary">{{ a.email }}</span>
          <span class="block text-sm text-muted">{{ a.description }}</span>
        </button>
      </li>
    </ul>
  </UCard>
</template>
