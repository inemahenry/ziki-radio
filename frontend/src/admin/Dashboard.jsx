import { useEffect, useState } from 'react'
import { Logo, Icon } from '../Icons.jsx'
import { all, api } from './api.js'
import { Controls, Empty, Server, Status } from './Shared.jsx'
import { useData } from './useData.js'
import Library from './Library.jsx'
import Playlists from './Playlists.jsx'
import Schedule from './Schedule.jsx'
import { Listeners, Activity } from './Reports.jsx'

const pages = [
  ['overview', 'Overview', 'radio'], ['library', 'Audio library', 'music'],
  ['playlists', 'Playlists', 'queue'], ['schedule', 'Schedule', 'calendar'],
  ['listeners', 'Listeners', 'headphones'], ['activity', 'History & logs', 'history'],
  ['system', 'Server status', 'server'],
]

export function Overview({ data, navigate, ...props }) {
  const { catalog, station } = data
  return <div className="za-stack">
    <section className="za-hero">
      <Status station={station} />
      <h2>{station?.name || 'ZIKI Radio'}</h2>
      <p>{station?.track ? [station.track.title, station.track.artist].filter(Boolean).join(' · ')
        : station?.status === 'live' ? 'Live broadcast · Track details unavailable' : 'No live track information'}</p>
      <div className="za-actions">
        <button className="za-primary" onClick={() => navigate('library')}>＋ Add audio</button>
        <a href="/" target="_blank" rel="noreferrer">Open player ↗</a>
      </div>
    </section>
    <div className="za-metrics">
      <article><Icon name="headphones" />Listening now<strong>{station?.listeners ?? '—'}</strong></article>
      <article><Icon name="music" />Audio tracks<strong>{catalog.tracks}</strong><small>{catalog.mixes} DJ mixes</small></article>
      <article><Icon name="queue" />Playlists<strong>{catalog.playlists}</strong></article>
      <article><Icon name="calendar" />Scheduled slots<strong>{catalog.schedules}</strong></article>
    </div>
    <div className="za-split"><Controls data={data} {...props} /><Server data={data} /></div>
  </div>
}

export default function Dashboard({ user, logout }) {
  const [page, navigate] = useState('overview')
  const [catalog, setCatalog] = useState(null)
  const [catalogError, setCatalogError] = useState('')
  const [version, reload] = useState(0)
  const [busy, setBusy] = useState(false)
  const [notice, setNotice] = useState(null)
  const overview = useData('admin/overview', 2500)
  const data = overview.data

  useEffect(() => {
    const controller = new AbortController()
    const signal = controller.signal
    Promise.all([all('tracks', signal), all('playlists', signal), api('genres', 'GET', undefined, signal)])
      .then(([tracks, playlists, result]) => {
        if (!signal.aborted) { setCatalog({ tracks, playlists, genres: result.genres }); setCatalogError('') }
      })
      .catch(e => { if (!signal.aborted) setCatalogError(e.message) })
    return () => controller.abort()
  }, [version])

  function refresh() {
    reload(v => v + 1)
    overview.refresh()
  }

  async function act(task, message, update = true) {
    if (busy) return
    setBusy(true)
    setNotice(null)
    try {
      await task()
      if (message) setNotice({ message })
      if (update) refresh()
    } catch (e) {
      setNotice({ message: e.message, error: true })
    } finally {
      setBusy(false)
    }
  }

  function go(id) {
    setNotice(null)
    navigate(id)
    window.scrollTo(0, 0)
  }

  const props = { ...catalog, busy, act, overview: data }
  return <div className="za-layout">
    <aside className="za-rail">
      <div className="za-brand"><Logo /><span>Admin</span></div>
      <nav aria-label="Administrator sections">
        {pages.map(([id, label, icon]) => <button key={id} disabled={busy} aria-current={page === id ? 'page' : undefined}
          onClick={() => go(id)}><Icon name={icon} size={20} />{label}</button>)}
      </nav>
      <a className="za-listen" href="/" target="_blank" rel="noreferrer">Listener website ↗</a>
    </aside>
    <div className="za-work">
      <header className="za-top">
        <Status station={data?.station} />
        <span className="za-user">{user.username}</span>
        <button onClick={logout}>Sign out</button>
      </header>
      <main className="za-content">
        <div className="za-row za-heading">
          <div><span className="za-kicker">Station admin</span><h1>{pages.find(p => p[0] === page)[1]}</h1></div>
          <button onClick={refresh} disabled={busy}>↻ Refresh</button>
        </div>
        {(overview.error || catalogError) && <p className="za-warning" role="alert">{overview.error || catalogError}</p>}
        {notice && <div role={notice.error ? 'alert' : 'status'}><button className={notice.error ? 'za-warning' : 'za-notice'} onClick={() => setNotice(null)}>{notice.message} ×</button></div>}
        {busy && <div className="za-progress" role="status">Saving…</div>}
        {!data && !overview.error && <Empty>Checking station…</Empty>}
        {page === 'overview' && data && <Overview data={data} navigate={go} {...props} />}
        {page === 'library' && catalog && <Library {...props} />}
        {page === 'playlists' && catalog && <Playlists {...props} />}
        {page === 'schedule' && catalog && <Schedule {...props} />}
        {page === 'listeners' && <Listeners {...props} station={data?.station} />}
        {page === 'activity' && <Activity />}
        {page === 'system' && data && <div className="za-split"><Server data={data} /><Controls data={data} {...props} /></div>}
      </main>
    </div>
  </div>
}
