// Opt-in check against the local station, with no write requests or stream controls.
import assert from 'node:assert/strict'
import { JSDOM } from 'jsdom'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'
import { act, createElement } from 'react'

const url = 'http://localhost:5173/'
const { window } = new JSDOM('<div id="root"></div>', { url })
const { document } = window
Object.assign(globalThis, { window, document, IS_REACT_ACT_ENVIRONMENT: true })
const { createRoot } = await import('react-dom/client')
const server = await createServer({
  configFile: false, plugins: [react()], appType: 'custom',
  server: { middlewareMode: true, hmr: false, watch: null }, optimizeDeps: { noDiscovery: true },
})
const root = createRoot(document.getElementById('root'))
const request = globalThis.fetch
try {
  const response = await request(new URL('/api/station', url), { signal: AbortSignal.timeout(5000) })
  assert.equal(response.status, 200)
  const station = await response.clone().json()
  assert.equal(station.source, 'liquidsoap')
  assert.equal(station.status, 'live')
  assert(station.track?.title && station.upcoming.length, 'Requires an active track and resolved queue')
  const calls = []
  globalThis.fetch = async (path, options) => {
    calls.push([path, options?.method ?? 'GET'])
    return response.clone()
  }
  const { default: App } = await server.ssrLoadModule('/src/App.jsx')
  await act(async () => root.render(createElement(App)))
  const text = selector => document.querySelector(selector)?.textContent
  assert.equal(text('.track-info strong'), station.track.title)
  if (station.track.artist) assert.equal(text('.track-info span'), station.track.artist)
  assert.deepEqual([...document.querySelectorAll('.live-queue strong')].map(node => node.textContent),
    station.upcoming.slice(0, 4).map(track => track.title))
  assert.equal(text('#stats dd'), station.listeners.toLocaleString())
  assert.deepEqual(calls, [['/api/station', 'GET']])
  assert(!document.querySelector('.za-controls, .za-rotation, [href="/admin"]'))
  console.log('PASS  Listener rendered live title, artist, queue and count with a single read-only request.')
} finally {
  globalThis.fetch = request
  await act(() => root.unmount())
  await server.close()
  window.close()
}
