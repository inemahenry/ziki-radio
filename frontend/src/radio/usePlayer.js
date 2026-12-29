import { useEffect, useState } from 'react'
import { createPlayer } from './player.js'
import { streamUrl } from './station.js'

export default function usePlayer() {
  const [state, setState] = useState({ phase: 'idle', volume: 75, muted: false })
  const [player] = useState(() => createPlayer(streamUrl, setState))
  useEffect(() => player.dispose, [player])
  return { ...state, ...player }
}
