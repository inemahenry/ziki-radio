export const types = { song: 'Song', dj_mix: 'DJ mix', jingle: 'Jingle' }

export function move(items, from, to) {
  if (from < 0 || to < 0 || from >= items.length || to >= items.length || from === to) return items
  const result = [...items]
  result.splice(to, 0, result.splice(from, 1)[0])
  return result
}

export function shuffle(items, random = Math.random) {
  const result = [...items]
  for (let end = result.length - 1; end > 0; end--) {
    const index = Math.floor(random() * (end + 1))
    const previous = result[index]
    result[index] = result[end]
    result[end] = previous
  }
  return result
}

export function duration(seconds) {
  if (!seconds) return '—'
  const minutes = Math.floor(seconds / 60)
  return minutes + ':' + String(seconds % 60).padStart(2, '0')
}

export function utc(value) {
  return value.replace(' ', 'T') + 'Z'
}

export function localField(value) {
  const date = new Date(utc(value))
  return new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 16)
}

export function iso(value) {
  return new Date(value).toISOString().slice(0, 19) + 'Z'
}

export function timestamp(value) {
  return new Date(utc(value)).toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' })
}
