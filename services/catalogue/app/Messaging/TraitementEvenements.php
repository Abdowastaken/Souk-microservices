<?php

namespace App\Messaging;

use App\Exceptions\ConflitMetier;
use App\Models\FournisseurBloque;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Traitement idempotent des événements RabbitMQ.
 *
 * L'insertion dans evenements_traites (insertOrIgnore, atomique) et l'effet
 * métier partagent la même transaction : un message rejoué est détecté par la
 * clé primaire et acquitté sans rejouer l'effet.
 */
class TraitementEvenements
{
    private const TYPES_SUPPORTES = ['fournisseur.suspendu', 'fournisseur.reactive'];

    /**
     * @param  array<string, mixed>  $enveloppe
     * @return 'traite'|'deja_traite'
     */
    public function traiter(array $enveloppe): string
    {
        $evenementId = $enveloppe['evenement_id'] ?? null;
        $type = $enveloppe['type'] ?? null;

        if (! is_string($evenementId) || $evenementId === '') {
            throw new InvalidArgumentException('Enveloppe invalide : evenement_id manquant.');
        }

        if (! is_string($type) || ! in_array($type, self::TYPES_SUPPORTES, true)) {
            throw new InvalidArgumentException('Type d’événement non pris en charge : '.(string) $type);
        }

        $payload = $enveloppe['payload'] ?? [];

        if (! is_array($payload)) {
            throw new InvalidArgumentException('Enveloppe invalide : payload attendu sous forme d’objet.');
        }

        return DB::transaction(function () use ($evenementId, $type, $payload) {
            $insere = DB::table('evenements_traites')->insertOrIgnore([
                'evenement_id' => $evenementId,
            ]);

            if ($insere === 0) {
                return 'deja_traite';
            }

            match ($type) {
                'fournisseur.suspendu' => $this->bloquer($payload),
                'fournisseur.reactive' => $this->debloquer($payload),
            };

            return 'traite';
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function bloquer(array $payload): void
    {
        [$fournisseurId, $marcheId] = $this->identifier($payload);

        $existe = $this->requete($fournisseurId, $marcheId)->exists();

        if (! $existe) {
            FournisseurBloque::create([
                'fournisseur_id' => $fournisseurId,
                'marche_id' => $marcheId,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function debloquer(array $payload): void
    {
        [$fournisseurId, $marcheId] = $this->identifier($payload);

        $this->requete($fournisseurId, $marcheId)->delete();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{0: string, 1: string|null}
     */
    private function identifier(array $payload): array
    {
        $fournisseurId = $payload['fournisseur_id'] ?? null;

        if ($fournisseurId === null || (string) $fournisseurId === '') {
            throw new ConflitMetier('Événement invalide : fournisseur_id manquant.', 'evenement_invalide', 422);
        }

        $marcheId = $payload['marche_id'] ?? null;

        return [
            (string) $fournisseurId,
            $marcheId === null ? null : (string) $marcheId,
        ];
    }

    private function requete(string $fournisseurId, ?string $marcheId): Builder
    {
        return FournisseurBloque::query()
            ->where('fournisseur_id', $fournisseurId)
            ->when(
                $marcheId === null,
                fn ($q) => $q->whereNull('marche_id'),
                fn ($q) => $q->where('marche_id', $marcheId),
            );
    }
}
