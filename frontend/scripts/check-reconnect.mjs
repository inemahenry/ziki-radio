// Opt-in transport check. Two real listener connections, no broadcast commands.
// Adapt local HTTP events to the Audio interface used by the listener controller.
import assert from 'node:assert/strict'
import { get } from 'node:http'
import { setTimeout as wait } from 'node:timers/promises'
import { createPlayer } from '../src/radio/player.js'
import { streamUrl } from '../src/radio/station.js'

assert.equal(streamUrl, 'http://127.0.0.1:8000/live.mp3')
const connections = []
const phases = []
globalThis.window = {}
globalThis.Audio = class {
  bytes = 0
  async play() {
    connections.push(this)
    this.request = get(this.src, { agent: false }, response => {
      this.response = response
      this.status = response.statusCode
      this.type = response.headers['content-type']
      response.on('data', chunk => {
        this.bytes += chunk.length
        if (!this.started) {
          this.started = true
          this.onplaying()
        }
      })
      response.on('error', () => this.onerror())
      response.on('end', () => this.onended())
    })
    this.request.on('error', () => this.onerror())
  }
  pause() { this.request.destroy() }
  removeAttribute(key) { delete this[key] }
  load() {}
}

const player = createPlayer(streamUrl, state => phases.push(state.phase))
async function checkPlayback(index) {
  const expires = Date.now() + 10000
  while (!(connections[index]?.bytes >= 16384) && Date.now() < expires) await wait(50)
  const listener = connections[index]
  assert.equal(listener?.status, 200)
  assert.match(listener.type, /^audio\/mpeg/)
  assert(listener.bytes >= 16384)
  assert.equal(phases.at(-1), 'playing')
  return listener
}

try {
  player.toggle()
  const first = await checkPlayback(0)
  const start = performance.now()
  first.response.socket.destroy()
  const second = await checkPlayback(1)
  assert.notEqual(second.response.socket, first.response.socket)
  assert.deepEqual(phases, ['connecting', 'playing', 'reconnecting', 'connecting', 'playing'])
  assert.equal(connections.length, 2)
  console.log('PASS  Fresh listener received', second.bytes, 'bytes after a socket drop in',
    Math.round(performance.now() - start), 'ms.')
  player.toggle()
  await wait(1500)
  assert.equal(connections.length, 2)
  assert.equal(phases.at(-1), 'paused')
  console.log('PASS  Pause stopped the replacement connection without another retry.')
} finally {
  player.dispose()
  for (const listener of connections) listener.request?.destroy()
  delete globalThis.Audio
  delete globalThis.window
}
