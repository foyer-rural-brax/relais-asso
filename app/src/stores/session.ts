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
    /**
     * La seule activité de la personne, ou null. L'interface se simplifie alors : rien à choisir dans une liste.
     * Jamais pour un administrateur, qui consulte toutes les activités.
     */
    soleActivity: (s): string | null => {
      if (!s.me || s.me.isAdmin) return null
      const ids = new Set(s.me.roles.map((r) => r.activityId))
      return ids.size === 1 ? [...ids][0]! : null
    },
    /**
     * Activité à repérer comme suivie : j'en suis seulement correspondant, alors que j'en anime ou j'en suis référent
     * d'autres. Sans les deux sortes, il n'y a rien à distinguer.
     */
    isFollowed: (s) => (activityId: string) => {
      const roles = s.me?.roles ?? []
      const written = new Set(roles.filter((r) => r.role !== 'correspondant').map((r) => r.activityId))
      return written.size > 0 && !written.has(activityId) && roles.some((r) => r.activityId === activityId)
    },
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
