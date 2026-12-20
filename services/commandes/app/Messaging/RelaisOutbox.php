<?php

namespace App\Messaging;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Publie sur RabbitMQ les événements en attente de l'outbox, dans l'ordre de
 * leur écriture.
 *
 * Les lignes sont verrouillées (FOR UPDATE SKIP LOCKED) : deux relais ne
 * publient jamais la même ligne en même temps. Au premier échec, le lot
 * s'arrête (l'ordre est conservé) et la ligne est reprise plus tard, avec un
 * délai croissant (2^tentatives secondes, 60 s au plus). Si la publication
 * réussit mais que la mise à jour échoue, l'événement sera republié avec le
 * même evenement_id : les consommateurs l'ignorent (idempotence).
 */
class RelaisOutbox
{
    public function __construct(private readonly PublicationRabbitMq $publication) {}

    /**
     * @return array{publies: int, echecs: int}
     */
    public function relayer(int $lot = 50): array
    {
        return DB::transaction(function () use ($lot) {
            $lignes = DB::table('outbox_evenements')
                ->whereNull('publie_le')
                ->orderBy('id')
                ->limit($lot)
                ->lock('FOR UPDATE SKIP LOCKED')
                ->get();

            $publies = 0;
            $echecs = 0;
            $maintenant = now();

            foreach ($lignes as $ligne) {
                if ($ligne->prochain_essai_le !== null && $maintenant->lt($ligne->prochain_essai_le)) {
                    break;
                }

                try {
                    $enveloppe = json_decode((string) $ligne->enveloppe, true, 512, JSON_THROW_ON_ERROR);
                    $this->publication->publier((string) $ligne->type, $enveloppe);
                } catch (Throwable $exception) {
                    $tentatives = (int) $ligne->tentatives + 1;

                    DB::table('outbox_evenements')->where('id', $ligne->id)->update([
                        'tentatives' => $tentatives,
                        'derniere_erreur' => mb_substr($exception->getMessage(), 0, 500),
                        'prochain_essai_le' => now()->addSeconds(min(2 ** min($tentatives, 6), 60)),
                    ]);

                    Log::warning('Publication différée d’un événement de l’outbox.', [
                        'evenement_id' => $ligne->evenement_id,
                        'type' => $ligne->type,
                        'tentatives' => $tentatives,
                        'erreur' => $exception->getMessage(),
                    ]);

                    $echecs++;

                    break;
                }

                DB::table('outbox_evenements')->where('id', $ligne->id)->update([
                    'publie_le' => now(),
                    'derniere_erreur' => null,
                    'prochain_essai_le' => null,
                ]);

                $publies++;
            }

            return ['publies' => $publies, 'echecs' => $echecs];
        });
    }
}
