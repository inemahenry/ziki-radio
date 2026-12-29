import { useEffect, useState } from 'react'
import { Logo } from '../Icons.jsx'
import { api, session } from './api.js'
import './admin.css'

export function Login({ onLogin, setup, message }) {
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)

  async function submit(event) {
    event.preventDefault()
    setBusy(true)
    setError('')
    const data = Object.fromEntries(new FormData(event.currentTarget))
    try {
      await session()
      const result = await api('auth/login', 'POST', data)
      onLogin(result.administrator)
    } catch (e) {
      setError(e.message)
    } finally {
      setBusy(false)
    }
  }

  return (
    <main className="za-login">
      <div className="za-studio">
        <Logo />
        <div><span className="za-kicker">ZIKI Radio</span><h1>Just tune in.</h1></div>
      </div>
      <div className="za-auth">
        <form onSubmit={submit}>
          <span className="za-kicker">Station administration</span>
          <h2>Sign in</h2>
          <p>Use your ZIKI administrator account.</p>
          <label>Username<input name="username" autoComplete="username" required maxLength={64} /></label>
          <label>Password<input type="password" name="password" autoComplete="current-password" required /></label>
          {(error || message) && <div className="za-warning" role="alert">{error || message}</div>}
          <button className="za-primary" disabled={busy}>{busy ? 'Signing in…' : 'Sign in →'}</button>
          {setup && <section className="za-setup">
            <strong>No administrator has been created.</strong>
            <p>Open PowerShell in your ZIKI project. Follow the first-account steps in <code>docs/phase-7.md</code>, then sign in here.</p>
          </section>}
          <a href="/">← Back to live radio</a>
        </form>
      </div>
    </main>
  )
}

export default function Admin() {
  const [user, setUser] = useState(undefined)
  const [setup, setSetup] = useState(false)
  const [message, setMessage] = useState('')
  const [Dashboard, setDashboard] = useState(null)

  useEffect(() => {
    let active = true
    session().then(result => {
      if (!active) return
      setSetup(result.setup_required)
      setUser(result.administrator)
    }).catch(e => {
      if (active) { setUser(null); setMessage(e.message) }
    })
    const lock = () => { setUser(null); setMessage('Your session ended. Sign in again.') }
    window.addEventListener('ziki-session-ended', lock)
    return () => {
      active = false
      window.removeEventListener('ziki-session-ended', lock)
    }
  }, [])

  useEffect(() => {
    if (user) import('./Dashboard.jsx').then(module => setDashboard(() => module.default))
  }, [user])

  async function logout() {
    try {
      await api('auth/logout', 'POST')
      setMessage('')
      setSetup(false)
    } catch {
      setMessage('Could not confirm server logout. Close this browser session.')
    } finally {
      setUser(null)
    }
  }

  return <div className="za">
    {user === undefined || (user && !Dashboard) ? <p role="status">Loading station…</p>
      : user ? <Dashboard user={user} logout={logout} />
        : <Login setup={setup} message={message} onLogin={setUser} />}
  </div>
}
