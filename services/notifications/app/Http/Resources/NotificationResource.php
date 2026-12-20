<?php

namespace App\Http\Resources;

use App\Models\Notification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Forme unique d'une notification, pour la liste REST ET pour la diffusion
 * temps réel : le frontend traite les deux de la même façon.
 *
 * @mixin Notification
 */
class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'type' => $this->type,
            'titre' => $this->titre,
            'corps' => $this->corps,
            'donnees' => (object) ($this->donnees ?? []),
            'lue' => $this->lue_le !== null,
            'lue_le' => $this->lue_le?->toIso8601String(),
            'cree_le' => $this->created_at?->toIso8601String(),
        ];
    }
}
