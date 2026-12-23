<script setup lang="ts">
import { ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { scheduleMakeUp } from './call/call'
import { isClosed } from './calendar'
import type { Activity, Calendar, Slot } from './db/schema'

const props = defineProps<{
  activity: Activity; slot: Slot; calendar?: Calendar; cancelled: { id: string; date: string }
}>()
const router = useRouter()
const open = ref(false)
const date = ref('')
const error = ref('')
watch(open, () => { date.value = ''; error.value = '' })

async function save() {
  const weekday = new Date(`${date.value}T12:00:00`).getDay() || 7
  // Ce jour-là, le créneau a déjà sa séance ordinaire : il n'y en a qu'une par date.
  if (date.value === props.cancelled.date
    || (weekday === props.slot.weekday && !isClosed(date.value, props.slot, props.activity, props.calendar))) {
    error.value = 'Une séance est déjà prévue ce jour-là : choisissez une autre date.'
    return
  }
  try {
    await scheduleMakeUp(props.slot.id, date.value, props.cancelled.id)
    open.value = false
    await router.push({ name: 'call', params: { activityId: props.activity.id, slotId: props.slot.id, date: date.value } })
  } catch (e) {
    error.value = e instanceof Error ? e.message : String(e)
  }
}
</script>

<template>
  <UModal v-model:open="open" title="Programmer le rattrapage" description="Sa feuille de présence se remplira comme d’habitude.">
    <UButton size="xl" icon="i-lucide-calendar-plus">Programmer le rattrapage</UButton>
    <template #body>
      <form id="make-up" class="grid gap-4" @submit.prevent="save">
        <UFormField label="Date du rattrapage">
          <UInput v-model="date" type="date" required size="xl" class="w-full" />
        </UFormField>
        <UAlert v-if="error" color="error" variant="subtle" :title="error" />
      </form>
    </template>
    <template #footer>
      <UButton type="submit" form="make-up" size="xl" block :disabled="!date">Enregistrer</UButton>
    </template>
  </UModal>
</template>
