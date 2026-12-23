import { defineStore } from 'pinia'
import { ApiError } from '../api/client'
import { describeConflicts } from '../sync/conflicts'
import { db } from '../db/schema'
import { flush, onConflict, onEnqueue, pull } from '../sync/outbox'
import { useSession } from './session'

/** Délai entre deux essais quand le serveur est injoignable : le navigateur ne le signale pas. */
const RETRY_MS = 30_000

let running = false
let again = false

export const useSync = defineStore('sync', {
  state: () => ({
    /** Le navigateur a-t-il un réseau ? */
    network: navigator.onLine,
    reachable: true,
    expired: false,
    pending: 0, rejected: 0, error: '', lastSync: '',
    /** Phrases sur les marques d'autrui remplacées, à lire puis fermer. */
    conflicts: [] as string[],
  }),
  getters: { online: (s) => s.network && s.reachable },
  actions: {
    async refresh() {
      this.rejected = await db.outbox.filter((i) => i.rejected === true).count()
      this.pending = (await db.outbox.count()) - this.rejected
    },
    async run() {
      // Sans connexion ouverte, il n'y a rien à synchroniser et aucune erreur à montrer.
      if (!this.network || !useSession().isAuthenticated) return this.refresh()
      // Une saisie pendant un envoi relance un tour, sans envois en parallèle.
      if (running) { again = true; return }
      running = true
      try {
        await flush()
        const n = await pull()
        this.lastSync = `${new Date().toLocaleTimeString('fr-FR')} (${n} activité${n > 1 ? 's' : ''})`
        this.reachable = true
        this.expired = false
        this.error = ''
      } catch (e) {
        const status = e instanceof ApiError ? e.status : undefined
        this.reachable = status !== 0
        this.expired = status === 401
        this.error = status === 0 || status === 401 ? '' : e instanceof Error ? e.message : String(e)
      } finally {
        running = false
      }
      await this.refresh()
      if (again) { again = false; await this.run() }
    },
    start() {
      onEnqueue(() => void this.run())
      onConflict((list) => void describeConflicts(list).then((lines) => this.conflicts.push(...lines)))
      // Revenir sur l'application rafraîchit les saisies des autres.
      document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') void this.run() })
      window.addEventListener('online', () => { this.network = true; void this.run() })
      window.addEventListener('offline', () => { this.network = false })
      setInterval(() => { if (!this.reachable) void this.run() }, RETRY_MS)
      void this.refresh()
      void this.run()
    },
  },
})
