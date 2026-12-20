import { defineStore } from 'pinia'
import { db } from '../db/schema'
import { flush, pull } from '../sync/outbox'

export const useSync = defineStore('sync', {
  state: () => ({ online: navigator.onLine, pending: 0, error: '', lastSync: '' }),
  actions: {
    async refresh() {
      this.pending = await db.outbox.count()
    },
    async run() {
      if (!this.online) return
      try {
        await flush()
        const n = await pull()
        this.lastSync = `${new Date().toLocaleTimeString('fr-FR')} (${n} activité${n > 1 ? 's' : ''})`
        this.error = ''
      } catch (e) {
        // réseau ou session expirée : on réessaiera au prochain déclenchement
        this.error = e instanceof Error ? e.message : String(e)
      }
      await this.refresh()
    },
    start() {
      window.addEventListener('online', () => { this.online = true; void this.run() })
      window.addEventListener('offline', () => { this.online = false })
      void this.refresh()
      void this.run()
    },
  },
})
