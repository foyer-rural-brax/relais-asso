<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { api } from './api/client'
import { missingRole, post, type Person, type Role } from './preparation'

/** Nouvelle activité de la saison en préparation (administrateur). */
const emit = defineEmits<{ saved: [] }>()

const ROLES = [
  { value: 'animateur', label: 'Animateur' }, { value: 'referent', label: 'Référent' }, { value: 'correspondant', label: 'Correspondant' },
]
const open = ref(false)
const form = reactive({ name: '', category: '', description: '', weekly: false })
const team = ref<{ personId: string; name: string; role: Role }[]>([])
const people = ref<Person[]>([])
const personId = ref<string>()
const role = ref<Role>('animateur')
const error = ref('')
const items = computed(() => people.value.map((p) => ({
  value: p.id, label: `${p.lastName} ${p.firstName}${p.hasEmail ? '' : ' (sans e-mail)'}`,
})))
const missing = computed(() => missingRole(team.value))

watch(open, async (value) => {
  if (!value) return
  Object.assign(form, { name: '', category: '', description: '', weekly: false })
  team.value = []
  personId.value = undefined
  error.value = ''
  try {
    people.value = await api<Person[]>('/season/people')
  } catch (e) {
    error.value = (e as Error).message
  }
})

function add() {
  const person = people.value.find((p) => p.id === personId.value)
  if (!person || team.value.some((m) => m.personId === person.id && m.role === role.value)) return
  team.value.push({ personId: person.id, name: `${person.firstName} ${person.lastName}`, role: role.value })
  personId.value = undefined
}

async function save() {
  error.value = ''
  try {
    const { weekly, ...activity } = form
    await post('/season/activity', { ...activity, recurrence: weekly ? 'weekly' : 'fixed', team: team.value })
    open.value = false
    emit('saved')
  } catch (e) {
    error.value = (e as Error).message
  }
}
</script>

<template>
  <UModal v-model:open="open" title="Nouvelle activité" description="Pour la saison en préparation, après accord du CA.">
    <UButton size="xl" variant="outline" icon="i-lucide-plus">Nouvelle activité</UButton>
    <template #body>
      <form id="activity" class="grid gap-4" @submit.prevent="save">
        <UFormField label="Nom"><UInput v-model="form.name" :maxlength="80" required size="xl" class="w-full" /></UFormField>
        <UFormField label="Catégorie (facultatif)">
          <UInput v-model="form.category" :maxlength="40" size="xl" class="w-full" placeholder="Sport, Culture…" />
        </UFormField>
        <UFormField label="Présentation (facultatif)">
          <UTextarea v-model="form.description" :maxlength="500" size="xl" class="w-full" />
        </UFormField>
        <USwitch v-model="form.weekly" size="xl" label="Cours individuels, à l’horaire de chacun" />
        <fieldset class="grid gap-2">
          <legend class="mb-1 text-sm font-semibold">Équipe</legend>
          <ul v-if="team.length" class="grid gap-1">
            <li v-for="(m, i) in team" :key="`${m.personId}|${m.role}`" class="flex items-center justify-between gap-2 text-sm">
              <span>{{ m.name }} · {{ ROLES.find((r) => r.value === m.role)?.label }}</span>
              <UButton variant="ghost" color="neutral" icon="i-lucide-x" class="min-h-11 min-w-11 justify-center"
                :aria-label="`Retirer ${m.name}`" @click="team.splice(i, 1)" />
            </li>
          </ul>
          <USelectMenu v-model="personId" :items="items" value-key="value" size="xl" class="w-full" placeholder="Choisir une personne"
            aria-label="Personne" />
          <div class="flex gap-2">
            <USelect v-model="role" :items="ROLES" size="xl" class="min-w-0 flex-1" aria-label="Rôle" />
            <UButton size="xl" variant="outline" :disabled="!personId" @click="add">Ajouter</UButton>
          </div>
          <p v-if="missing" class="text-xs text-muted">{{ missing }}</p>
        </fieldset>
        <UAlert v-if="error" color="error" variant="subtle" :title="error" />
      </form>
    </template>
    <template #footer>
      <UButton type="submit" form="activity" size="xl" block :disabled="Boolean(missing) || !form.name.trim()">Créer l’activité</UButton>
    </template>
  </UModal>
</template>
