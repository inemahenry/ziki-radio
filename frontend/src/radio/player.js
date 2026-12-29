// Each connection has its own media element. A paused radio must never resume
// buffered audio, and late events from an old connection must be harmless.
export function createPlayer(url, onChange) {
  let audio
  let context
  let source
  let analyser
  let gain
  let phase = 'idle'
  let volume = 75
  let muted = false
  let timer
  let attempts = 0

  function publish(next = phase) {
    phase = next
    onChange({ phase, volume, muted, analyser })
  }

  function applyVolume() {
    const level = volume / 100
    if (gain) {
      gain.gain.value = muted ? 0 : level
    } else if (audio) {
      audio.muted = muted
      audio.volume = level
    }
  }

  function attachAudioGraph(element) {
    const AudioContext = window.AudioContext || window.webkitAudioContext
    if (!AudioContext) return
    try {
      if (!context) {
        context = new AudioContext()
        analyser = context.createAnalyser()
        analyser.fftSize = 1024
        analyser.smoothingTimeConstant = 0.76
        gain = context.createGain()
        analyser.connect(gain)
        gain.connect(context.destination)
      }
      source = context.createMediaElementSource(element)
      source.connect(analyser)
      if (context.state !== 'running') {
        context.resume().catch(() => {
          if (audio === element) stop('blocked')
        })
      }
    } catch {
      // Browsers without a usable Web Audio graph can still play native audio.
      closeGraph()
    }
  }

  function closeGraph() {
    context?.close().catch(() => {})
    context = analyser = gain = source = null
  }

  function disconnect() {
    clearTimeout(timer)
    source?.disconnect()
    source = null
    if (!audio) return
    const previous = audio
    audio = null
    previous.pause()
    previous.removeAttribute('src')
    previous.load()
  }

  function stop(next) {
    disconnect()
    closeGraph()
    attempts = 0
    if (next) publish(next)
  }

  function reconnect() {
    disconnect()
    publish('reconnecting')
    const delay = Math.min(1000 * 2 ** attempts, 30000)
    attempts += 1
    timer = setTimeout(connect, delay)
  }

  function connect() {
    const element = new Audio()
    audio = element
    element.crossOrigin = 'anonymous'
    attachAudioGraph(element)
    applyVolume()

    function buffering() {
      if (element !== audio || phase === 'buffering') return
      clearTimeout(timer)
      timer = setTimeout(reconnect, 15000)
      publish('buffering')
    }

    element.onwaiting = buffering
    element.onstalled = () => {
      if (element.readyState < 3) buffering()
    }
    element.onplaying = () => {
      if (element !== audio) return
      clearTimeout(timer)
      attempts = 0
      publish('playing')
    }
    element.onerror = element.onended = () => {
      if (element === audio) reconnect()
    }
    element.onpause = () => {
      if (element === audio && !element.ended && !element.error) stop('paused')
    }

    publish('connecting')
    timer = setTimeout(reconnect, 15000)
    element.src = url
    element.play().catch((error) => {
      if (element !== audio) return
      if (error.name === 'NotAllowedError') stop('blocked')
      else reconnect()
    })
  }

  return {
    toggle() {
      if (audio || phase === 'reconnecting') stop('paused')
      else connect()
    },
    setVolume(value) {
      volume = value
      muted = value === 0
      applyVolume()
      publish()
    },
    toggleMute() {
      if (!volume) volume = 75
      muted = !muted
      applyVolume()
      publish()
    },
    dispose() {
      stop()
    },
  }
}
