<script setup lang="ts">
import { ref, watch } from 'vue'
import type { Line } from './call/call'
import type { Status } from './db/schema'

/** État du cours d'un élève, sur un créneau à horaire individuel. `line` renseignée = fenêtre ouverte. */
const props = defineProps<{ line?: Line; validated: boolean }>()
const emit = defineEmits<{ close: []; save: [status: Status | null, madeUpOn: string | null] }>()

const CHOICES: { value: Status | null; label: string; help: string; icon: string }[] = [
  { value: 'present', label: 'Présent', help: 'L’élève est venu.', icon: 'i-lucide-check' },
  { value: 'absent', label: 'Absent', help: 'Le cours a eu lieu sans l’élève.', icon: 'i-lucide-x' },
  { value: 'no_class', label: 'Pas de cours', help: 'Aucun cours n’était dû.', icon: 'i-lucide-calendar-off' },
  { value: 'cancelled', label: 'Cours annulé', help: 'Il reste à rattraper.', icon: 'i-lucide-ban' },
  { value: null, label: 'Non renseigné', help: 'Pas encore vu.', icon: 'i-lucide-minus' },
]
const status = ref<Status | null>(null)
const madeUpOn = ref('')
watch(() => props.line?.enrollment.id, () => {
  status.value = props.line?.status ?? null
  madeUpOn.value = props.line?.madeUpOn ?? ''
})
</script>

<template>
  <UModal :open="Boolean(line)" :title="line ? `${line.enrollment.firstName} ${line.enrollment.lastName}` : ''"
    description="Cours de la semaine" @update:open="!$event && emit('close')">
    <template #body>
      <form id="lesson" class="grid gap-2" @submit.prevent="emit('save', status, madeUpOn || null)">
        <template v-for="c in CHOICES" :key="c.label">
          <!-- Sur un appel terminé, « non renseigné » vaut absent : on ne le propose plus. -->
          <button v-if="c.value !== null || !validated" type="button" :aria-pressed="status === c.value" @click="status = c.value"
            class="flex min-h-14 items-center gap-3 rounded-xl border px-3 py-2 text-left focus-visible:outline-2 focus-visible:outline-primary"
            :class="status === c.value ? 'border-primary bg-primary/10' : 'border-default'">
            <UIcon :name="c.icon" class="size-5 shrink-0" />
            <span><strong class="block font-semibold">{{ c.label }}</strong><span class="block text-sm text-muted">{{ c.help }}</span></span>
          </button>
        </template>
        <UFormField v-if="status === 'cancelled'" label="Rattrapé le (facultatif)" class="mt-2">
          <UInput v-model="madeUpOn" type="date" size="xl" class="w-full" />
        </UFormField>
      </form>
    </template>
    <template #footer>
      <UButton type="submit" form="lesson" size="xl" block>Enregistrer</UButton>
    </template>
  </UModal>
</template>
