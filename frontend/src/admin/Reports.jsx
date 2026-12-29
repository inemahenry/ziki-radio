import { useState } from 'react'
import { api } from './api.js'
import { Empty, Panel } from './Shared.jsx'
import { useData } from './useData.js'
import { timestamp } from './helpers.js'

export function Listeners({ station, act, busy }) {
  const { data, error, refresh } = useData('admin/statistics', 30000)
  const samples = data?.samples ?? []
  const max = Math.max(1, ...samples.map(sample => sample.listeners))
  return <div className="za-stack">
    <div className="za-metrics">
      <article>Listening now<strong>{station?.listeners ?? '—'}</strong></article>
      <article>Icecast peak<strong>{station?.listener_peak ?? '—'}</strong></article>
      <article>24h sample peak<strong>{data?.summary.highest ?? '—'}</strong></article>
      <article>24h sample average<strong>{data?.summary.average ?? '—'}</strong></article>
    </div>
    <Panel title="Listener samples" action={<button disabled={busy || station?.listeners == null}
      onClick={() => act(async () => { await api('admin/sample', 'POST'); refresh() }, 'Listener sample recorded')}>Record sample</button>}>
      <p className="za-note">Last 24 hours · {data?.summary.samples ?? '—'} saved measurements. Each bar is one recorded sample.</p>
      {samples.length > 0 && <div className="za-graph" aria-hidden="true">
        {[...samples].reverse().map(row => <i key={row.sampled_at} style={{ height: (row.listeners / max * 100) + '%' }}
          title={timestamp(row.sampled_at) + ' · ' + row.listeners} />)}
      </div>}
      {!samples.length && <Empty>{error || (data ? 'No samples recorded in the last 24 hours.' : 'Loading…')}</Empty>}
      {samples.map(row => <div className="za-item" key={row.sampled_at}>
        <span>{timestamp(row.sampled_at)}</span><strong>{row.listeners} listening</strong>
      </div>)}
    </Panel>
  </div>
}

export function Activity() {
  const { data, error, refresh } = useData('admin/activity')
  const [view, setView] = useState('history')
  return <Panel title={view === 'history' ? 'Broadcasting history' : 'Icecast system logs'} action={<button onClick={refresh}>Refresh</button>}>
    <div className="za-tabs">
      <button aria-pressed={view === 'history'} onClick={() => setView('history')}>History</button>
      <button aria-pressed={view === 'logs'} onClick={() => setView('logs')}>System logs</button>
    </div>
    {!data ? <Empty>{error || 'Loading…'}</Empty> : view === 'history' ? <>
      {!data.history.length && <Empty>No broadcast records yet.</Empty>}
      {data.history.map((row, i) => <div className="za-item" key={i}>
        <div><strong>{row.title}</strong><small>{[row.artist, row.playlist].filter(Boolean).join(' · ')}</small></div>
        <span>{timestamp(row.started_at)}{row.ended_at && ' – ' + timestamp(row.ended_at)}</span>
      </div>)}
    </> : <>
      <p className="za-note">Recent Icecast events · server local time · sensitive details omitted</p>
      {!data.events?.length && <Empty>{data.events ? 'No recent events.' : 'Icecast log unavailable.'}</Empty>}
      {data.events?.map((row, i) => <div className="za-item za-log" key={i}>
        <time>{row.time}</time><b>{row.level}</b><span>{row.component}</span><strong>{row.message}</strong>
      </div>)}
    </>}
  </Panel>
}
