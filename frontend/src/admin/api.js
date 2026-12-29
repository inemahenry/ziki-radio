let token
let sessionRequest

export async function api(path, method = 'GET', data, signal) {
  const headers = { Accept: 'application/json' }
  const multipart = data instanceof FormData
  if (method !== 'GET') headers['X-CSRF-Token'] = token
  if (data && !multipart) headers['Content-Type'] = 'application/json'
  const response = await fetch('/api/' + path, {
    method, headers, credentials: 'same-origin', cache: 'no-store', signal,
    body: multipart ? data : JSON.stringify(data),
  })
  const result = await response.json().catch(() => null)
  if (!response.ok || !result) {
    const expired = (response.status === 401 || response.status === 403) && path !== 'auth/login'
    if (expired) {
      window.dispatchEvent(new Event('ziki-session-ended'))
    }
    const error = new Error(result?.error || 'The local PHP API is unavailable. Check port 8081.')
    error.expired = expired
    throw error
  }
  if (result.csrf_token) token = result.csrf_token
  if (path === 'auth/logout') token = undefined
  return result
}

export function session() {
  sessionRequest ??= api('auth/session').finally(() => { sessionRequest = null })
  return sessionRequest
}

export async function all(resource, signal) {
  const rows = []
  let page
  do {
    const cursor = rows.length ? '?after=' + rows.at(-1).id : ''
    page = (await api(resource + cursor, 'GET', undefined, signal))[resource]
    rows.push(...page)
  } while (page.length === 100)
  return rows
}
