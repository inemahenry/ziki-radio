import { useEffect, useRef } from 'react'
import { drawSpectrum } from './radio/spectrum.js'

// The idle shape is station artwork. Only live audio drives the spectrum.
const bars = Array.from({ length: 76 }, (_, i) => {
  const envelope = Math.sin(Math.PI * i / 75)
  return 4 + envelope * (12 + 48 * Math.sin(i * 1.7) ** 2 * Math.cos(i * 0.21) ** 2)
})

export default function Visualizer({ analyser, playing }) {
  const visual = useRef(null)

  useEffect(() => {
    if (!playing || !analyser) return
    const nodes = visual.current.children
    const data = new Uint8Array(analyser.frequencyBinCount)
    const motion = window.matchMedia('(prefers-reduced-motion: reduce)')
    let frame

    function draw() {
      drawSpectrum(analyser, data, nodes)
      frame = requestAnimationFrame(draw)
    }

    function reset() {
      cancelAnimationFrame(frame)
      for (const bar of nodes) bar.style.removeProperty('transform')
    }

    function update() {
      reset()
      if (!motion.matches) draw()
    }

    update()
    motion.addEventListener('change', update)
    return () => {
      motion.removeEventListener('change', update)
      reset()
    }
  }, [analyser, playing])

  return (
    <div ref={visual} aria-hidden="true" className={'spectrum' + (playing ? ' active' : '')}>
      {bars.map((height, index) => (
        <i key={index} style={{ '--height': height / 100 }} />
      ))}
    </div>
  )
}
