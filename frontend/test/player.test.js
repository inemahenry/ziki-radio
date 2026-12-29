import { test } from 'node:test'
import assert from 'node:assert/strict'
import { createPlayer } from '../src/radio/player.js'
import { drawSpectrum } from '../src/radio/spectrum.js'

function setup(t, AudioContext) {
  const connections = []
  const state = {}
  t.mock.timers.enable({ apis: ['setTimeout'] })
  globalThis.window = { AudioContext }
  globalThis.Audio = class {
    constructor() { connections.push(this) }
    play() { return Promise.resolve() }
    pause() { this.paused = true; this.onpause() }
    removeAttribute(key) { delete this[key] }
    load() { this.released = true }
  }
  const player = createPlayer('/live.mp3', (next) => Object.assign(state, next))
  t.after(() => {
    player.dispose()
    delete globalThis.Audio
    delete globalThis.window
  })
  return { player, state, connections, tick: (ms) => t.mock.timers.tick(ms) }
}

test('manual playback is opt-in and resumes on a fresh live connection', (t) => {
  const { player, state, connections, tick } = setup(t)
  assert.equal(connections.length, 0)
  player.toggle()
  const first = connections[0]
  assert.equal(first.src, '/live.mp3')
  assert.equal(first.crossOrigin, 'anonymous')
  first.onplaying()
  assert.equal(state.phase, 'playing')
  player.toggle()
  assert.equal(state.phase, 'paused')
  assert(first.paused && first.released && !first.src)
  tick(60000)
  assert.equal(connections.length, 1)
  player.toggle()
  connections[1].onplaying()
  first.onerror()
  first.onwaiting()
  assert.equal(state.phase, 'playing')
  assert.equal(connections[1].src, '/live.mp3')
})

test('volume and mute work before play, during playback and after reconnect', (t) => {
  const { player, connections, tick } = setup(t)
  player.setVolume(36)
  player.toggle()
  assert.equal(connections[0].volume, 0.36)
  player.toggleMute()
  assert(connections[0].muted)
  connections[0].onended()
  tick(1000)
  assert(connections[1].muted)
  player.toggleMute()
  assert.equal(connections[1].volume, 0.36)
  assert.equal(connections[1].muted, false)
  player.setVolume(0)
  assert(connections[1].muted)
  player.toggleMute()
  assert(connections[1].volume > 0)
})

test('retry delay increases after errors, resets on play and cancels on pause', (t) => {
  const { player, state, connections, tick } = setup(t)
  player.toggle()
  connections[0].onerror()
  assert.equal(state.phase, 'reconnecting')
  tick(999)
  assert.equal(connections.length, 1)
  tick(1)
  connections[1].onerror()
  tick(1999)
  assert.equal(connections.length, 2)
  tick(1)
  connections[2].onplaying()
  connections[2].onended()
  tick(1000)
  assert.equal(connections.length, 4)
  connections[3].onerror()
  player.toggle()
  tick(60000)
  assert.equal(state.phase, 'paused')
  assert.equal(connections.length, 4)
})

test('connection and buffering timeouts recover, dispose prevents future retries', (t) => {
  const { player, state, connections, tick } = setup(t)
  player.toggle()
  tick(15000)
  assert.equal(state.phase, 'reconnecting')
  tick(1000)
  connections[1].onplaying()
  connections[1].onwaiting()
  assert.equal(state.phase, 'buffering')
  tick(10000)
  connections[1].onplaying()
  tick(30000)
  assert.equal(state.phase, 'playing')
  connections[1].onwaiting()
  tick(15000)
  assert.equal(state.phase, 'reconnecting')
  player.dispose()
  tick(60000)
  assert.equal(connections.length, 2)
})

test('browser restrictions require a new gesture instead of retrying forever', async (t) => {
  const { player, state, connections, tick } = setup(t)
  globalThis.Audio.prototype.play = () => Promise.reject(new DOMException('Gesture required', 'NotAllowedError'))
  player.toggle()
  await Promise.resolve()
  assert.equal(state.phase, 'blocked')
  tick(60000)
  assert.equal(connections.length, 1)
})

test('Web Audio routes live samples to the analyser and applies gain before output', (t) => {
  const links = []
  const analyser = { connect: (to) => links.push(to) }
  const gain = { gain: {}, connect: (to) => links.push(to) }
  let closed = false
  class AudioContext {
    state = 'running'
    destination = 'speakers'
    createAnalyser() { return analyser }
    createGain() { return gain }
    createMediaElementSource() { return { connect: (to) => links.push(to), disconnect() {} } }
    async close() { closed = true }
  }
  const { player, state } = setup(t, AudioContext)
  player.toggle()
  assert.deepEqual(links, [gain, 'speakers', analyser])
  assert.equal(state.analyser, analyser)
  player.setVolume(24)
  assert.equal(gain.gain.value, 0.24)
  player.toggleMute()
  assert.equal(gain.gain.value, 0)
  player.toggle()
  assert(closed)
})

test('visualizer responds to changing analyser bins including silence', () => {
  const samples = new Uint8Array(512)
  const analyser = { getByteFrequencyData: (buffer) => buffer.set(samples) }
  const bars = Array.from({ length: 76 }, () => ({ style: {} }))
  const data = new Uint8Array(512)
  drawSpectrum(analyser, data, bars)
  assert(bars.every(bar => bar.style.transform === 'scaleY(0.05)'))
  samples[1] = 255
  drawSpectrum(analyser, data, bars)
  assert.equal(bars[0].style.transform, 'scaleY(1)')
  assert.equal(bars.at(-1).style.transform, 'scaleY(0.05)')
  samples.fill(0)
  drawSpectrum(analyser, data, bars)
  assert(bars.every(bar => bar.style.transform === 'scaleY(0.05)'))
})
