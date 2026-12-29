import { useState } from 'react'
import { api } from './api.js'
import { Empty, Panel } from './Shared.jsx'
import { useData } from './useData.js'
import { iso, localField, timestamp } from './helpers.js'

export default function Schedule({ playlists, act, busy }) {
  const { data, error, refresh } = useData('schedules')
  const [editing, edit] = useState(null)
  function save(e) {
    e.preventDefault()
    const form = e.currentTarget
    const values = Object.fromEntries(new FormData(form))
    act(async () => {
      await api(editing ? 'schedules/' + editing.id : 'schedules', editing ? 'PUT' : 'POST', {
        playlist_id: Number(values.playlist_id), starts_at: iso(values.start), ends_at: iso(values.end),
        enabled: values.enabled === 'on',
      })
      form.reset()
      edit(null)
      refresh()
    }, 'Schedule saved')
  }
  function remove(row) {
    if (!window.confirm('Remove this slot for “' + row.playlist + '”?')) return
    act(async () => {
      await api('schedules/' + row.id, 'DELETE')
      if (row.id === editing?.id) edit(null)
      refresh()
    }, 'Schedule removed')
  }
  return <div className="za-stack">
    <Panel title={editing ? 'Edit time slot' : 'Schedule a playlist'}>
      <p className="za-notice">Enabled slots override the default rotation while the station is running. A manual stop takes priority.</p>
      {!playlists.length ? <Empty>Create a playlist first.</Empty> :
        <form className="za-form" key={editing?.id || 'create'} onSubmit={save}>
          <label>Playlist<select name="playlist_id" required defaultValue={editing?.playlist_id}>
            {playlists.map(p => <option key={p.id} value={p.id}>{p.name}</option>)}
          </select></label>
          <label>Start<input type="datetime-local" name="start" required defaultValue={editing && localField(editing.starts_at)} /></label>
          <label>End<input type="datetime-local" name="end" required defaultValue={editing && localField(editing.ends_at)} /></label>
          <label className="za-check"><input type="checkbox" name="enabled" defaultChecked={!editing || !!editing.enabled} /> Enabled</label>
          <button className="za-primary" disabled={busy}>{editing ? 'Save changes' : 'Add slot'}</button>
          {editing && <button type="button" onClick={() => edit(null)}>Cancel</button>}
        </form>}
      <p className="za-note">Times in {Intl.DateTimeFormat().resolvedOptions().timeZone}. Enabled slots cannot overlap.</p>
    </Panel>
    <Panel title="Scheduled slots">
      {!data?.schedules.length && <Empty>{error || (data ? 'No time slots scheduled.' : 'Loading…')}</Empty>}
      {data?.schedules.map(row => <div key={row.id} className="za-item">
        <div><strong>{row.playlist}</strong><small>{timestamp(row.starts_at)} – {timestamp(row.ends_at)} · {row.enabled ? 'Enabled' : 'Disabled'}</small></div>
        <div className="za-actions"><button onClick={() => edit(row)}>Edit</button>
          <button disabled={busy} className="za-danger" onClick={() => remove(row)}>Delete</button></div>
      </div>)}
    </Panel>
  </div>
}
