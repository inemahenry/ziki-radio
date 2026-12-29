import { useEffect, useState } from 'react'
import { api } from './api.js'

export function useData(path, interval = 0) {
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  const [key, setKey] = useState(0)
  useEffect(() => {
    const controller = new AbortController()
    let timer
    async function load() {
      try {
        const response = await api(path, 'GET', undefined, controller.signal)
        if (!controller.signal.aborted) { setData(response); setError('') }
      } catch (e) {
        if (!controller.signal.aborted) { setError(e.message); setData(null) }
      } finally {
        if (interval && !controller.signal.aborted) timer = setTimeout(load, interval)
      }
    }
    load()
    return () => { controller.abort(); clearTimeout(timer) }
  }, [path, interval, key])
  return { data, error, refresh: () => setKey(old => old + 1) }
}
