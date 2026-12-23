<script setup lang="ts">
import { computed, ref } from 'vue'
import { addGuest, removeGuest } from './call/call'
import type { Guest } from './db/schema'

/** Les personnes présentes mais non inscrites d'une séance. */
const props = defineProps<{ slotId: string; date: string; guests: Guest[]; canWrite: boolean }>()

const SUGGESTIONS = ['Vient tester', 'Va s’inscrire']
const open = ref(false)
const first = ref('')
const last = ref('')
const comment = ref('')
const removing = ref<Guest>()
const error = ref('')
const complete = computed(() => Boolean(first.value.trim() && last.value.trim()))

function start() {
  first.value = last.value = comment.value = error.value = ''
  open.value = true
}

async function run(action: () => Promise<void>) {
  error.value = ''
  try {
    await action()
    open.value = false
    removing.value = undefined
  } catch (e) {
    error.value = `Saisie non enregistrée : ${e instanceof Error ? e.message : String(e)}`
  }
}
const save = () => complete.value && run(() => addGuest(props.slotId, props.date,
  { firstName: first.value, lastName: last.value, comment: comment.value }))
</script>

<template>
  <section v-if="guests.length || canWrite" class="mt-4" aria-label="Non-inscrits présents">
    <h2 v-if="guests.length" class="mb-2 text-sm font-semibold text-muted">Non-inscrits présents ({{ guests.length }})</h2>
    <ul class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
      <li v-for="g in guests" :key="g.id" class="flex min-h-14 items-center gap-3 rounded-xl border border-dashed border-default bg-default px-3 py-2">
        <UAvatar :alt="`${g.firstName} ${g.lastName}`" size="md" />
        <span class="min-w-0 flex-1">
          <span class="block break-words">{{ g.firstName }} <strong class="font-semibold">{{ g.lastName }}</strong></span>
          <span v-if="g.comment" class="block text-xs break-words text-muted">{{ g.comment }}</span>
        </span>
        <UButton v-if="canWrite" variant="ghost" color="neutral" icon="i-lucide-trash-2" class="min-h-11 min-w-11 justify-center"
          :aria-label="`Retirer ${g.firstName} ${g.lastName}`" @click="removing = g" />
      </li>
    </ul>
    <UButton v-if="canWrite" variant="ghost" color="neutral" icon="i-lucide-user-plus" class="mt-2" @click="start">
      Ajouter une personne non inscrite
    </UButton>
    <UAlert v-if="error && !open && !removing" color="error" variant="subtle" :description="error" class="mt-2" />

    <UModal v-model:open="open" title="Personne non inscrite" description="Présente à la séance. Aucune coordonnée n’est demandée.">
      <template #body>
        <form id="guest" class="grid gap-4" @submit.prevent="save">
          <UFormField label="Prénom">
            <UInput v-model="first" :maxlength="100" size="xl" class="w-full" autocomplete="off" autocapitalize="words" />
          </UFormField>
          <UFormField label="Nom">
            <UInput v-model="last" :maxlength="100" size="xl" class="w-full" autocomplete="off" autocapitalize="words" />
          </UFormField>
          <UFormField label="Commentaire (facultatif)">
            <UInput v-model="comment" :maxlength="200" size="xl" class="w-full" />
          </UFormField>
          <div class="flex flex-wrap gap-2">
            <UButton v-for="s in SUGGESTIONS" :key="s" variant="outline" color="neutral" class="min-h-11" @click="comment = s">{{ s }}</UButton>
          </div>
          <UAlert v-if="error" color="error" variant="subtle" :title="error" />
        </form>
      </template>
      <template #footer>
        <UButton type="submit" form="guest" size="xl" block :disabled="!complete">Ajouter</UButton>
      </template>
    </UModal>
    <UModal :open="Boolean(removing)" title="Retirer cette personne ?" :description="`${removing?.firstName} ${removing?.lastName}`"
      @update:open="removing = undefined">
      <template #footer>
        <UButton variant="outline" color="neutral" size="xl" class="flex-1 justify-center" @click="removing = undefined">Garder</UButton>
        <UButton color="error" size="xl" class="flex-1 justify-center" @click="run(() => removeGuest(removing!.id))">Retirer</UButton>
      </template>
    </UModal>
  </section>
</template>
