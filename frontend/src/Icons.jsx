const paths = {
  music: 'M9 17V5l12-2v12M9 17a3.5 3 0 1 1-7 0 3.5 3 0 1 1 7 0m12-2a3.5 3 0 1 1-7 0 3.5 3 0 1 1 7 0M9 9l12-2',
  calendar: 'M4 5h16v16H4zM8 3v4m8-4v4M4 10h16m-12 5h3m3 0h2',
  history: 'M3 10a9 9 0 1 1 1 7M3 4v6h6m3-3v6l4 2',
  server: 'M3 3h18v7H3zM3 14h18v7H3zM7 6.5h.5m-.5 11h.5',
  radio: 'M8 6a8 8 0 0 0 0 12m8-12a8 8 0 0 1 0 12M5 3a12 12 0 0 0 0 18M19 3a12 12 0 0 1 0 18M12 14v7M14 12a2 2 0 1 1-4 0 2 2 0 1 1 4 0',
  queue: 'M3 5h17M3 10h10M3 15h5m10 2V9l4 1.5M18 17a3.5 3 0 1 1-7 0 3.5 3 0 1 1 7 0',
  stats: 'M4 20v-7h2v7zm7 0V4h2v16zm7 0V9h2v11z',
  info: 'M22 12A10 10 0 1 1 2 12a10 10 0 1 1 20 0M11 11h1v6m-1 0h2M12 7v.3',
  menu: 'M4 6h16M4 12h16M4 18h16',
  close: 'm5 5 14 14M5 19 19 5',
  headphones: 'M3 15v-3a9 9 0 0 1 18 0v3m-18 0a2 2 0 0 1 2-2h2v8H5a2 2 0 0 1-2-2zm18 0a2 2 0 0 0-2-2h-2v8h2a2 2 0 0 0 2-2z',
  play: 'M6 4.4c0-1.3 1.2-2 2.4-1.3l12 7.6c1 .6 1 2 0 2.6l-12 7.6c-1.2.7-2.4 0-2.4-1.3z',
  pause: 'M5 4Q5 3 6 3h3q1 0 1 1v16q0 1-1 1H6q-1 0-1-1zm9 0q0-1 1-1h3q1 0 1 1v16q0 1-1 1h-3q-1 0-1-1z',
  sound: 'M2 9h4l5-5v16l-5-5H2zm13-1a6 6 0 0 1 0 8m3-11a10 10 0 0 1 0 14',
  muted: 'M2 9h4l5-5v16l-5-5H2zm14 0 6 6m0-6-6 6',
}

export function Icon({ name, size = 22 }) {
  const solid = name === 'play' || name === 'pause'
  return (
    <svg aria-hidden="true" width={size} height={size} viewBox="0 0 24 24"
      fill={solid ? 'currentColor' : 'none'} stroke={solid ? 'none' : 'currentColor'}
      strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round">
      <path d={paths[name]} />
    </svg>
  )
}

export function Logo() {
  return (
    <svg aria-hidden="true" className="logo" viewBox="0 0 160 46" fill="currentColor">
      <path d="M4 19v8m9-15v22m9-29v36m9-28v20m9-14v8" stroke="var(--lime)"
        strokeWidth="6" strokeLinecap="round" />
      <path transform="skewX(-11)" d="M55 6h33v8L69 32h18v9H53v-8l19-18H55zM92 6h11v35H92zM108 6h11v13l12-13h13l-16 17 15 18h-14l-10-14v14h-11zM147 6h11v35h-11z" />
    </svg>
  )
}
