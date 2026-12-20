import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import '@fontsource-variable/inter';
import '@fontsource-variable/fraunces';
import './index.css';
import App from './App';

const racine = document.getElementById('root');

if (!racine) {
  throw new Error("L'élément #root est introuvable dans index.html.");
}

createRoot(racine).render(
  <StrictMode>
    <App />
  </StrictMode>,
);
