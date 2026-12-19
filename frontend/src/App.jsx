import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import { AppLayout } from './components/AppLayout';
import { RouteProtegee } from './components/ProtectedRoute';
import { AuthProvider } from './context/AuthContext';
import { LandingPage } from './pages/public/LandingPage';
import { LoginPage } from './pages/LoginPage';
import { RegisterPage } from './pages/RegisterPage';
import { AdminPage } from './pages/admin/AdminPage';
import { FournisseurPage } from './pages/fournisseur/FournisseurPage';
import { LivreurPage } from './pages/livreur/LivreurPage';
import { MarchandPage } from './pages/marchand/MarchandPage';
import { ResponsablePage } from './pages/responsable/ResponsablePage';

/**
 * Arborescence de navigation et gardes de rôle.
 * La logique réseau vit dans src/api et src/hooks, jamais ici.
 */
export default function App() {
  return (
    <BrowserRouter>
      <AuthProvider>
        <Routes>
          <Route path="/login" element={<LoginPage />} />
          <Route path="/register" element={<RegisterPage />} />
          <Route path="/" element={<LandingPage />} />

          <Route
            element={
              <RouteProtegee
                roles={['admin', 'responsable', 'marchand', 'fournisseur', 'livreur']}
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

              <Route
                path="/livreur"
                element={<RouteProtegee roles={['livreur']} />}
              >
                <Route index element={<LivreurPage />} />
              </Route>
            </Route>
          </Route>

          <Route path="*" element={<Navigate to="/" replace />} />
        </Routes>
      </AuthProvider>
    </BrowserRouter>
  );
}
