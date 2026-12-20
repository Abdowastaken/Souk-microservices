import { Suspense, lazy } from 'react';
import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import { AppLayout } from './components/AppLayout';
import { RouteProtegee } from './components/ProtectedRoute';
import { Chargement } from './components/ui';
import { ROLES_AVEC_ESPACE } from './config/acces';
import { AuthProvider } from './context/AuthContext';
import { PanierProvider } from './context/PanierContext';
import { ToastProvider } from './context/ToastContext';
import { TempsReelProvider } from './realtime/TempsReelContext';
import { LandingPage } from './pages/public/LandingPage';
import { LoginPage } from './pages/LoginPage';
import { RegisterPage } from './pages/RegisterPage';

const enDefaut = (chargeur, nom) => lazy(() => chargeur().then((module) => ({ default: module[nom] })));

const CataloguePage = enDefaut(() => import('./pages/public/CataloguePage'), 'CataloguePage');
const ProduitPage = enDefaut(() => import('./pages/public/ProduitPage'), 'ProduitPage');
const AdminPage = enDefaut(() => import('./pages/admin/AdminPage'), 'AdminPage');
const ResponsablePage = enDefaut(() => import('./pages/responsable/ResponsablePage'), 'ResponsablePage');
const MarchandPage = enDefaut(() => import('./pages/marchand/MarchandPage'), 'MarchandPage');
const FournisseurPage = enDefaut(() => import('./pages/fournisseur/FournisseurPage'), 'FournisseurPage');
const ClientPage = enDefaut(() => import('./pages/client/ClientPage'), 'ClientPage');
const LivreurPage = enDefaut(() => import('./pages/livreur/LivreurPage'), 'LivreurPage');

const ESPACES = [
  ['admin', AdminPage],
  ['responsable', ResponsablePage],
  ['marchand', MarchandPage],
  ['fournisseur', FournisseurPage],
  ['client', ClientPage],
  ['livreur', LivreurPage],
];

/**
 * Arborescence de navigation et gardes de rôle.
 * La logique réseau vit dans src/api et src/hooks, jamais ici.
 * Chaque espace expose ses sections dans l'URL : /admin/marches, /client/profil…
 */
export default function App() {
  return (
    <BrowserRouter>
      <AuthProvider>
        <ToastProvider>
          {/* Notifications temps réel (client, livreur, marchand) : un seul canal privé. */}
          <TempsReelProvider>
          {/* Panier du client (repris de b70cf22) : chargé seulement pour le rôle client. */}
          <PanierProvider>
            <Suspense
              fallback={
                <div className="flex min-h-screen items-center justify-center">
                  <Chargement />
                </div>
              }
            >
              <Routes>
                <Route path="/" element={<LandingPage />} />
                <Route path="/login" element={<LoginPage />} />
                <Route path="/register" element={<RegisterPage />} />
                <Route path="/catalogue" element={<CataloguePage />} />
                <Route path="/catalogue/:produitId" element={<ProduitPage />} />

                <Route element={<RouteProtegee roles={ROLES_AVEC_ESPACE} />}>
                  <Route element={<AppLayout />}>
                    {ESPACES.map(([role, Page]) => (
                      <Route key={role} path={`/${role}`} element={<RouteProtegee roles={[role]} />}>
                        <Route index element={<Page />} />
                        <Route path=":section" element={<Page />} />
                        {/* Sous-page d'une section : /client/commandes/12, /client/achats/3… */}
                        <Route path=":section/:id" element={<Page />} />
                      </Route>
                    ))}
                  </Route>
                </Route>

                <Route path="*" element={<Navigate to="/" replace />} />
              </Routes>
            </Suspense>
          </PanierProvider>
          </TempsReelProvider>
        </ToastProvider>
      </AuthProvider>
    </BrowserRouter>
  );
}
