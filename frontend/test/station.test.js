import { test } from 'node:test'
import assert from 'node:assert/strict'
import { fetchStation, readStation } from '../src/radio/station.js'

const live = { listenurl: 'http://127.0.0.1:8000/live.mp3', listeners: 0 }
const read = (source) => readStation({ icestats: { source } })

test('listener consumes confirmed metadata and queue through a read-only endpoint', async t => {
  const track = { title: 'Track', artist: 'Performer' }
  const upcoming = [{ id: 4, title: 'Next' }]
  const request = t.mock.method(globalThis, 'fetch', async () => Response.json({
    mount: '/live.mp3', status: 'live', listeners: 0, track, upcoming,
  }))
  assert.deepEqual(await fetchStation(), { ...track, upcoming, status: 'live', listeners: 0 })
  assert.equal(request.mock.calls[0].arguments[0], '/api/station')
  assert.equal(request.mock.calls[0].arguments[1].method, undefined)
})

test('PHP outage keeps the Icecast-only status fallback and never fabricates a queue', async t => {
  t.mock.method(globalThis, 'fetch', async path => path === '/api/station'
    ? new Response('', { status: 503 })
    : Response.json({ icestats: { source: { ...live, metadata: { x_icy_title: 'Artist - Title' } } } }))
  assert.deepEqual(await fetchStation(), { status: 'live', listeners: 0, title: 'Artist - Title', artist: '' })
})

test('reads zero listeners without inventing songs from the Icecast playlist', () => {
  assert.deepEqual(read({ ...live, title: null, playlist: { trackList: [null] } }), {
    status: 'live', listeners: 0, title: '', artist: '',
  })
})

test('only the configured mount contributes listeners and metadata', () => {
  const other = { listenurl: 'http://localhost:8000/other.mp3', listeners: 30 }
  const current = { ...live, listeners: '2', title: ' Title ', artist: ' Artist ' }
  assert.deepEqual(read([other, current]), {
    status: 'live', listeners: 2, title: 'Title', artist: 'Artist',
  })
  assert.deepEqual(read(other), { status: 'offline' })
  assert.deepEqual(read(null), { status: 'offline' })
  assert.deepEqual(read(), { status: 'offline' })
})

test('missing listener numbers stay unknown and display titles are preserved', () => {
  const station = read({ mount: '/live.mp3', 'display-title': 'Live show' })
  assert.equal(station.listeners, null)
  assert.equal(station.title, 'Live show')
  assert.equal(read({ ...live, listeners: -1 }).listeners, null)
  assert.throws(() => readStation({ error: 'Unavailable' }), /Invalid Icecast status/)
})
