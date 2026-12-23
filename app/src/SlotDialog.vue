<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { DAYS } from './activity'
import { post, type NextSlot, type Prepared } from './preparation'

/** Proposer un créneau, ou modifier `slot`. Ouvert tant qu'une activité est donnée. */
const props = defineProps<{ activity?: Prepared; slot?: NextSlot }>()
const emit = defineEmits<{ close: []; saved: [] }>()

const form = reactive({ weekday: 1, startTime: '', endTime: '', label: '' })
const error = ref('')
const weekly = computed(() => props.activity?.recurrence === 'weekly')
const days = DAYS.map((label, i) => ({ value: i + 1, label }))

watch(() => props.activity, (activity) => {
  if (!activity) return
  const slot = props.slot
  Object.assign(form, { weekday: slot?.weekday ?? 1, startTime: slot?.startTime ?? '', endTime: slot?.endTime ?? '', label: slot?.label ?? '' })
  error.value = ''
})

async function save() {
  error.value = ''
  try {
    const times = weekly.value ? { weekday: null, startTime: null, endTime: null } : {}
    await post('/season/slot', { ...form, ...times, activityId: props.activity!.id, ...(props.slot ? { id: props.slot.id } : {}) })
    emit('saved')
  } catch (e) {
    error.value = (e as Error).message
  }
}
</script>

<template>
  <UModal :open="Boolean(activity)" :title="slot ? 'Modifier le créneau' : 'Proposer un créneau'" :description="activity?.name"
    @update:open="emit('close')">
    <template #body>
      <form id="slot" class="grid gap-4" @submit.prevent="save">
        <template v-if="!weekly">
          <UFormField label="Jour">
            <USelect v-model="form.weekday" :items="days" size="xl" class="w-full" />
          </UFormField>
          <div class="grid grid-cols-2 gap-3">
            <UFormField label="Début"><UInput v-model="form.startTime" type="time" required size="xl" class="w-full" /></UFormField>
            <UFormField label="Fin"><UInput v-model="form.endTime" type="time" required size="xl" class="w-full" /></UFormField>
          </div>
        </template>
        <UFormField label="Libellé (facultatif)">
          <UInput v-model="form.label" :maxlength="50" size="xl" class="w-full" placeholder="Débutants, adultes…" />
        </UFormField>
        <p v-if="slot && slot.status !== 'proposed'" class="text-sm text-muted">Modifié, le créneau devra être validé à nouveau.</p>
        <UAlert v-if="error" color="error" variant="subtle" :title="error" />
      </form>
    </template>
    <template #footer>
      <UButton type="submit" form="slot" size="xl" block>Enregistrer</UButton>
    </template>
  </UModal>
</template>
