import { defineStore } from 'pinia'
import { db } from '../db/schema'
import { flush, pull } from '../sync/outbox'

export const useSync = defineStore('sync', {
  state: () => ({ online: navigator.onLine, pending: 0 }),
  actions: {
    async refresh() {
      this.pending = await db.outbox.count()
    },
    async run() {
      if (!this.online) return
      try {
        await flush()
        await pull()
      } catch {
        /* réseau ou session expirée : on réessaiera au prochain déclenchement */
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
