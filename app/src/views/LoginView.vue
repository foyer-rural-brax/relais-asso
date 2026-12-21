<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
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
  <h1>Connexion</h1>
  <form v-if="!sent" @submit.prevent="request">
    <label>Adresse e-mail <input v-model="email" type="email" autocomplete="email" required /></label>
    <button>Recevoir un code</button>
    <p v-if="error" role="alert">{{ error }}</p>
  </form>
  <form v-else @submit.prevent="verify">
    <p>Si cette adresse est connue, un code à 6 chiffres vient d'être envoyé.</p>
    <label>Code <input v-model="code" inputmode="numeric" pattern="[0-9]{6}" autocomplete="one-time-code" required /></label>
    <button>Se connecter</button>
    <p v-if="error" role="alert">{{ error }}</p>
  </form>
</template>
