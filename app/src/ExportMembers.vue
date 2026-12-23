<script setup lang="ts">
import { ref } from 'vue'
import { localDate } from './call/call'
import { downloadMembers, fileName } from './export'
import { useSync } from './stores/sync'

const props = defineProps<{ activityId: string; name: string }>()
const sync = useSync()
const open = ref(false)
const busy = ref(false)
const error = ref('')

async function save() {
  busy.value = true
  error.value = ''
  try {
    await downloadMembers(props.activityId, fileName(props.name, localDate()))
    open.value = false
  } catch (e) {
    error.value = (e as Error).message
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <UButton variant="outline" icon="i-lucide-download" :disabled="!sync.online" @click="error = ''; open = true">
    Exporter la liste
  </UButton>
  <span v-if="!sync.online" class="text-xs text-muted">L’export demande une connexion.</span>
  <UModal v-model:open="open" title="Exporter la liste des inscrits"
    description="Un fichier CSV avec noms, e-mails et téléphones sera enregistré sur cet appareil.">
    <template #body>
      <p class="text-sm">Ces coordonnées sont personnelles : ne transmettez pas le fichier et supprimez-le après usage.</p>
      <UAlert v-if="error" color="error" variant="subtle" :description="error" class="mt-3" />
    </template>
    <template #footer>
      <UButton size="xl" block :loading="busy" @click="save">Télécharger</UButton>
    </template>
  </UModal>
</template>
