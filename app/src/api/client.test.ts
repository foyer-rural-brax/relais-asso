import { describe, expect, it, vi } from 'vitest'
import { api } from './client'

const reply = (status: number, body: string) => vi.stubGlobal('fetch', vi.fn(async () => new Response(body, { status })))

describe('messages d’erreur', () => {
  it('serveur injoignable : message en français, statut 0', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => { throw new TypeError('Failed to fetch') }))
    await expect(api('/x')).rejects.toMatchObject({ status: 0, message: expect.stringContaining('Serveur injoignable') })
  })

  it('reprend le message du serveur sans le JSON', async () => {
    reply(401, '{"error":"Code invalide ou expiré"}')
    await expect(api('/x')).rejects.toMatchObject({ status: 401, message: 'Code invalide ou expiré' })
  })

  it('ne montre pas le détail d’une erreur du serveur', async () => {
    reply(502, '<html>Bad Gateway</html>')
    await expect(api('/x')).rejects.toMatchObject({ message: expect.stringContaining('Le serveur rencontre un problème') })
  })
})
