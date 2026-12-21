import 'fake-indexeddb/auto'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { useSession } from './session'
import { useSync } from './sync'

const me = { id: 'p', name: 'Camille Demo', firstName: 'Camille', isAdmin: false, roles: [] }

function setup(loggedIn: boolean) {
  setActivePinia(createPinia())
  if (loggedIn) useSession().me = me
  const sync = useSync()
  sync.network = true
  return sync
}

beforeEach(() => vi.restoreAllMocks())

describe('état de la synchronisation', () => {
  it('ne contacte pas le serveur avant la connexion', async () => {
    const fetch = vi.fn()
    vi.stubGlobal('fetch', fetch)
    const sync = setup(false)
    await sync.run()
    expect(fetch).not.toHaveBeenCalled()
    expect(sync.error).toBe('')
  })

  it('serveur injoignable : hors ligne, sans erreur technique', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => { throw new TypeError('Failed to fetch') }))
    const sync = setup(true)
    await sync.run()
    expect([sync.online, sync.error, sync.expired]).toEqual([false, '', false])
  })

  it('connexion expirée : signalée à part', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => new Response('{"error":"Non authentifié"}', { status: 401 })))
    const sync = setup(true)
    await sync.run()
    expect([sync.online, sync.error, sync.expired]).toEqual([true, '', true])
  })
})
