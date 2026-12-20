<?php

namespace App\Messaging;

use App\Events\EvenementDomaine;
use Illuminate\Support\Facades\DB;

/**
 * Outbox transactionnelle (table outbox_evenements).
 *
 * enregistrer() écrit l'enveloppe dans la transaction courante : l'événement
 * existe si et seulement si le changement d'état a été validé. Le relais
 * (RelaisOutbox) le publie ensuite sur RabbitMQ, avec reprises. L'identifiant
 * evenement_id est celui de l'enveloppe : un rejeu ne crée jamais de doublon
 * chez les consommateurs (tables evenements_traites).
 */
final class Outbox
{
    public static function enregistrer(EvenementDomaine $evenement): void
    {
        $enveloppe = Enveloppe::construire($evenement);

        DB::table('outbox_evenements')->insert([
            'evenement_id' => $enveloppe['evenement_id'],
            'type' => $enveloppe['type'],
            'enveloppe' => json_encode($enveloppe, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'cree_le' => now(),
        ]);
    }

    /**
     * Nombre d'événements pas encore publiés (jauge Prometheus).
     */
    public static function enAttente(): int
    {
        return DB::table('outbox_evenements')->whereNull('publie_le')->count();
    }

    /**
     * Âge en secondes du plus ancien événement non publié (0 si aucun).
     */
    public static function ageDuPlusAncien(): int
    {
        $plusAncien = DB::table('outbox_evenements')->whereNull('publie_le')->min('cree_le');

        return $plusAncien === null ? 0 : max(0, (int) now()->diffInSeconds($plusAncien, true));
    }
}
