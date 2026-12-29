import { useEffect, useState } from 'react'
import { fetchStation } from './station.js'

export default function useStation() {
  const [station, setStation] = useState({ status: 'checking' })

  useEffect(() => {
    let stopped = false
    let poll
    let controller

    async function refresh() {
      controller = new AbortController()
      const timeout = setTimeout(() => controller.abort(), 5000)
      try {
        const next = await fetchStation(controller.signal)
        if (!stopped) setStation(next)
      } catch {
        // A missing status response tells us nothing about the audio connection.
        if (!stopped) setStation({ status: 'unknown' })
      } finally {
        clearTimeout(timeout)
        if (!stopped) poll = setTimeout(refresh, 2000)
      }
    }

    refresh()
    return () => {
      stopped = true
      clearTimeout(poll)
      controller.abort()
    }
  }, [])

  return station
}
