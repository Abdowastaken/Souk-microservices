import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import { AppLayout } from './components/AppLayout';
import { RouteProtegee } from './components/ProtectedRoute';
import { AuthProvider } from './context/AuthContext';
import { PanierProvider } from './context/PanierContext';
import { LandingPage } from './pages/public/LandingPage';
import { LoginPage } from './pages/LoginPage';
import { RegisterPage } from './pages/RegisterPage';
import { AdminPage } from './pages/admin/AdminPage';
import { FournisseurPage } from './pages/fournisseur/FournisseurPage';
import { MarchandPage } from './pages/marchand/MarchandPage';
import { ResponsablePage } from './pages/responsable/ResponsablePage';
import { DetailCommandeClientPage } from './pages/client/DetailCommandeClientPage';
import { HistoriqueCommandesPage } from './pages/client/HistoriqueCommandesPage';
import { PanierPage } from './pages/client/PanierPage';
import { ValidationCommandePage } from './pages/client/ValidationCommandePage';

/**
 * Arborescence de navigation et gardes de rôle.
 * La logique réseau vit dans src/api et src/hooks, jamais ici.
 */
export default function App() {
  return (
    <BrowserRouter>
      <AuthProvider>
        <PanierProvider>
        <Routes>
          <Route path="/login" element={<LoginPage />} />
          <Route path="/register" element={<RegisterPage />} />
          <Route path="/" element={<LandingPage />} />

          <Route
            element={
              <RouteProtegee
                roles={['admin', 'responsable', 'marchand', 'fournisseur']}
              />
            }
          >
            <Route element={<AppLayout />}>
              <Route path="/admin" element={<RouteProtegee roles={['admin']} />}>
                <Route index element={<AdminPage />} />
              </Route>

              <Route
                path="/responsable"
                element={<RouteProtegee roles={['responsable']} />}
              >
                <Route index element={<ResponsablePage />} />
              </Route>

              <Route
                path="/marchand"
                element={<RouteProtegee roles={['marchand']} />}
              >
                <Route index element={<MarchandPage />} />
              </Route>

              <Route
                path="/fournisseur"
                element={<RouteProtegee roles={['fournisseur']} />}
              >
                <Route index element={<FournisseurPage />} />
              </Route>
            </Route>
          </Route>

          {/* Espace client : panier, tunnel de validation et historique (SOUK-38/39). */}
          <Route element={<RouteProtegee roles={['client']} />}>
            <Route element={<AppLayout />}>
              <Route path="/client/panier" element={<PanierPage />} />
              <Route path="/client/commander" element={<ValidationCommandePage />} />
              <Route path="/client/commandes" element={<HistoriqueCommandesPage />} />
              <Route path="/client/commandes/:id" element={<DetailCommandeClientPage />} />
            </Route>
          </Route>

          <Route path="*" element={<Navigate to="/" replace />} />
        </Routes>
        </PanierProvider>
      </AuthProvider>
    </BrowserRouter>
  );
}
