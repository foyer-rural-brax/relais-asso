import 'fake-indexeddb/auto'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { db } from './db/schema'
import { saveHolidays, type HolidaySettings } from './holidays'

const settings: HolidaySettings = {
  activityId: 'act1', runsSchoolHolidays: true, runsPublicHolidays: false,
  slots: [{ id: 'sl1', runsSchoolHolidays: null, runsPublicHolidays: true }],
}

beforeEach(async () => {
  await db.activities.put({ id: 'act1', name: 'Yoga', category: '' })
  await db.slots.put({ id: 'sl1', activityId: 'act1', label: '', weekday: 2, startTime: '18:30', endTime: '19:30', runsSchoolHolidays: false })
})
afterEach(async () => {
  vi.unstubAllGlobals()
  await Promise.all([db.activities.clear(), db.slots.clear()])
})

describe('saveHolidays', () => {
  it('envoie les réglages puis met à jour la base locale', async () => {
    const fetch = vi.fn().mockResolvedValue(new Response(null, { status: 204 }))
    vi.stubGlobal('fetch', fetch)
    await saveHolidays(settings)

    expect(fetch.mock.calls[0]![0]).toBe('/api/activities/holidays')
    expect(JSON.parse(fetch.mock.calls[0]![1].body)).toEqual(settings)
    expect(await db.activities.get('act1')).toMatchObject({ name: 'Yoga', runsSchoolHolidays: true, runsPublicHolidays: false })
    expect(await db.slots.get('sl1')).toMatchObject({ weekday: 2, runsSchoolHolidays: null, runsPublicHolidays: true })
  })

  it('ne change rien en local si le serveur refuse', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response('{"error":"Refusé"}', { status: 403 })))
    await expect(saveHolidays(settings)).rejects.toThrow('Refusé')
    expect((await db.slots.get('sl1'))!.runsSchoolHolidays).toBe(false)
  })
})
