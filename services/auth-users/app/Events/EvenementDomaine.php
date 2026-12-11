<?php

namespace App\Events;

/**
 * Contrat commun aux événements métier publiés sur RabbitMQ.
 * Le nom du routage (ex. "fournisseur.suspendu") est en français, au passé.
 */
interface EvenementDomaine
{
    /**
     * Identifiant stable de l'événement : réutilisé si le message est republié,
     * afin que les consommateurs puissent dédupliquer.
     */
    public function evenementId(): string;

    public function type(): string;

    public function payload(): array;

    public function correlationId(): string;
}
