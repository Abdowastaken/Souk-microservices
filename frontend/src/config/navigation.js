import {
  AlertOctagon,
  Banknote,
  Bike,
  ClipboardList,
  KeyRound,
  LayoutDashboard,
  Package,
  Scale,
  ShieldCheck,
  ShoppingBag,
  ShoppingBasket,
  ShoppingCart,
  Store,
  Tags,
  Truck,
  UserRound,
  Users,
  Warehouse,
  Wallet,
} from 'lucide-react';
import { SECTIONS_PAR_ROLE } from '../i18n/textes';

/** Icône de chaque section de la barre latérale. */
const ICONES = {
  dashboard: LayoutDashboard,
  marches: Store,
  responsables: ShieldCheck,
  fournisseurs: Truck,
  livreurs: Bike,
  utilisateurs: Users,
  regles: Scale,
  boutiques: Warehouse,
  loyers: Wallet,
  litiges: AlertOctagon,
  strikes: AlertOctagon,
  offres: Tags,
  commandes: ClipboardList,
  'commandes-clients': ShoppingBag,
  achats: ShoppingBasket,
  panier: ShoppingCart,
  caisse: Banknote,
  stocks: Package,
  profil: UserRound,
  securite: KeyRound,
  donnees: ShieldCheck,
  statut: Bike,
};

export const ICONE_CATALOGUE = ShoppingBasket;

/** Sections d'un rôle : [{ cle, libelle, icone }]. La première est l'accueil. */
export function sectionsDuRole(role) {
  return (SECTIONS_PAR_ROLE[role] ?? []).map(([cle, libelle]) => ({ cle, libelle, icone: ICONES[cle] }));
}

export function sectionActive(role, section) {
  const sections = sectionsDuRole(role);

  return sections.find((s) => s.cle === section) ?? sections[0];
}
