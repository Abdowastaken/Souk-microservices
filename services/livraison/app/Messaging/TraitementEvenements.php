<?php

namespace App\Messaging;

use App\Exceptions\ConflitMetier;
use App\Models\Livraison;
use App\Services\DispatchLivraison;
use App\Services\ServiceLivraisons;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Traitement idempotent des événements de commandes.
 *
 * commande.prete_a_livrer : l'insertion dans evenements_traites
 * (insertOrIgnore), la création de la mission et son historique initial
 * partagent la même transaction. Un rejeu du même événement ou d'un événement
 * pour une commande déjà suivie est acquitté sans créer de doublon. Un mode de
 * livraison différent de "livraison" (retrait) est ignoré et acquitté. Les
 * champs du dispatch (destination, frais, note, marché) sont FACULTATIFS :
 * l'ancien format reste accepté (le point de départ est alors lu sur la fiche
 * interne du marché). Après le commit, la première offre part (dispatch).
 *
 * commande.client.annulee : mission annulée tant que le livreur n'a pas
 * récupéré la commande (voir ServiceLivraisons::annulerPourCommande).
 */
class TraitementEvenements
{
    public const TYPES_SUPPORTES = ['commande.prete_a_livrer', 'commande.client.annulee'];

    public function __construct(
        private readonly ServiceLivraisons $service,
        private readonly DispatchLivraison $dispatch,
    ) {}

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

        if ($type === 'commande.client.annulee') {
            return $this->annulation($evenementId, $payload);
        }

        $livraisonCreee = null;

        $resultat = DB::transaction(function () use ($evenementId, $payload, &$livraisonCreee) {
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
                $livraisonCreee = (string) $this->service->creerDansTransaction($donnees)->id;
            } catch (ConflitMetier $exception) {
                if ($exception->codeErreur === 'commande_deja_livree') {
                    return 'deja_traite';
                }

                throw $exception;
            }

            return 'traite';
        });

        if ($livraisonCreee !== null) {
            $this->dispatch->demarrerSansEchouer($livraisonCreee);
        }

        return $resultat;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return 'traite'|'deja_traite'|'ignore'
     */
    private function annulation(string $evenementId, array $payload): string
    {
        $commandeId = $this->identifiant($payload, 'commande_id');
        $motif = is_string($payload['motif'] ?? null) ? trim($payload['motif']) : null;

        return DB::transaction(function () use ($evenementId, $commandeId, $motif) {
            $insere = DB::table('evenements_traites')->insertOrIgnore([
                'evenement_id' => $evenementId,
            ]);

            if ($insere === 0) {
                return 'deja_traite';
            }

            return $this->service->annulerPourCommande($commandeId, $motif === '' ? null : $motif);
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

        // Champs du dispatch, facultatifs (ancien format accepté).
        [$donnees['destination_latitude'], $donnees['destination_longitude']] = $this->coordonnees($payload, 'destination_latitude', 'destination_longitude');
        [$donnees['marche_latitude'], $donnees['marche_longitude']] = $this->coordonnees($payload, 'marche_latitude', 'marche_longitude');
        $donnees['frais_livraison'] = $this->montantOuNull($payload['frais_livraison'] ?? null);
        $donnees['note'] = $this->texteOptionnel($payload['note'] ?? null, 500);
        $donnees['marche_nom'] = $this->texteOptionnel($payload['marche_nom'] ?? null, 150);
        $donnees['marche_ville'] = $this->texteOptionnel($payload['marche_ville'] ?? null, 100);

        return $donnees;
    }

    /**
     * Deux coordonnées ou aucune, dans les bornes.
     *
     * @param  array<string, mixed>  $payload
     * @return array{0: float|null, 1: float|null}
     */
    private function coordonnees(array $payload, string $champLatitude, string $champLongitude): array
    {
        $latitude = $payload[$champLatitude] ?? null;
        $longitude = $payload[$champLongitude] ?? null;

        if ($latitude === null && $longitude === null) {
            return [null, null];
        }

        if (! is_numeric($latitude) || ! is_numeric($longitude)
            || abs((float) $latitude) > 90 || abs((float) $longitude) > 180) {
            throw new InvalidArgumentException('Evenement invalide : '.$champLatitude.' / '.$champLongitude.' incorrects.');
        }

        return [round((float) $latitude, 6), round((float) $longitude, 6)];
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
            throw new InvalidArgumentException('Evenement invalide : champ textuel attendu.');
        }

        $texte = trim($valeur);

        if ($texte === '') {
            return null;
        }

        if (mb_strlen($texte) > $longueurMax) {
            throw new InvalidArgumentException('Evenement invalide : champ textuel trop long.');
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
