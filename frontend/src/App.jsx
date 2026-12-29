import { useRef, useState } from 'react'
import { Icon, Logo } from './Icons'
import RadioPlayer, { PlayButton } from './RadioPlayer'
import usePlayer from './radio/usePlayer'
import useStation from './radio/useStation'
import './App.css'

const statuses = {
  checking: { badge: 'Checking', label: 'Checking' },
  live: { badge: 'On Air', label: 'Online' },
  offline: { badge: 'Off Air', label: 'Offline' },
  unknown: { badge: 'Status unavailable', label: 'Unknown' },
}

const navigation = [
  ['on-air', 'radio', 'On Air'],
  ['up-next', 'queue', 'Up Next'],
  ['stats', 'stats', 'Live Stats'],
  ['about', 'info', 'About'],
]

function Sidebar({ close }) {
  return (
    <div className="rail">
      <a className="brand" href="#on-air" onClick={close} aria-label="ZIKI Online Radio">
        <Logo />
        <span>Online Radio</span>
      </a>
      {close && <button className="round close" aria-label="Close navigation" onClick={close}><Icon name="close" /></button>}
      <nav aria-label="Station">
        {navigation.map(([id, icon, label]) => (
          <a key={id} href={'#' + id} onClick={close}><Icon name={icon} size={24} />{label}</a>
        ))}
      </nav>
      <div className="signature" aria-hidden="true">
        <span>Just<br />tune in.</span>
        <svg viewBox="0 0 260 150" fill="none">
          {Array.from({ length: 22 }, (_, i) => (
            <path key={i} d={`M-5 ${60 + i * 2}C86 ${140 - i * 4} 113 ${-60 + i * 6} 270 ${68 + i * 4}`} />
          ))}
        </svg>
      </div>
    </div>
  )
}

function Header({ station, collapsed, setCollapsed }) {
  const menu = useRef(null)
  return (
    <header>
      <a className="mobile-logo" href="#on-air" aria-label="ZIKI Radio"><Logo /></a>
      <span className="header-name"><span className="dot" />ZIKI Radio</span>
      <div className="station-status" role="status">
        <span className="dot" />{station.status === 'live' ? 'Live now' : station.badge}
      </div>
      <button className="round desktop-toggle" onClick={() => setCollapsed(!collapsed)}
        aria-label="Toggle navigation" aria-expanded={!collapsed}><Icon name="menu" /></button>
      <button className="round mobile-toggle" onClick={() => menu.current.showModal()}
        aria-label="Open navigation" aria-haspopup="dialog"><Icon name="menu" /></button>
      <dialog ref={menu} aria-label="Station navigation"
        onClick={(event) => { if (event.target === menu.current) menu.current.close() }}>
        <Sidebar close={() => menu.current.close()} />
      </dialog>
    </header>
  )
}

function UpNext({ tracks = [] }) {
  return (
    <section className="panel upcoming" id="up-next" aria-labelledby="next-title">
      <h2 id="next-title">Up Next</h2>
      {tracks.length ? <ol className="live-queue">
        {tracks.slice(0, 4).map((item, i) => <li key={i}>
          <span>{String(i + 1).padStart(2, '0')}</span>
          <div><strong title={item.title}>{item.title}</strong>
            {item.artist && <small>{item.artist}</small>}
          </div>
        </li>)}
      </ol> : <div className="empty-queue">
        <div className="queue-art" aria-hidden="true"><Icon name="queue" size={38} /></div>
        <strong>No tracks announced</strong>
        <p>Upcoming songs will appear here when available.</p>
      </div>}
    </section>
  )
}

function LiveStats({ station }) {
  return (
    <section className="panel stats" id="stats" aria-labelledby="stats-title">
      <h2 id="stats-title"><Icon name="stats" size={20} />Live Stats</h2>
      <dl>
        <div>
          <dt><Icon name="headphones" size={24} />{station.listeners === 1 ? 'Listener' : 'Listeners'}</dt>
          <dd>{station.listeners?.toLocaleString() ?? <span aria-label="Unavailable">—</span>}</dd>
        </div>
        <div>
          <dt><Icon name="radio" size={24} />Broadcasting</dt>
          <dd>{station.label}</dd>
        </div>
      </dl>
    </section>
  )
}

export default function App() {
  const [collapsed, setCollapsed] = useState(false)
  const player = usePlayer()
  const data = useStation()
  const station = { ...data, ...statuses[data.status] }

  return (
    <div className={collapsed ? 'app collapsed' : 'app'} data-live={station.status === 'live'}>
      <aside><Sidebar /></aside>
      <div className="workspace">
        <Header station={station} collapsed={collapsed} setCollapsed={setCollapsed} />
        <main>
          <RadioPlayer station={station} player={player} />
          <UpNext tracks={station.upcoming} />
          <LiveStats station={station} />
          <section className="banner" id="about" aria-labelledby="about-title">
            <div>
              <p>About ZIKI</p>
              <h2 id="about-title">Just tune in.</h2>
              <span>Free community radio, founded by DJ DX.</span>
            </div>
            <PlayButton player={player} showText />
          </section>
        </main>
      </div>
    </div>
  )
}
