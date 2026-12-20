<?php

namespace App\Services;

use App\Events\NotificationDiffusee;
use App\Models\Notification;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Diffusion « au mieux » : la notification est déjà en base, une panne de
 * Reverb ne doit ni bloquer le consommateur ni renvoyer le message en DLQ.
 * Le frontend relit la liste REST à la reconnexion et sonde toutes les 15 s
 * quand le WebSocket est coupé.
 */
class DiffusionNotifications
{
    public function diffuser(Notification $notification): bool
    {
        try {
            broadcast(new NotificationDiffusee($notification));

            return true;
        } catch (Throwable $exception) {
            Log::warning('Diffusion temps reel impossible, notification conservee en base.', [
                'notification_id' => $notification->id,
                'canal' => $notification->canal(),
                'erreur' => $exception->getMessage(),
            ]);

            return false;
        }
    }
}
