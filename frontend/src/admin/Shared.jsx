
import { useState } from 'react'
import { api } from './api.js'

export function Panel({ title, action, children, className = '' }) {
  return <section className={'za-panel ' + className}>
    <div className="za-row"><h2>{title}</h2>{action}</div>{children}
  </section>
}

export function Empty({ children }) {
  return <p className="za-empty">{children}</p>
}

export function Status({ station }) {
  const live = station?.status === 'live'
  return <span className={'za-status' + (live ? ' on' : '')}>
    <i />{live ? 'On air' : station ? 'Offline' : 'Status unavailable'}
  </span>
}

export function Server({ data }) {
  const { server, station } = data
  return <Panel title="Server status">
    <dl className="za-details">
      <div><dt>Icecast</dt><dd>{station ? 'Connected' : 'Unavailable'}</dd></div>
      <div><dt>Live mount</dt><dd>{station?.mount || 'Unknown'}</dd></div>
      <div><dt>Liquidsoap control</dt><dd>{data.broadcast?.ready ? 'Connected' : 'Unavailable'}</dd></div>
      <div><dt>PHP API</dt><dd>{server.php}</dd></div>
      <div><dt>Database</dt><dd>{server.database}</dd></div>
      <div><dt>Storage free</dt><dd>{server.free_bytes == null ? 'Unknown' : (server.free_bytes / 1073741824).toFixed(1) + ' GB'}</dd></div>
    </dl>
    <p className="za-note">Checked {new Date(server.checked_at).toLocaleTimeString()}</p>
  </Panel>
}

export function Controls({ data, playlists = [], busy, act }) {
  const control = data.broadcast
  const engine = control?.engine
  const [choice, setChoice] = useState(null)
  const disabled = busy || !control?.ready || control.pending
  const selected = choice ?? control?.selected_playlist_id ?? ''
  const current = playlists.find(p => p.id === engine?.playlist_id)

  function send(action) {
    if (action !== 'start' && !window.confirm({
      skip: 'Skip the current track for everyone listening?',
      stop: 'Stop the live broadcast for all listeners?',
      apply: 'Change the station rotation? This replaces the current track unless a schedule is active.',
    }[action])) return
    const command = action === 'apply' ? { action, playlist_id: Number(selected) || null } : { action }
    act(async () => {
      await api('admin/broadcast', 'POST', command)
      if (action === 'apply') setChoice(null)
    }, 'Station change requested')
  }

  return <Panel title="Broadcast controls">
    <div className="za-actions za-controls">
      <button className="za-primary" disabled={disabled || control?.running} onClick={() => send('start')}>Start</button>
      <button className="za-danger" disabled={busy || !control?.ready || !control.running} onClick={() => send('stop')}>Stop</button>
      <button disabled={disabled || !engine?.track} onClick={() => send('skip')}>Skip</button>
    </div>
    <div className="za-form za-rotation">
      <label>Default rotation<select value={selected} onChange={e => setChoice(e.target.value)}>
        <option value="">Entire library</option>
        {playlists.map(p => <option value={p.id} key={p.id}>{p.name}</option>)}
      </select></label>
      <button disabled={disabled} onClick={() => send('apply')}>Apply playlist</button>
    </div>
    <p className="za-note" role="status">{!control?.ready ? 'Station worker unavailable.' :
      control.pending ? 'Updating the station…' : !control.running ? 'Stopped. Playback position saved.' :
      engine?.fallback === 'silence' ? 'No playable audio. Sending silence.' :
      engine?.fallback === 'library' ? 'Playlist unavailable. Using the library.' :
      (engine?.schedule_id ? 'Scheduled · ' : 'Playing · ') + (current?.name || 'Entire library')}</p>
    {engine?.schedule_id && <p className="za-note">The default rotation returns when the scheduled slot ends.</p>}
    {engine?.upcoming?.length > 0 && <p className="za-note">Next · {engine.upcoming[0].title}</p>}
  </Panel>
}
