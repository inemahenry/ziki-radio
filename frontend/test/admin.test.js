import test from 'node:test'
import assert from 'node:assert/strict'
import { JSDOM } from 'jsdom'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'
import { act, createElement } from 'react'
import { iso, localField, move, shuffle, duration } from '../src/admin/helpers.js'

test('playlist ordering and shuffling preserve repeats without changing the original', () => {
  const order = [1, 3, 2, 1]
  assert.deepEqual(move(order, 0, 2), [3, 2, 1, 1])
  assert.deepEqual(shuffle(order, () => 0), [3, 2, 1, 1])
  assert.deepEqual(order, [1, 3, 2, 1])
  assert.equal(move(order, 0, -1), order)
  assert.deepEqual(shuffle([]), [])
})

test('local schedule input round trips to UTC and durations include long mixes', () => {
  assert.equal(iso(localField('2030-02-04 23:30:00')), '2030-02-04T23:30:00Z')
  assert.equal(duration(5401), '90:01')
})

test('admin React components with an isolated session and API fixtures', async t => {
  const dom = new JSDOM('<div id="root"></div>', { url: 'http://localhost/admin' })
  const { window } = dom
  const { document } = window
  Object.assign(globalThis, { window, document, FormData: window.FormData, Event: window.Event, IS_REACT_ACT_ENVIRONMENT: true })
  window.scrollTo = () => {}
  window.confirm = () => true
  const { createRoot } = await import('react-dom/client')
  const server = await createServer({ configFile: false, plugins: [react()],
    server: { middlewareMode: true, hmr: false, watch: null }, optimizeDeps: { noDiscovery: true }, appType: 'custom' })
  const root = createRoot(document.getElementById('root'))
  t.after(async () => {
    await act(() => root.unmount())
    await server.close()
    window.close()
  })
  const { default: Admin } = await server.ssrLoadModule('/src/admin/Admin.jsx')
  await server.ssrLoadModule('/src/admin/Dashboard.jsx')
  const calls = []
  const rows = [
    { id: 1, type: 'song', title: 'Test one', file_path: 'music/one.mp3' },
    { id: 2, type: 'dj_mix', title: 'Test two', file_path: 'uploads/dj_mix/two.mp3' },
  ]
  const playlist = { id: 1, name: 'Test list', tracks: [{ track_id: 1 }, { track_id: 2 }] }
  const fixtures = {
    'auth/session': { administrator: null, csrf_token: 'before', setup_required: false },
    'auth/login': { administrator: { username: 'test' }, csrf_token: 'after' },
    'auth/logout': { authenticated: false },
    'admin/overview': { station: { status: 'live', listeners: 0 }, server: { upload_limit: 50000, checked_at: new Date().toISOString() },
      catalog: { tracks: 2, mixes: 1, playlists: 1, schedules: 0 } },
    tracks: { tracks: rows }, genres: { genres: [] }, playlists: { playlists: [playlist] }, 'playlists/1': playlist,
    'tracks/upload': { title: 'Test' }, 'tracks/1': {}, 'playlists/1/tracks': playlist,
    schedules: { schedules: [] }, 'admin/activity': { events: [], history: [] },
    'admin/statistics': { summary: { samples: 0 }, samples: [] },
    'admin/broadcast': { accepted: true },
  }
  t.mock.method(globalThis, 'fetch', async (url, options) => {
    const path = url.slice(5)
    calls.push({ path, ...options })
    assert(options.credentials === 'same-origin')
    if (options.method !== 'GET') assert.equal(options.headers['X-CSRF-Token'], path === 'auth/login' ? 'before' : 'after')
    if (!fixtures[path]) throw new Error('Unhandled route ' + path)
    return { ok: true, json: async () => fixtures[path] }
  })
  const one = selector => document.querySelector(selector)
  const buttons = label => [...document.querySelectorAll('button')].filter(b => b.textContent === label)
  const click = async label => {
    const button = buttons(label)[0]
    assert(button, 'Missing ' + label)
    await act(async () => button.click())
  }
  await act(async () => root.render(createElement(Admin)))
  assert.equal(one('nav'), null)
  one('[name=username]').value = 'test'
  one('[name=password]').value = 'temporary'
  await click('Sign in →')
  assert.equal(one('h1').textContent, 'Overview')
  for (const name of ['Start', 'Stop', 'Skip']) assert(buttons(name)[0].disabled)
  const control = { ready: true, running: true, engine: { connected: true, track: rows[0] } }
  fixtures['admin/overview'] = { ...fixtures['admin/overview'], broadcast: control }
  await click('↻ Refresh')
  assert(buttons('Start')[0].disabled && !buttons('Stop')[0].disabled)
  await click('Skip')
  const select = one('.za-rotation select')
  select.value = '1'
  await act(async () => select.dispatchEvent(new window.Event('change', { bubbles: true })))
  await click('Apply playlist')
  await click('Stop')
  control.running = false
  await click('↻ Refresh')
  await click('Start')
  assert.deepEqual(calls.filter(c => c.path === 'admin/broadcast').map(c => JSON.parse(c.body)),
    [{ action: 'skip' }, { action: 'apply', playlist_id: 1 }, { action: 'stop' }, { action: 'start' }])
  assert.equal(one('.za-metrics strong').textContent, '0')
  await click('Audio library')
  const picker = one('input[type=file]')
  const files = ['one.mp3', 'two.mp3'].map(name => new window.File(['fixture'], name))
  Object.defineProperty(picker, 'files', { value: files })
  await act(async () => picker.dispatchEvent(new window.Event('change', { bubbles: true })))
  assert.equal(calls.filter(c => c.path === 'tracks/upload').length, 2)
  await click('Preview')
  assert.equal(one('audio').getAttribute('src'), '/api/tracks/1/preview')
  await click('Close')
  await click('Edit')
  one('[name=artist]').value = 'Edited'
  await click('Save')
  assert.equal(JSON.parse(calls.find(c => c.method === 'PATCH').body).artist, 'Edited')
  await click('Delete')
  assert(calls.some(c => c.method === 'DELETE' && c.path === 'tracks/1'))
  await click('Playlists')
  await click('Test list')
  const drag = async (node, type) => {
    const event = new window.Event(type, { bubbles: true, cancelable: true })
    event.dataTransfer = { setData() {} }
    await act(async () => node.dispatchEvent(event))
  }
  await drag(one('.za-order'), 'dragstart')
  await drag(document.querySelectorAll('.za-order')[1], 'drop')
  await click('Save order')
  assert.deepEqual(JSON.parse(calls.find(c => c.path === 'playlists/1/tracks').body).track_ids, [2, 1])
  await click('Shuffle')
  assert(!buttons('Save order')[0].disabled)
  await click('Schedule')
  one('[name=start]').value = '2030-01-01T12:00'
  one('[name=end]').value = '2030-01-01T13:00'
  await click('Add slot')
  assert(calls.some(c => c.path === 'schedules' && c.method === 'POST'))
  await click('Listeners')
  assert.match(document.body.textContent, /No samples/)
  await click('History & logs')
  assert.match(document.body.textContent, /No broadcast records/)
  await click('System logs')
  assert.match(document.body.textContent, /No recent events/)
  await click('Server status')
  assert.match(document.body.textContent, /Liquidsoap control/)
  await click('Sign out')
  assert.equal(one('nav'), null)
  assert(one('[name=password]'))
})
