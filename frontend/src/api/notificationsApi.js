import { clientApi } from './client';

/**
 * Service notifications (/api/notifications) : notifications persistantes de
 * l'utilisateur connecté et signature des abonnements aux canaux privés.
 * Liste : { data: [...], meta: { current_page, last_page, total, ... } }.
 */

async function lister({ page = 1, parPage = 10, nonLues = false } = {}, signal) {
  const { data } = await clientApi.get('/notifications', {
    signal,
    params: { page, per_page: parPage, non_lues: nonLues ? 1 : undefined },
  });

  return data;
}

async function compteNonLues(signal) {
  const { data } = await clientApi.get('/notifications/non-lues/compte', { signal });
  return data.non_lues;
}

async function marquerLue(id) {
  const { data } = await clientApi.post(`/notifications/${id}/lue`);
  return data.data;
}

async function marquerToutesLues() {
  const { data } = await clientApi.post('/notifications/lues');
  return data.marquees;
}

/** Signature Pusher d'un canal privé : { auth }. */
async function autoriserCanal(socketId, canal) {
  const { data } = await clientApi.post('/notifications/broadcasting/auth', {
    socket_id: socketId,
    channel_name: canal,
  });

  return data;
}

export const notificationsApi = {
  lister,
  compteNonLues,
  marquerLue,
  marquerToutesLues,
  autoriserCanal,
};
