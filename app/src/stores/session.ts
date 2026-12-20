import { defineStore } from 'pinia'
import { api } from '../api/client'

export type Role = 'animateur' | 'correspondant' | 'admin'
interface Me { id: string; name: string; role: Role }

/** La session réelle est un cookie HttpOnly ; ici on garde seulement le profil pour l'affichage hors-ligne. */
export const useSession = defineStore('session', {
  state: () => ({ me: null as Me | null }),
  getters: { isAuthenticated: (s) => s.me !== null },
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
    async logout() {
      await api('/auth/logout', { method: 'POST' }).catch(() => undefined)
      this.me = null
      localStorage.removeItem('me')
    },
  },
})
