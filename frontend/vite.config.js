import react from '@vitejs/plugin-react'
import { defineConfig } from 'vite'

function isLocal(request) {
  return ['::1', '127.0.0.1', '::ffff:127.0.0.1'].includes(request.socket.remoteAddress)
    && /^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/i.test(request.headers.host || '')
}

function guardAdmin(server) {
  server.middlewares.use('/admin', (request, response, next) => {
    if (!isLocal(request)) {
      response.writeHead(403)
      response.end()
      return
    }
    response.setHeader('Content-Security-Policy', "frame-ancestors 'none'; base-uri 'none'; object-src 'none'")
    response.setHeader('Referrer-Policy', 'no-referrer')
    response.setHeader('Cache-Control', 'no-store')
    next()
  })
}

export default defineConfig({
  plugins: [react(), { name: 'local-admin', configureServer: guardAdmin, configurePreviewServer: guardAdmin }],
  server: {
    // A phone connecting to an authorized Vite host cannot use the PC's loopback.
    proxy: {
      '^/api/': {
        target: 'http://127.0.0.1:8081',
        // Preserve Host and Origin for PHP's same-origin checks. Never relay LAN requests.
        changeOrigin: false,
        bypass(request, response) {
          if (!isLocal(request)) {
            response.statusCode = 403
            return false
          }
        },
      },
      '^/radio/(live\\.mp3|status-json\\.xsl)$': {
        target: 'http://127.0.0.1:8000',
        changeOrigin: true,
        rewrite: (path) => path.slice('/radio'.length),
        bypass(request) {
          if (request.method !== 'GET') return false
        },
      },
    },
  },
})
