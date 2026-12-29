import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import '@fontsource-variable/outfit'
import './index.css'

const admin = /^\/admin\/?$/.test(window.location.pathname)
const { default: App } = await (admin ? import('./admin/Admin.jsx') : import('./App.jsx'))
if (admin) document.title = 'ZIKI Radio — Admin'

createRoot(document.getElementById('root')).render(
  <StrictMode>
    <App />
  </StrictMode>,
)
