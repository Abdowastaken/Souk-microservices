import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';

// Le frontend ne connaît qu'une seule origine : la gateway Nginx.
// En dev direct sur :5173, Vite relaie /api vers la gateway.
const cibleApi = process.env.VITE_PROXY_TARGET ?? 'http://localhost:8080';

/** Bibliothèques chargées seulement avec les tableaux de bord (recharts et ses dépendances). */
const DEPENDANCES_GRAPHIQUES = /node_modules\/(recharts|d3-[a-z-]+|victory-vendor|internmap|decimal\.js-light|es-toolkit|@reduxjs|redux|redux-thunk|immer|reselect|eventemitter3|tiny-invariant|use-sync-external-store)\//;

export default defineConfig({
  plugins: [react(), tailwindcss()],
  // Pré-optimisées au démarrage du serveur de dev : découvertes plus tard
  // (pages chargées à la demande), elles forceraient un rechargement et une
  // seconde copie de React dans la page.
  optimizeDeps: {
    include: ['leaflet', 'react-leaflet', 'laravel-echo', 'pusher-js'],
  },
  build: {
    rollupOptions: {
      output: {
        manualChunks(id) {
          if (DEPENDANCES_GRAPHIQUES.test(id.replaceAll('\\', '/'))) {
            return 'graphiques';
          }
          if (/node_modules\/(react|react-dom|react-router|react-router-dom|scheduler)\//.test(id.replaceAll('\\', '/'))) {
            return 'react';
          }

          return undefined;
        },
      },
    },
  },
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
      // Reverb (WebSocket temps réel) : même chemin que la gateway (/ws/app/...).
      '/ws': {
        target: cibleApi,
        changeOrigin: true,
        ws: true,
      },
    },
  },
});
