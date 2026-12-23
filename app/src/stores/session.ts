import { defineStore } from 'pinia'
import { api } from '../api/client'
import { db } from '../db/schema'

export type Role = 'animateur' | 'referent' | 'correspondant'
/** Rôles par activité, pour l'affichage : les droits réels sont vérifiés par le serveur. */
interface Me { id: string; name: string; firstName: string; isAdmin: boolean; roles: { activityId: string; role: Role }[] }

/** La session réelle est un cookie HttpOnly ; ici on garde seulement le profil pour l'affichage hors-ligne. */
export const useSession = defineStore('session', {
  state: () => ({ me: null as Me | null }),
  getters: {
    isAuthenticated: (s) => s.me !== null,
    /** Affichage seulement : le serveur vérifie les droits. */
    canWrite: (s) => (activityId: string) =>
      s.me?.roles.some((r) => r.activityId === activityId && r.role !== 'correspondant') ?? false,
  },
  actions: {
    restore() {
      const raw = localStorage.getItem('me')
      this.me = raw ? (JSON.parse(raw) as Me) : null
    },
    async requestCode(email: string) {
      await api('/auth/request', { method: 'POST', body: JSON.stringify({ email }) })
    },
    async verifyCode(email: string, code: string) {
      this.me = await api<Me>('/auth/verify', { method: 'POST', body: JSON.stringify({ email, code }) })
      localStorage.setItem('me', JSON.stringify(this.me))
    },
    /** En ligne seulement : sinon le serveur garderait l'appareil connecté. Efface aussi les données gardées ici. */
    async logout() {
      await api('/auth/logout', { method: 'POST' })
      this.me = null
      localStorage.removeItem('me')
      await Promise.all(db.tables.map((table) => table.clear()))
    },
  },
})
