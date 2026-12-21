import { defineStore } from 'pinia'
import { db } from '../db/schema'
import { flush, onEnqueue, pull } from '../sync/outbox'

let running = false
let again = false

export const useSync = defineStore('sync', {
  state: () => ({ online: navigator.onLine, pending: 0, rejected: 0, error: '', lastSync: '' }),
  actions: {
    async refresh() {
      this.rejected = await db.outbox.filter((i) => i.rejected === true).count()
      this.pending = (await db.outbox.count()) - this.rejected
    },
    async run() {
      if (!this.online) return this.refresh()
      // Une saisie pendant un envoi relance un tour, sans envois en parallèle.
      if (running) { again = true; return }
      running = true
      try {
        await flush()
        const n = await pull()
        this.lastSync = `${new Date().toLocaleTimeString('fr-FR')} (${n} activité${n > 1 ? 's' : ''})`
        this.error = ''
      } catch (e) {
        // réseau ou session expirée : on réessaiera au prochain déclenchement
        this.error = e instanceof Error ? e.message : String(e)
      } finally {
        running = false
      }
      await this.refresh()
      if (again) { again = false; await this.run() }
    },
    start() {
      onEnqueue(() => void this.run())
      window.addEventListener('online', () => { this.online = true; void this.run() })
      window.addEventListener('offline', () => { this.online = false })
      void this.refresh()
      void this.run()
    },
  },
})
