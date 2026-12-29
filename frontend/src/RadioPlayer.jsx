import { Icon, Logo } from './Icons'
import Visualizer from './Visualizer'

const playback = {
  idle: 'Ready to play',
  connecting: 'Connecting…',
  buffering: 'Buffering…',
  playing: 'Playing live',
  paused: 'Paused',
  reconnecting: 'Reconnecting…',
  blocked: 'Press play to reconnect',
}

export function PlayButton({ player, showText = false }) {
  const pending = ['connecting', 'buffering', 'reconnecting'].includes(player.phase)
  const active = pending || player.phase === 'playing'
  const label = pending ? 'Cancel' : active ? 'Pause' : 'Listen Now'
  return (
    <button type="button" className={showText ? 'listen-button' : 'play-button'}
      onClick={player.toggle} aria-label={active ? label + ' live radio' : 'Play live radio'}>
      {pending ? <span className="spinner" /> : <Icon name={active ? 'pause' : 'play'} size={showText ? 18 : 30} />}
      {showText && label}
    </button>
  )
}

function Volume({ player }) {
  const level = player.muted ? 0 : player.volume
  return (
    <div className="volume">
      <button type="button" onClick={player.toggleMute} aria-label={player.muted ? 'Unmute' : 'Mute'}>
        <Icon name={player.muted ? 'muted' : 'sound'} size={24} />
      </button>
      <input type="range" aria-label="Volume" aria-valuetext={level + '%'}
        min="0" max="100" value={level} style={{ '--volume': level + '%' }}
        onChange={(event) => player.setVolume(event.target.valueAsNumber)} />
    </div>
  )
}

export default function RadioPlayer({ station, player }) {
  const { title, artist, badge, status } = station
  const showMessage = !['idle', 'playing'].includes(player.phase)
  return (
    <section id="on-air" className="studio" aria-labelledby="station-title" data-status={status}>
      <div className="station-intro">
        <span className="badge"><span className="dot" />{badge}</span>
        <h1 id="station-title">ZIKI Radio</h1>
        <p>Music <span>•</span> Mixes <span>•</span> Good Vibes</p>
      </div>
      <Visualizer playing={player.phase === 'playing'} analyser={player.analyser} />
      <div className="controls">
        <div className="track">
          <div className="cover" aria-hidden="true"><Logo /></div>
          <div className="track-info" aria-live="polite" aria-atomic="true">
            <p>Now Playing</p>
            <strong title={title || undefined}>{title || 'ZIKI Radio'}</strong>
            <span title={artist || undefined}>{artist || (title ? 'ZIKI Radio' : 'Just tune in.')}</span>
          </div>
        </div>
        <div className="play-area">
          <PlayButton player={player} />
          <span role="status" className={showMessage ? 'play-message' : 'sr-only'}>
            {playback[player.phase]}
          </span>
        </div>
        <Volume player={player} />
      </div>
    </section>
  )
}
