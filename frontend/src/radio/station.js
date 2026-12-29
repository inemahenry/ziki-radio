const local = typeof window === 'undefined' || ['localhost', '127.0.0.1', '[::1]'].includes(window.location.hostname)
const endpoint = local ? 'http://127.0.0.1:8000' : '/radio'
const base = (import.meta.env?.VITE_ICECAST_URL || endpoint).replace(/\/+$/, '')
const mount = '/live.mp3'
export const streamUrl = base + mount
const statusUrl = base + '/status-json.xsl'

function isLiveMount(source) {
  if (!source) return false
  if (source.mount) return source.mount === mount
  try {
    return new URL(source.listenurl, 'http://localhost').pathname === mount
  } catch {
    return false
  }
}

function clean(value) {
  return typeof value === 'string' ? value.trim() : ''
}

export function readStation(data) {
  const stats = data?.icestats
  if (!stats || typeof stats !== 'object' || Array.isArray(stats)) {
    throw new Error('Invalid Icecast status')
  }

  const sources = Array.isArray(stats.source) ? stats.source : [stats.source]
  const source = sources.find(isLiveMount)
  if (!source) return { status: 'offline' }

  const count = source.listeners
  const listeners = typeof count === 'string' && /^\d+$/.test(count) ? Number(count) : count
  const title = clean(source.title) || clean(source.metadata?.title)
  const artist = clean(source.artist) || clean(source.metadata?.artist)

  return {
    status: 'live',
    listeners: Number.isSafeInteger(listeners) && listeners >= 0 ? listeners : null,
    title: title || clean(source['display-title']) || clean(source.metadata?.x_icy_title),
    artist: title ? artist : '',
  }
}

export async function fetchStation(signal) {
  try {
    const response = await fetch('/api/station', { cache: 'no-store', signal })
    if (response.ok) {
      const live = await response.json()
      if (live.mount === mount && ['live', 'offline'].includes(live.status)) {
        return {
          status: live.status,
          listeners: live.listeners,
          title: clean(live.track?.title),
          artist: clean(live.track?.artist),
          upcoming: Array.isArray(live.upcoming) ? live.upcoming : [],
        }
      }
    }
  } catch (error) {
    if (signal?.aborted) throw error
  }
  // Keep the original Icecast-only player usable during PHP maintenance.
  const response = await fetch(statusUrl, { cache: 'no-store', signal })
  if (!response.ok) throw new Error('Icecast status unavailable')
  return readStation(await response.json())
}
