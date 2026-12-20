<?php

namespace App\Messaging;

use App\Exceptions\ConflitMetier;
use App\Models\Livraison;
use App\Services\ServiceLivraisons;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Traitement idempotent de commande.prete_a_livrer.
 *
 * L'insertion dans evenements_traites (insertOrIgnore), la creation de la
 * mission et son historique initial partagent la meme transaction. Un rejeu
 * du meme evenement ou d'un evenement pour une commande deja suivie est
 * acquitte sans creer de doublon. Un mode de livraison different de
 * "livraison" (retrait) est ignore et acquitte.
 */
class TraitementEvenements
{
    private const TYPES_SUPPORTES = ['commande.prete_a_livrer'];

    public function __construct(private readonly ServiceLivraisons $service) {}

    /**
     * @param  array<string, mixed>  $enveloppe
     * @return 'traite'|'deja_traite'|'ignore'
     */
    public function traiter(array $enveloppe): string
    {
        $evenementId = $enveloppe['evenement_id'] ?? null;
        $type = $enveloppe['type'] ?? null;

        if (! is_string($evenementId) || trim($evenementId) === '') {
            throw new InvalidArgumentException('Enveloppe invalide : evenement_id manquant.');
        }

        if (! is_string($type) || ! in_array($type, self::TYPES_SUPPORTES, true)) {
            throw new InvalidArgumentException('Type d’evenement non pris en charge : '.(string) $type);
        }

        $payload = $enveloppe['payload'] ?? [];

        if (! is_array($payload)) {
            throw new InvalidArgumentException('Enveloppe invalide : payload attendu sous forme d’objet.');
        }

        return DB::transaction(function () use ($evenementId, $payload) {
            $insere = DB::table('evenements_traites')->insertOrIgnore([
                'evenement_id' => $evenementId,
            ]);

            if ($insere === 0) {
                return 'deja_traite';
            }

            if (($payload['mode_livraison'] ?? null) !== 'livraison') {
                return 'ignore';
            }

            $donnees = $this->validerPayload($payload);

            if (Livraison::query()->where('commande_id', $donnees['commande_id'])->exists()) {
                return 'deja_traite';
            }

            try {
                $this->service->creerDansTransaction($donnees);
            } catch (ConflitMetier $exception) {
                if ($exception->codeErreur === 'commande_deja_livree') {
                    return 'deja_traite';
                }

                throw $exception;
            }

            return 'traite';
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function validerPayload(array $payload): array
    {
        $commandeId = $this->identifiant($payload, 'commande_id');
        $clientId = $this->identifiant($payload, 'client_id');
        $marchandId = $this->identifiant($payload, 'marchand_id');
        $adresse = $this->texte($payload, 'adresse', 255);
        $ville = $this->texte($payload, 'ville', 100);
        $telephone = $this->texte($payload, 'telephone_client', 30);

        $donnees = [
            'commande_id' => $commandeId,
            'client_id' => $clientId,
            'client_nom' => $this->texteOptionnel($payload['client_nom'] ?? null, 100),
            'client_prenom' => $this->texteOptionnel($payload['client_prenom'] ?? null, 100),
            'marchand_id' => $marchandId,
            'mode_livraison' => 'livraison',
            'adresse' => $adresse,
            'ville' => $ville,
            'telephone_client' => $telephone,
            'date_souhaitee' => $this->dateOuNull($payload['date_souhaitee'] ?? null),
            'montant_total' => $this->montantOuNull($payload['montant_total'] ?? null),
            'lignes_json' => $this->lignes($payload),
            'acteur_role' => 'systeme',
            'commentaire_initial' => 'Mission creee depuis commande.prete_a_livrer.',
        ];

        if (array_key_exists('marche_id', $payload) && $payload['marche_id'] !== null && $payload['marche_id'] !== '') {
            $donnees['marche_id'] = $this->identifiant($payload, 'marche_id');
        }

        return $donnees;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function identifiant(array $payload, string $champ): string
    {
        $valeur = $payload[$champ] ?? null;

        if (is_int($valeur) || is_string($valeur)) {
            $texte = trim((string) $valeur);

            if ($texte !== '' && preg_match('/^\d+$/', $texte) === 1 && ltrim($texte, '0') !== '') {
                return $texte;
            }
        }

        throw new InvalidArgumentException('Evenement invalide : '.$champ.' manquant ou incorrect.');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function texte(array $payload, string $champ, int $longueurMax): string
    {
        $valeur = $payload[$champ] ?? null;

        if (! is_string($valeur) || trim($valeur) === '') {
            throw new InvalidArgumentException('Evenement invalide : '.$champ.' manquant.');
        }

        $texte = trim($valeur);

        if (mb_strlen($texte) > $longueurMax) {
            throw new InvalidArgumentException('Evenement invalide : '.$champ.' trop long.');
        }

        return $texte;
    }

    private function texteOptionnel(mixed $valeur, int $longueurMax): ?string
    {
        if ($valeur === null) {
            return null;
        }

        if (! is_string($valeur)) {
            throw new InvalidArgumentException('Evenement invalide : nom du client non textuel.');
        }

        $texte = trim($valeur);

        if ($texte === '') {
            return null;
        }

        if (mb_strlen($texte) > $longueurMax) {
            throw new InvalidArgumentException('Evenement invalide : nom du client trop long.');
        }

        return $texte;
    }

    private function dateOuNull(mixed $valeur): ?string
    {
        if ($valeur === null || $valeur === '') {
            return null;
        }

        if (! is_string($valeur) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $valeur) !== 1) {
            throw new InvalidArgumentException('Evenement invalide : date_souhaitee au format AAAA-MM-JJ attendue.');
        }

        [$annee, $mois, $jour] = array_map('intval', explode('-', $valeur));

        if (! checkdate($mois, $jour, $annee)) {
            throw new InvalidArgumentException('Evenement invalide : date_souhaitee inexistante.');
        }

        return $valeur;
    }

    private function montantOuNull(mixed $valeur): ?string
    {
        if ($valeur === null || $valeur === '') {
            return null;
        }

        if (! is_numeric($valeur)) {
            throw new InvalidArgumentException('Evenement invalide : montant_total non numerique.');
        }

        $montant = \App\Support\Montant::arrondir((string) $valeur);

        if (bccomp($montant, '0', 2) < 0) {
            throw new InvalidArgumentException('Evenement invalide : montant_total negatif.');
        }

        return $montant;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int, array<string, mixed>>|null
     */
    private function lignes(array $payload): ?array
    {
        $lignes = $payload['lignes'] ?? $payload['lignes_json'] ?? null;

        if ($lignes === null) {
            return null;
        }

        if (! is_array($lignes)) {
            throw new InvalidArgumentException('Evenement invalide : lignes attendues sous forme de tableau.');
        }

        foreach ($lignes as $ligne) {
            if (! is_array($ligne)) {
                throw new InvalidArgumentException('Evenement invalide : ligne non exploitable.');
            }
        }

        return $lignes;
    }
}
