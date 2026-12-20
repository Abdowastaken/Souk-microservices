<?php

namespace App\Messaging;

use App\Models\Notification;
use App\Services\DiffusionNotifications;
use App\Services\RedactionNotifications;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Traitement idempotent des événements de livraison et de commandes client.
 *
 * Dans UNE transaction : insertion dans evenements_traites (insertOrIgnore)
 * puis écriture des notifications rédigées. Un rejeu du même evenement_id est
 * acquitté sans doublon (et l'unicité (evenement_id, destinataire_id) de la
 * table notifications le garantit aussi). La diffusion Reverb n'a lieu
 * qu'APRÈS le commit : un abonné ne reçoit jamais une notification qui
 * n'existe pas en base.
 */
class TraitementEvenements
{
    public const TYPES_SUPPORTES = RedactionNotifications::TYPES_SUPPORTES;

    public function __construct(
        private readonly RedactionNotifications $redaction,
        private readonly DiffusionNotifications $diffusion,
    ) {}

    /**
     * @param  array<string, mixed>  $enveloppe
     * @return 'traite'|'deja_traite'|'ignore'
     */
    public function traiter(array $enveloppe): string
    {
        $evenementId = $enveloppe['evenement_id'] ?? null;
        $type = $enveloppe['type'] ?? null;

        if (! is_string($evenementId) || trim($evenementId) === '' || mb_strlen($evenementId) > 36) {
            throw new InvalidArgumentException('Enveloppe invalide : evenement_id manquant.');
        }

        if (! is_string($type) || ! in_array($type, self::TYPES_SUPPORTES, true)) {
            throw new InvalidArgumentException('Type d’evenement non pris en charge : '.(string) $type);
        }

        $payload = $enveloppe['payload'] ?? [];

        if (! is_array($payload)) {
            throw new InvalidArgumentException('Enveloppe invalide : payload attendu sous forme d’objet.');
        }

        // Rédaction hors transaction : un payload invalide part en DLQ sans
        // marquer l'événement comme traité.
        $redigees = $this->redaction->rediger($type, $payload);

        /** @var list<Notification> $creees */
        $creees = [];

        $resultat = DB::transaction(function () use ($evenementId, $redigees, &$creees) {
            $insere = DB::table('evenements_traites')->insertOrIgnore([
                'evenement_id' => $evenementId,
                'traite_le' => now(),
            ]);

            if ($insere === 0) {
                return 'deja_traite';
            }

            if ($redigees === []) {
                return 'ignore';
            }

            foreach ($redigees as $notification) {
                $creees[] = Notification::query()->create($notification + [
                    'evenement_id' => $evenementId,
                ]);
            }

            return 'traite';
        });

        foreach ($creees as $notification) {
            $this->diffusion->diffuser($notification);
        }

        return $resultat;
    }
}
