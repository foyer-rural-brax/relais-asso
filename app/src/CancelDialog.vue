<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { cancelSession } from './call/call'

/** Déclaration d'une annulation : la séance (au choix s'il y en a plusieurs) et un motif facultatif. */
const props = defineProps<{ options: { slotId: string; date: string; label: string }[] }>()

const open = ref(false)
const choice = ref('')
const reason = ref('')
const toMakeUp = ref(false)
const error = ref('')
const items = computed(() => props.options.map((o) => ({ value: `${o.slotId}|${o.date}`, label: o.label })))

watch(open, (value) => {
  if (!value) return
  choice.value = items.value[0]?.value ?? ''
  reason.value = ''
  toMakeUp.value = false
  error.value = ''
})

async function save() {
  const [slotId, date] = choice.value.split('|')
  try {
    await cancelSession(slotId!, date!, reason.value, toMakeUp.value)
    open.value = false
  } catch (e) {
    error.value = `Annulation non enregistrée : ${e instanceof Error ? e.message : String(e)}`
  }
}
</script>

<template>
  <UModal v-model:open="open" title="Séance annulée" description="Aucune feuille de présence ne sera attendue. Vous pourrez revenir en arrière.">
    <slot />
    <template #body>
      <form id="cancel-session" class="grid gap-4" @submit.prevent="save">
        <UFormField v-if="items.length > 1" label="Séance">
          <USelect v-model="choice" :items="items" size="xl" class="w-full" />
        </UFormField>
        <p v-else class="font-semibold first-letter:uppercase">{{ items[0]?.label }}</p>
        <UFormField label="Motif (facultatif)">
          <UInput v-model="reason" :maxlength="200" size="xl" class="w-full" placeholder="Salle indisponible, animateur absent…" />
        </UFormField>
        <USwitch v-model="toMakeUp" size="xl" label="Cours à rattraper" />
        <UAlert v-if="error" color="error" variant="subtle" :title="error" />
      </form>
    </template>
    <template #footer>
      <UButton type="submit" form="cancel-session" size="xl" block :disabled="!choice">Déclarer l’annulation</UButton>
    </template>
  </UModal>
</template>
