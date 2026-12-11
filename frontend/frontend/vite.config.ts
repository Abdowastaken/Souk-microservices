import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';

// Le frontend ne connaît qu'une seule origine : la gateway Nginx.
// En dev direct sur :5173, Vite relaie /api vers la gateway.
const cibleApi = process.env.VITE_PROXY_TARGET ?? 'http://localhost:8080';

export default defineConfig({
  plugins: [react(), tailwindcss()],
  server: {
    host: '0.0.0.0',
    port: 5173,
    strictPort: true,
    allowedHosts: true,
    // Le HMR reste joignable quand la page est servie via la gateway (:8080).
    hmr: {
      clientPort: Number(process.env.VITE_HMR_PORT ?? 5173),
    },
    // Rechargement fiable sur les montages de volume Windows/Docker.
    watch: {
      usePolling: true,
      interval: 300,
    },
    proxy: {
      '/api': {
        target: cibleApi,
        changeOrigin: true,
      },
    },
  },
});
