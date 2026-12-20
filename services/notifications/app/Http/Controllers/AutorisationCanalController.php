<?php

namespace App\Http\Controllers;

use App\Http\Requests\AutorisationCanalRequest;
use App\Support\UtilisateurConnecte;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Broadcast;

/**
 * POST /api/notifications/broadcasting/auth — signature d'abonnement à un
 * canal privé Reverb (protocole Pusher).
 *
 * Le JWT est vérifié par le middleware jwt. Seul le canal
 * private-{prefixe}.{id} est autorisé, où id est le sub du jeton et prefixe
 * le canal du rôle du jeton (client, livreur, marchand). Tout autre canal,
 * y compris celui d'un autre utilisateur ou d'un autre rôle, répond 403.
 */
class AutorisationCanalController extends Controller
{
    public function __invoke(AutorisationCanalRequest $request): JsonResponse
    {
        $canal = (string) $request->validated('channel_name');
        $prefixe = config('souk.canaux.'.UtilisateurConnecte::role($request));
        $attendu = is_string($prefixe) ? 'private-'.$prefixe.'.'.UtilisateurConnecte::id($request) : null;

        if ($attendu === null || ! hash_equals($attendu, $canal)) {
            return response()->json([
                'erreur' => 'Abonnement refusé : ce canal ne vous appartient pas.',
                'code' => 'canal_interdit',
            ], 403);
        }

        $signature = Broadcast::connection('reverb')
            ->getPusher()
            ->authorizeChannel($canal, (string) $request->validated('socket_id'));

        return response()->json(json_decode($signature, true, 512, JSON_THROW_ON_ERROR));
    }
}
