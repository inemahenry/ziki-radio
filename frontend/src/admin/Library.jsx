import { useRef, useState } from 'react'
import { api } from './api.js'
import { Panel, Empty } from './Shared.jsx'
import { duration, types } from './helpers.js'

function Upload({ act, busy, limit }) {
  const [results, setResults] = useState([])
  const [type, setType] = useState('song')
  const picker = useRef(null)
  function submit(input) {
    const files = Array.from(input)
    if (!files.length || busy) return
    setResults(files.map(file => ({ name: file.name, message: 'Queued' })))
    function status(index, message, failed = false) {
      setResults(old => old.map((file, i) => index === i ? { ...file, message, failed } : file))
    }
    act(async () => {
      for (const [i, file] of files.entries()) {
        if (file.size > limit) { status(i, 'Exceeds upload limit', true); continue }
        const form = new FormData()
        form.append('audio', file)
        form.append('type', type)
        status(i, 'Uploading…')
        try {
          const saved = await api('tracks/upload', 'POST', form)
          status(i, 'Added · ' + saved.title)
        } catch (error) {
          status(i, error.message, true)
          if (error.expired) break
        }
      }
    })
  }
  return <Panel title="Add audio" action={<select aria-label="Upload type" disabled={busy} value={type} onChange={e => setType(e.target.value)}>
    {Object.entries(types).map(([id, name]) => <option key={id} value={id}>{name}</option>)}
  </select>}>
    <input type="file" multiple hidden accept=".mp3,.flac,.wav,.aac,.m4a,.ogg" ref={picker}
      onChange={e => { submit(e.target.files); e.target.value = '' }} />
    <button className="za-drop" disabled={busy || !limit} onClick={() => picker.current.click()}
      onDragOver={e => e.preventDefault()} onDrop={e => { e.preventDefault(); submit(e.dataTransfer.files) }}>
      <strong>＋ Choose files or drop them here</strong>
      <small>MP3, FLAC, WAV, AAC, M4A or OGG · {limit ? Math.floor(limit / 1048576) : '—'} MB each</small>
    </button>
    <p className="za-note">Tags are read automatically. New tracks join the library rotation unless a playlist is selected.</p>
    <div aria-live="polite">{results.map((row, i) => <div className="za-item" key={i}>
      <span>{row.name}</span><small className={row.failed ? 'za-danger' : ''}>{row.message}</small>
    </div>)}</div>
  </Panel>
}

function Editor({ track, genres, close, act, busy }) {
  function save(event) {
    event.preventDefault()
    const values = Object.fromEntries(new FormData(event.currentTarget))
    act(async () => {
      await api('tracks/' + track.id, 'PATCH', {
        title: values.title, artist: values.artist.trim() || null, genre_id: Number(values.genre_id) || null,
      })
      close()
    }, 'Track saved')
  }
  return <form className="za-form za-editor" onSubmit={save}>
    <label>Title<input name="title" defaultValue={track.title} required maxLength={200} /></label>
    <label>Artist<input name="artist" defaultValue={track.artist || ''} maxLength={200} /></label>
    <label>Genre<select name="genre_id" defaultValue={track.genre_id || ''}>
      <option value="">Unassigned</option>
      {genres.map(g => <option value={g.id} key={g.id}>{g.name}</option>)}
    </select></label>
    <div className="za-actions"><button className="za-primary" disabled={busy}>Save</button><button type="button" onClick={close}>Cancel</button></div>
  </form>
}

export default function Library({ tracks, genres, act, busy, overview }) {
  const [filter, setFilter] = useState('')
  const [search, setSearch] = useState('')
  const [editing, setEditing] = useState(null)
  const [preview, setPreview] = useState(null)
  const [previewError, setPreviewError] = useState(false)
  const names = new Map(genres.map(g => [g.id, g.name]))
  const rows = tracks.filter(t => (!filter || t.type === filter) &&
    [t.title, t.artist, names.get(t.genre_id)].join(' ').toLowerCase().includes(search.toLowerCase()))
  const selected = tracks.find(t => t.id === preview)

  function remove(track) {
    const managed = track.file_path.startsWith('uploads/')
    const action = managed ? 'Move this uploaded file to private trash?' : 'Remove this record? The original audio will stay on disk.'
    if (!window.confirm(track.title + '\n' + action)) return
    if (preview === track.id) setPreview(null)
    act(() => api('tracks/' + track.id, 'DELETE'), managed ? 'Moved to trash' : 'Record removed')
  }

  return <div className="za-stack">
    <Upload busy={busy} act={act} limit={overview?.server.upload_limit} />
    <Panel title="Audio library" action={<span className="za-count">{rows.length} tracks</span>}>
      <div className="za-tools">
        <input type="search" aria-label="Search library" placeholder="Search title, artist or genre" value={search} onChange={e => setSearch(e.target.value)} />
        <select value={filter} aria-label="Filter by type" onChange={e => setFilter(e.target.value)}>
          <option value="">All audio</option>
          {Object.entries(types).map(([id, name]) => <option key={id} value={id}>{name}</option>)}
        </select>
        <form className="za-actions" onSubmit={e => {
          e.preventDefault()
          const form = e.currentTarget
          const name = form.elements.namedItem('genre').value
          act(async () => { await api('genres', 'POST', { name }); form.reset() }, 'Genre added')
        }}>
          <input name="genre" placeholder="New genre" aria-label="New genre" maxLength={100} required />
          <button disabled={busy}>Add genre</button>
        </form>
      </div>
      {selected && <div className="za-preview">
        <strong>{selected.title}</strong>
        <audio controls autoPlay key={selected.id} src={'/api/tracks/' + selected.id + '/preview'} onError={() => setPreviewError(true)} />
        <button onClick={() => setPreview(null)}>Close</button>
        {previewError && <small role="alert">Preview unavailable. Check your session and browser audio support.</small>}
      </div>}
      {!rows.length && <Empty>{tracks.length ? 'No matches.' : 'Your library is empty. Add files above to get started.'}</Empty>}
      {rows.map(t => <article key={t.id} className="za-record">
        <div className="za-item">
          <div className="za-track"><strong>{t.title}</strong><small>{[t.artist, names.get(t.genre_id), types[t.type], duration(t.duration_seconds)].filter(Boolean).join(' · ')}</small></div>
          <div className="za-actions">
            <button onClick={() => { setPreviewError(false); setPreview(t.id) }}>Preview</button>
            <button onClick={() => setEditing(t.id)}>Edit</button>
            <button className="za-danger" disabled={busy} onClick={() => remove(t)}>Delete</button>
          </div>
        </div>
        {editing === t.id && <Editor track={t} genres={genres} busy={busy} close={() => setEditing(null)} act={act} />}
      </article>)}
    </Panel>
  </div>
}
