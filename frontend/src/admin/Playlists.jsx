import { useState } from 'react'
import { api } from './api.js'
import { Panel, Empty } from './Shared.jsx'
import { move, shuffle } from './helpers.js'

export default function Playlists({ playlists, tracks, act, busy }) {
  const [selected, select] = useState(null)
  const [order, setOrder] = useState([])
  const [dirty, setDirty] = useState(false)
  const [drag, setDrag] = useState(null)
  const [search, setSearch] = useState('')
  const library = new Map(tracks.map(t => [t.id, t]))
  const matches = tracks.filter(t => [t.title, t.artist].join(' ').toLowerCase().includes(search.toLowerCase()))
  function change(next) {
    setOrder(next)
    setDirty(true)
  }
  function open(item) {
    select(item)
    setOrder(item.tracks.map(t => t.track_id))
    setDirty(false)
  }
  function canLeave() {
    return !dirty || window.confirm('Discard unsaved changes to the track order?')
  }
  function create(e) {
    e.preventDefault()
    if (!canLeave()) return
    const form = e.currentTarget
    const name = form.elements.namedItem('name').value
    act(async () => { open(await api('playlists', 'POST', { name })); form.reset() }, 'Playlist created')
  }
  function remove() {
    if (!window.confirm('Delete “' + selected.name + '”? Audio files will remain in the library.')) return
    act(async () => { await api('playlists/' + selected.id, 'DELETE'); select(null); setDirty(false) }, 'Playlist deleted')
  }
  function save(e) {
    e.preventDefault()
    const data = Object.fromEntries(new FormData(e.currentTarget))
    act(async () => {
      const result = await api('playlists/' + selected.id, 'PATCH', { name: data.name, description: data.description || null })
      select(result)
    }, 'Playlist details saved')
  }
  return <div className="za-stack">
    <Panel title="Playlists">
      <form className="za-actions" onSubmit={create}>
        <input name="name" aria-label="New playlist name" required maxLength={160} placeholder="Playlist name" />
        <button className="za-primary" disabled={busy}>＋ Create</button>
      </form>
      <div className="za-tabs">
        {playlists.map(item => <button key={item.id} aria-pressed={item.id === selected?.id} disabled={busy}
          onClick={() => canLeave() && act(async () => open(await api('playlists/' + item.id)), '', false)}>{item.name}</button>)}
      </div>
      {!selected && <Empty>{playlists.length ? 'Choose a playlist to manage its tracks.' : 'Create your first playlist above.'}</Empty>}
    </Panel>
    {selected && <>
      <Panel title="Playlist details" action={<button className="za-danger" disabled={busy} onClick={remove}>Delete playlist</button>}>
        <form key={selected.id} className="za-form" onSubmit={save}>
          <label>Name<input required name="name" maxLength={160} defaultValue={selected.name} /></label>
          <label>Description<input name="description" maxLength={500} defaultValue={selected.description || ''} /></label>
          <button disabled={busy}>Save details</button>
        </form>
      </Panel>
      <div className="za-split">
        <Panel title={'Play order · ' + order.length} action={<button disabled={order.length < 2 || busy} onClick={() => change(shuffle(order))}>Shuffle</button>}>
          <p className="za-note">Drag tracks or use the arrows. Saving an active playlist updates the upcoming tracks.</p>
          {order.map((id, i) => <div key={i} draggable={!busy} className="za-item za-order"
            onDragStart={e => { setDrag(i); e.dataTransfer.setData('text/plain', String(i)) }}
            onDragOver={e => e.preventDefault()} onDragEnd={() => setDrag(null)}
            onDrop={e => { e.preventDefault(); if (drag !== null) change(move(order, drag, i)); setDrag(null) }}>
            <span>{i + 1}</span><strong>{library.get(id)?.title || 'Track ' + id}</strong>
            <div className="za-actions">
              <button aria-label={'Move track ' + (i + 1) + ' up'} disabled={!i || busy} onClick={() => change(move(order, i, i - 1))}>↑</button>
              <button aria-label={'Move track ' + (i + 1) + ' down'} disabled={i === order.length - 1 || busy} onClick={() => change(move(order, i, i + 1))}>↓</button>
              <button aria-label={'Remove track ' + (i + 1)} disabled={busy} onClick={() => change(order.filter((_, n) => n !== i))}>×</button>
            </div>
          </div>)}
          <button className="za-primary" disabled={!dirty || busy} onClick={() =>
            act(async () => open(await api('playlists/' + selected.id + '/tracks', 'PUT', { track_ids: order })), 'Order saved')}>Save order</button>
        </Panel>
        <Panel title="Add tracks">
          <input type="search" placeholder="Search library" aria-label="Search library" value={search} onChange={e => setSearch(e.target.value)} />
          {!matches.length && <Empty>No tracks found.</Empty>}
          {matches.map(t => <div className="za-item" key={t.id}>
            <div><strong>{t.title}</strong><small>{t.artist}</small></div>
            <button disabled={busy || order.length >= 1000} onClick={() => change([...order, t.id])}>＋ Add</button>
          </div>)}
        </Panel>
      </div>
    </>}
  </div>
}
