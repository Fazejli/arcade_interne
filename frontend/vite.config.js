import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'

// Le backend tourne dans Docker derrière nginx en HTTPS auto-signé en local
// (voir srcs/nginx/docker-entrypoint.d/). On proxie /api et /files pour que
// le navigateur ne voie qu'une seule origine (pas de CORS à gérer) et pour
// accepter ce certificat auto-signé côté proxy Vite (secure: false).
export default defineConfig({
  plugins: [react()],
  server: {
    proxy: {
      '/api': { target: 'https://localhost', changeOrigin: true, secure: false },
      '/files': { target: 'https://localhost', changeOrigin: true, secure: false },
      '/images': { target: 'https://localhost', changeOrigin: true, secure: false },
    },
  },
})
