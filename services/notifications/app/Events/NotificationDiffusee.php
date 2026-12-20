<?php

namespace App\Events;

use App\Http\Resources\NotificationResource;
use App\Models\Notification;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Diffusion immédiate (sans file d'attente) d'une notification déjà
 * persistée, sur le canal privé de son destinataire :
 * private-client.{id}, private-livreur.{id} ou private-marchand.{id}.
 * Echo : .private('client.81').listen('.notification', ...).
 */
class NotificationDiffusee implements ShouldBroadcastNow
{
    public function __construct(public readonly Notification $notification) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel($this->notification->canal())];
    }

    public function broadcastAs(): string
    {
        return (string) config('souk.evenement_diffuse');
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return NotificationResource::make($this->notification)->resolve();
    }
}
