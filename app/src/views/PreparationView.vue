<script setup lang="ts">
import PageHead from '../PageHead.vue'
import { ref, watch } from 'vue'
import { DAYS, slotTime } from '../activity'
import ActivityDialog from '../ActivityDialog.vue'
import { api } from '../api/client'
import type { Slot } from '../db/schema'
import { post, type NextSlot, type Prepared, type Times } from '../preparation'
import type { Seasons } from '../season'
import SlotDialog from '../SlotDialog.vue'
import { useSession } from '../stores/session'
import { useSync } from '../stores/sync'

const session = useSession()
const sync = useSync()
const label = ref('')
const activities = ref<Prepared[]>()
const error = ref('')
const editing = ref<{ activity: Prepared; slot?: NextSlot }>()
const refusing = ref<NextSlot>()
const reason = ref('')
const removing = ref<NextSlot>()

const STATUS = {
  proposed: { label: 'À valider', color: 'warning' as const, icon: 'i-lucide-clock' },
  approved: { label: 'Validé', color: 'success' as const, icon: 'i-lucide-circle-check' },
  rejected: { label: 'Refusé', color: 'error' as const, icon: 'i-lucide-circle-x' },
}
const when = (s: Times) => (s.weekday === null ? 'Chaque semaine' : `${DAYS[s.weekday - 1]} ${slotTime(s as Slot)}`)

async function load() {
  const seasons = await api<Seasons>('/season')
  label.value = seasons.preparation?.label ?? ''
  activities.value = seasons.preparation ? await api<Prepared[]>('/season/slots') : []
}
async function run(action: () => Promise<unknown>) {
  error.value = ''
  try {
    await action()
    await load()
  } catch (e) {
    error.value = (e as Error).message
  }
}
watch(() => sync.online, (online) => { if (online) void run(async () => undefined) }, { immediate: true })

const send = (path: string, body: object) => run(() => post(path, body))
function refuse() {
  const id = refusing.value!.id
  refusing.value = undefined
  void send('/season/slot/review', { id, approved: false, comment: reason.value })
}
function remove() {
  const id = removing.value!.id
  removing.value = undefined
  void send('/season/slot/delete', { id })
}
function saved() {
  editing.value = undefined
  void run(async () => undefined)
}
</script>

<template>
  <PageHead :to="{ name: 'catalog' }" :label="session.soleActivity ? 'Mon activité' : 'Activités'" :title="`Saison ${label}`">
    <h1 class="text-2xl font-bold">Préparer la saison {{ label }}</h1>
  </PageHead>
  <p class="mb-3 text-sm text-muted">La saison en cours n’est pas modifiée.</p>
  <p v-if="!sync.online" class="text-muted">La préparation demande une connexion.</p>
  <template v-else-if="activities">
    <p v-if="!label">Aucune saison en préparation.</p>
    <ActivityDialog v-if="label && session.me?.isAdmin" @saved="saved" />
    <UAlert v-if="error" color="error" variant="subtle" :description="error" class="my-3" />
    <p v-if="label && activities.length === 0" class="mt-3">Aucune activité à préparer.</p>

    <section v-for="a in activities" :key="a.id" class="mt-4 rounded-xl border border-default bg-default px-3 py-3" :aria-label="a.name">
      <h2 class="text-lg font-semibold">{{ a.name }}</h2>

      <template v-if="a.current.length">
        <h3 class="mt-2 text-sm font-semibold uppercase tracking-wide text-muted">Cette saison</h3>
        <ul>
          <li v-for="s in a.current" :key="s.id" class="flex min-h-11 flex-wrap items-center justify-between gap-2 py-1">
            <span class="min-w-0">{{ when(s) }}<template v-if="s.label"> · {{ s.label }}</template></span>
            <UBadge v-if="s.kept" variant="subtle" color="neutral" icon="i-lucide-check">Reconduit</UBadge>
            <UButton v-else variant="outline" icon="i-lucide-copy" class="min-h-11" @click="send('/season/slot/copy', { slotId: s.id })">
              Reconduire
            </UButton>
          </li>
        </ul>
      </template>

      <h3 class="mt-3 text-sm font-semibold uppercase tracking-wide text-muted">Saison suivante</h3>
      <p v-if="a.next.length === 0" class="text-sm text-muted">Aucun créneau proposé.</p>
      <ul class="grid gap-2 lg:grid-cols-2">
        <li v-for="s in a.next" :key="s.id" class="rounded-xl border border-default px-3 py-2">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <strong class="font-semibold">{{ when(s) }}<template v-if="s.label"> · {{ s.label }}</template></strong>
            <UBadge variant="subtle" :color="STATUS[s.status].color" :icon="STATUS[s.status].icon">{{ STATUS[s.status].label }}</UBadge>
          </div>
          <p v-if="s.comment" class="text-sm break-words text-error">{{ s.comment }}</p>
          <p v-if="s.reviewedBy" class="text-xs text-muted">Par {{ s.reviewedBy }}</p>
          <div class="mt-1 flex flex-wrap gap-1">
            <template v-if="a.canReview">
              <UButton v-if="s.status !== 'approved'" variant="soft" color="success" icon="i-lucide-check" class="min-h-11"
                @click="send('/season/slot/review', { id: s.id, approved: true })">Accepter</UButton>
              <UButton v-if="s.status !== 'rejected'" variant="soft" color="error" icon="i-lucide-x" class="min-h-11"
                @click="reason = ''; refusing = s">Refuser</UButton>
            </template>
            <UButton variant="ghost" color="neutral" icon="i-lucide-pencil" class="ml-auto min-h-11 min-w-11 justify-center"
              :aria-label="`Modifier ${a.name}, ${when(s)}`" @click="editing = { activity: a, slot: s }" />
            <UButton variant="ghost" color="neutral" icon="i-lucide-trash-2" class="min-h-11 min-w-11 justify-center"
              :aria-label="`Supprimer ${a.name}, ${when(s)}`" @click="removing = s" />
          </div>
        </li>
      </ul>
      <UButton variant="ghost" icon="i-lucide-plus" class="mt-2 min-h-11" @click="editing = { activity: a }">Proposer un créneau</UButton>
    </section>
  </template>
  <UAlert v-else-if="error" color="error" variant="subtle" :description="error" />

  <SlotDialog :activity="editing?.activity" :slot="editing?.slot" @close="editing = undefined" @saved="saved" />
  <UModal :open="Boolean(refusing)" title="Refuser le créneau" :description="refusing && when(refusing)" @update:open="refusing = undefined">
    <template #body>
      <form id="refuse" @submit.prevent="refuse">
        <UFormField label="Motif">
          <UInput v-model="reason" :maxlength="200" required size="xl" class="w-full" />
        </UFormField>
      </form>
    </template>
    <template #footer>
      <UButton type="submit" form="refuse" color="error" size="xl" block :disabled="!reason.trim()">Refuser</UButton>
    </template>
  </UModal>
  <UModal :open="Boolean(removing)" title="Supprimer ce créneau ?" :description="removing && when(removing)" @update:open="removing = undefined">
    <template #footer>
      <UButton variant="outline" color="neutral" size="xl" class="flex-1 justify-center" @click="removing = undefined">Garder</UButton>
      <UButton color="error" size="xl" class="flex-1 justify-center" @click="remove">Supprimer</UButton>
    </template>
  </UModal>
</template>
