import { clientApi } from './client';
import type {
  DonneesMouvement,
  DonneesStock,
  DonneesVente,
  MouvementStock,
  Stock,
  Vente,
} from '../types/stock';

async function listerStocks(): Promise<{
  stocks: Stock[];
  alertes: number;
}> {
  const { data } = await clientApi.get<{ stocks: Stock[]; alertes: number }>(
    '/stock/stocks',
  );
  return data;
}

async function listerAlertes(): Promise<Stock[]> {
  const { data } = await clientApi.get<{ alertes: Stock[] }>(
    '/stock/stocks/alertes',
  );
  return data.alertes;
}

async function modifierStock(
  id: string,
  donnees: DonneesStock,
): Promise<Stock> {
  const { data } = await clientApi.put<{ stock: Stock }>(
    `/stock/stocks/${id}`,
    donnees,
  );
  return data.stock;
}

async function enregistrerMouvement(
  id: string,
  donnees: DonneesMouvement,
): Promise<{ stock: Stock; mouvement: MouvementStock }> {
  const { data } = await clientApi.post<{
    stock: Stock;
    mouvement: MouvementStock;
  }>(`/stock/stocks/${id}/mouvements`, donnees);
  return data;
}

async function listerVentes(): Promise<Vente[]> {
  const { data } = await clientApi.get<{ ventes: Vente[] }>('/stock/ventes');
  return data.ventes;
}

async function detailVente(id: string): Promise<Vente> {
  const { data } = await clientApi.get<{ vente: Vente }>(
    `/stock/ventes/${id}`,
  );
  return data.vente;
}

async function creerVente(donnees: DonneesVente): Promise<Vente> {
  const { data } = await clientApi.post<{ vente: Vente }>(
    '/stock/ventes',
    donnees,
  );
  return data.vente;
}

async function confirmerVente(id: string): Promise<Vente> {
  const { data } = await clientApi.post<{ vente: Vente }>(
    `/stock/ventes/${id}/confirmer`,
  );
  return data.vente;
}

async function annulerVente(id: string): Promise<Vente> {
  const { data } = await clientApi.post<{ vente: Vente }>(
    `/stock/ventes/${id}/annuler`,
  );
  return data.vente;
}

export const stockApi = {
  listerStocks,
  listerAlertes,
  modifierStock,
  enregistrerMouvement,
  listerVentes,
  detailVente,
  creerVente,
  confirmerVente,
  annulerVente,
};
