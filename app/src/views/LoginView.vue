<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import DemoAccounts from '../DemoAccounts.vue'
import { useSession } from '../stores/session'
import { useSync } from '../stores/sync'

const session = useSession()
const sync = useSync()
const router = useRouter()
const email = ref('')
const code = ref('')
const sent = ref(false)
const error = ref('')

async function request() {
  error.value = ''
  try {
    await session.requestCode(email.value)
    sent.value = true
  } catch (e) {
    error.value = (e as Error).message
  }
}
async function verify() {
  error.value = ''
  try {
    await session.verifyCode(email.value, code.value)
    void sync.run() // premier chargement du référentiel dès la connexion
    await router.push({ name: 'activities' })
  } catch (e) {
    error.value = (e as Error).message
  }
}
</script>

<template>
  <div class="mx-auto mt-4 max-w-sm sm:mt-12">
    <UCard>
      <h1 class="text-2xl font-bold">Connexion</h1>
      <form v-if="!sent" class="mt-4 space-y-4" @submit.prevent="request">
        <UFormField label="Adresse e-mail">
          <UInput v-model="email" type="email" autocomplete="email" required size="xl" icon="i-lucide-mail" class="w-full" />
        </UFormField>
        <UButton type="submit" size="xl" block>Recevoir un code</UButton>
        <UAlert v-if="error" color="error" variant="subtle" :description="error" />
      </form>
      <form v-else class="mt-4 space-y-4" @submit.prevent="verify">
        <p class="text-sm text-muted">Si cette adresse est connue, un code à 6 chiffres vient d'être envoyé.</p>
        <UFormField label="Code">
          <UInput v-model="code" inputmode="numeric" pattern="[0-9]{6}" autocomplete="one-time-code" required size="xl"
            icon="i-lucide-key-round" class="w-full" />
        </UFormField>
        <UButton type="submit" size="xl" block>Se connecter</UButton>
        <UAlert v-if="error" color="error" variant="subtle" :description="error" />
      </form>
    </UCard>
    <DemoAccounts v-if="!sent" @pick="email = $event" />
  </div>
</template>
