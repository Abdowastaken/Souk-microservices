import { clientApi } from './client';

async function listerMarches() {
  const { data } = await clientApi.get('/marche/marches');
  return data.marches;
}

/** Public : marchés actifs, pour choisir son marché à l'inscription. */
async function listerMarchesPublics() {
  const { data } = await clientApi.get('/marche/marches/publics');
  return data.marches;
}

async function detailMarche(id) {
  const { data } = await clientApi.get(`/marche/marches/${id}`);
  return data.marche;
}

async function creerMarche(donnees) {
  const { data } = await clientApi.post('/marche/marches', donnees);
  return data.marche;
}

async function modifierMarche(id, donnees) {
  const { data } = await clientApi.put(`/marche/marches/${id}`, donnees);
  return data.marche;
}

async function reglesMarche(id) {
  const { data } = await clientApi.get(`/marche/marches/${id}/regles`);
  return data;
}

async function modifierRegles(id, donnees) {
  const { data } = await clientApi.put(`/marche/marches/${id}/regles`, donnees);
  return data.marche;
}

async function listerAbonnements(marcheId) {
  const { data } = await clientApi.get(
    `/marche/marches/${marcheId}/abonnements`,
  );
  return data.abonnements;
}

async function creerAbonnement(marcheId, donnees) {
  const { data } = await clientApi.post(
    `/marche/marches/${marcheId}/abonnements`,
    donnees,
  );
  return data.abonnement;
}

async function modifierAbonnement(id, donnees) {
  const { data } = await clientApi.put(`/marche/abonnements/${id}`, donnees);
  return data.abonnement;
}

async function listerBoutiques(marcheId) {
  const { data } = await clientApi.get(`/marche/marches/${marcheId}/boutiques`);
  return data.boutiques;
}

async function creerBoutique(marcheId, donnees) {
  const { data } = await clientApi.post(
    `/marche/marches/${marcheId}/boutiques`,
    donnees,
  );
  return data.boutique;
}

async function modifierBoutique(id, donnees) {
  const { data } = await clientApi.put(`/marche/boutiques/${id}`, donnees);
  return data.boutique;
}

async function listerLoyers(marcheId, filtres = {}) {
  const { data } = await clientApi.get(
    `/marche/marches/${marcheId}/loyers`,
    {
      params: {
        mois: filtres.mois || undefined,
        statut: filtres.statut || undefined,
      },
    },
  );
  return data.loyers;
}

async function genererLoyers(marcheId, mois) {
  const { data } = await clientApi.post(
    `/marche/marches/${marcheId}/loyers/generer`,
    { mois },
  );
  return data;
}

async function modifierLoyer(id, statut, datePaiement) {
  const { data } = await clientApi.put(
    `/marche/loyers/${id}`,
    { statut, date_paiement: datePaiement },
  );
  return data.loyer;
}

async function mesLoyers(filtres = {}) {
  const { data } = await clientApi.get('/marche/loyers/miens', {
    params: {
      mois: filtres.mois || undefined,
      statut: filtres.statut || undefined,
    },
  });
  return data.loyers;
}

/** Statistiques d'un marché (admin, responsable de ce marché). */
async function statistiques(marcheId, mois) {
  const { data } = await clientApi.get(`/marche/marches/${marcheId}/statistiques`, { params: { mois } });
  return data;
}

export const marcheApi = {
  statistiques,
  listerMarches,
  listerMarchesPublics,
  detailMarche,
  creerMarche,
  modifierMarche,
  reglesMarche,
  modifierRegles,
  listerAbonnements,
  creerAbonnement,
  modifierAbonnement,
  listerBoutiques,
  creerBoutique,
  modifierBoutique,
  listerLoyers,
  genererLoyers,
  modifierLoyer,
  mesLoyers,
};
