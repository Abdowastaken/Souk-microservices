<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListeNotificationsRequest;
use App\Http\Resources\NotificationResource;
use App\Models\Notification;
use App\Support\UtilisateurConnecte;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Notifications de l'utilisateur connecté UNIQUEMENT : le destinataire est
 * toujours le sub du jeton, jamais un paramètre de la requête. Une
 * notification d'un autre utilisateur répond 404 (son existence n'est pas
 * révélée).
 */
class NotificationController extends Controller
{
    public function index(ListeNotificationsRequest $request): AnonymousResourceCollection
    {
        $parPage = (int) $request->validated('per_page', 20);

        $notifications = Notification::query()
            ->de(UtilisateurConnecte::id($request))
            ->when($request->boolean('non_lues'), fn ($requete) => $requete->whereNull('lue_le'))
            ->orderByDesc('id')
            ->paginate($parPage)
            ->withQueryString();

        return NotificationResource::collection($notifications);
    }

    public function compteNonLues(Request $request): JsonResponse
    {
        $compte = Notification::query()
            ->de(UtilisateurConnecte::id($request))
            ->whereNull('lue_le')
            ->count();

        return response()->json(['non_lues' => $compte]);
    }

    public function marquerLue(Request $request, string $notification): NotificationResource
    {
        /** @var Notification $trouvee */
        $trouvee = Notification::query()
            ->de(UtilisateurConnecte::id($request))
            ->findOrFail($notification);

        if ($trouvee->lue_le === null) {
            $trouvee->update(['lue_le' => now()]);
        }

        return NotificationResource::make($trouvee);
    }

    public function marquerToutesLues(Request $request): JsonResponse
    {
        $marquees = Notification::query()
            ->de(UtilisateurConnecte::id($request))
            ->whereNull('lue_le')
            ->update(['lue_le' => now()]);

        return response()->json(['marquees' => $marquees]);
    }
}
