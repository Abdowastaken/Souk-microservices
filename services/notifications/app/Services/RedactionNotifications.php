<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * Traduit un événement métier en notifications rédigées en français, une par
 * destinataire. C'est le SEUL endroit où les textes sont écrits : le frontend
 * affiche titre et corps tels quels.
 *
 * Confidentialité :
 *  - le client ne reçoit jamais la position ni la distance du livreur, ni son
 *    prénom : seulement les étapes et l'alerte des 100 m ;
 *  - l'offre envoyée au livreur ne contient aucune donnée du client
 *    (ni nom, ni téléphone, ni adresse, ni client_id) ;
 *  - les données personnelles de commande.prete_a_livrer (nom, téléphone,
 *    adresse) ne sont jamais recopiées.
 */
class RedactionNotifications
{
    public const TYPES_SUPPORTES = [
        'commande.prete_a_livrer',
        'commande.client.echouee',
        'livraison.offre_envoyee',
        'livraison.offre_expiree',
        'livraison.offre_annulee',
        'livraison.acceptee',
        'livraison.demarree',
        'livraison.proche',
        'livraison.livree',
        'livraison.echouee',
        'livraison.sans_livreur',
    ];

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array{destinataire_id: string, destinataire_role: string, type: string, titre: string, corps: string, donnees: array<string, mixed>}>
     */
    public function rediger(string $type, array $payload): array
    {
        $commande = $this->identifiant($payload, 'commande_id');
        $numero = 'n° '.$commande;

        // Contexte commun aux étapes d'une livraison (jamais de position).
        $etape = array_filter([
            'commande_id' => $commande,
            'livraison_id' => $this->identifiantFacultatif($payload, 'livraison_id'),
            'etape' => is_string($payload['etape'] ?? null) ? $payload['etape'] : null,
        ], fn ($valeur) => $valeur !== null);

        return match ($type) {
            'commande.prete_a_livrer' => ($payload['mode_livraison'] ?? null) === 'livraison' ? [
                $this->pour('client', $payload, 'client_id', 'commande.prete', 'Commande prête',
                    "Votre commande {$numero} est prête : nous cherchons un livreur.",
                    ['commande_id' => $commande, 'etape' => 'recherche']),
            ] : [],

            'commande.client.echouee' => [
                $this->pour('marchand', $payload, 'marchand_id', 'commande.decision_stock_requise',
                    'Livraison échouée : décision de stock requise',
                    "La livraison de la commande {$numero} a échoué".$this->motif($payload)
                    .'. Décidez de remettre la marchandise en stock ou de la déclarer perdue.',
                    ['commande_id' => $commande, 'decision_stock' => $payload['decision_stock'] ?? null]),
            ],

            'livraison.offre_envoyee' => [
                $this->pour('livreur', $payload, 'livreur_id', 'offre.recue', 'Nouvelle course proposée',
                    $this->texteOffre($payload),
                    $etape + [
                        'offre_id' => $this->identifiant($payload, 'offre_id'),
                        'expire_le' => $this->texteObligatoire($payload, 'expire_le'),
                        'delai_s' => (int) ($payload['delai_s'] ?? 0),
                        'rang' => (int) ($payload['rang'] ?? 1),
                        'marche_nom' => $payload['marche_nom'] ?? null,
                        'distance_livreur_marche_m' => $this->entierOuNull($payload['distance_livreur_marche_m'] ?? null),
                        'distance_marche_client_m' => $this->entierOuNull($payload['distance_marche_client_m'] ?? null),
                        'frais_livraison' => isset($payload['frais_livraison']) ? (string) $payload['frais_livraison'] : null,
                    ]),
            ],

            'livraison.offre_expiree' => [
                $this->pour('livreur', $payload, 'livreur_id', 'offre.expiree', 'Offre expirée',
                    'Le délai de réponse est écoulé : la course a été proposée à un autre livreur.',
                    $etape + ['offre_id' => $this->identifiant($payload, 'offre_id')]),
            ],

            'livraison.offre_annulee' => [
                ($payload['course_annulee'] ?? false) === true
                    ? $this->pour('livreur', $payload, 'livreur_id', 'course.annulee', 'Course annulée',
                        "La commande {$numero} a été annulée avant la récupération : vous êtes de nouveau disponible.",
                        $etape)
                    : $this->pour('livreur', $payload, 'livreur_id', 'offre.annulee', 'Offre retirée',
                        'Cette course n’est plus disponible : la commande a été annulée.',
                        $etape + ['offre_id' => $this->identifiantFacultatif($payload, 'offre_id')]),
            ],

            'livraison.acceptee' => [
                $this->pour('client', $payload, 'client_id', 'livraison.livreur_trouve', 'Livreur trouvé',
                    "Un livreur a accepté votre commande {$numero} : il se rend au marché pour la récupérer.",
                    $etape),
                $this->pour('marchand', $payload, 'marchand_id', 'livraison.livreur_trouve', 'Livreur trouvé',
                    $this->prenom($payload)." a accepté la livraison de la commande {$numero}.",
                    $etape + ['livreur_prenom' => $payload['livreur_prenom'] ?? null]),
            ],

            'livraison.demarree' => [
                $this->pour('client', $payload, 'client_id', 'livraison.en_route', 'Commande en route',
                    "Le livreur a récupéré votre commande {$numero} et se dirige vers vous.",
                    $etape),
            ],

            'livraison.proche' => [
                $this->pour('client', $payload, 'client_id', 'livraison.proche', 'Votre livreur arrive',
                    'Votre livreur est à moins de '.$this->rayon($payload).' m, préparez-vous à récupérer votre commande.',
                    $etape),
            ],

            'livraison.livree' => [
                $this->pour('client', $payload, 'client_id', 'livraison.livree', 'Commande livrée',
                    "Votre commande {$numero} a été livrée. Merci !",
                    $etape),
            ],

            'livraison.echouee' => [
                $this->pour('client', $payload, 'client_id', 'livraison.echouee', 'Livraison non aboutie',
                    ($payload['motif'] ?? null) === 'client_injoignable'
                        ? "Le livreur n’a pas pu vous joindre : la livraison de la commande {$numero} est annulée."
                        : "La livraison de votre commande {$numero} n’a pas pu aboutir.",
                    $etape),
            ],

            'livraison.sans_livreur' => [
                $this->pour('marchand', $payload, 'marchand_id', 'livraison.sans_livreur', 'Aucun livreur disponible',
                    "Aucun livreur n’a accepté la commande {$numero}. Vous pouvez relancer la recherche.",
                    $etape + ['raison' => is_string($payload['raison'] ?? null) ? $payload['raison'] : null]),
            ],

            default => throw new InvalidArgumentException('Type d’evenement non pris en charge : '.$type),
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $donnees
     * @return array{destinataire_id: string, destinataire_role: string, type: string, titre: string, corps: string, donnees: array<string, mixed>}
     */
    private function pour(string $role, array $payload, string $cle, string $type, string $titre, string $corps, array $donnees): array
    {
        return [
            'destinataire_id' => $this->identifiant($payload, $cle),
            'destinataire_role' => $role,
            'type' => $type,
            'titre' => $titre,
            'corps' => mb_substr($corps, 0, 500),
            'donnees' => array_filter($donnees, fn ($valeur) => $valeur !== null),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function texteOffre(array $payload): string
    {
        $morceaux = [];
        $marche = is_string($payload['marche_nom'] ?? null) && $payload['marche_nom'] !== ''
            ? $payload['marche_nom']
            : 'le marché';

        $versMarche = $this->entierOuNull($payload['distance_livreur_marche_m'] ?? null);
        $versClient = $this->entierOuNull($payload['distance_marche_client_m'] ?? null);

        $morceaux[] = 'Retrait à '.$marche.($versMarche !== null ? ' ('.$this->distance($versMarche).' de vous)' : '');

        if ($versClient !== null) {
            $morceaux[] = 'livraison à '.$this->distance($versClient).' du marché';
        }

        if (isset($payload['frais_livraison']) && is_numeric($payload['frais_livraison'])) {
            $morceaux[] = 'frais '.number_format((float) $payload['frais_livraison'], 2, ',', ' ').' DH';
        }

        $delai = (int) ($payload['delai_s'] ?? 0);

        return implode(', ', $morceaux).'.'.($delai > 0 ? " Répondez dans les {$delai} secondes." : '');
    }

    private function distance(int $metres): string
    {
        return $metres < 1000
            ? $metres.' m'
            : number_format($metres / 1000, 1, ',', ' ').' km';
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function motif(array $payload): string
    {
        $motif = is_string($payload['motif'] ?? null) ? trim($payload['motif']) : '';

        if ($motif === '') {
            return '';
        }

        return ' ('.($motif === 'client_injoignable' ? 'client injoignable' : mb_substr($motif, 0, 200)).')';
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function prenom(array $payload): string
    {
        $prenom = is_string($payload['livreur_prenom'] ?? null) ? trim($payload['livreur_prenom']) : '';

        return $prenom !== '' ? mb_substr($prenom, 0, 100) : 'Un livreur';
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function rayon(array $payload): int
    {
        $rayon = $this->entierOuNull($payload['rayon_m'] ?? null);

        return $rayon !== null && $rayon > 0 ? $rayon : 100;
    }

    private function entierOuNull(mixed $valeur): ?int
    {
        return is_numeric($valeur) ? (int) round((float) $valeur) : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function identifiant(array $payload, string $cle): string
    {
        $valeur = $this->identifiantFacultatif($payload, $cle);

        if ($valeur === null) {
            throw new InvalidArgumentException("Payload invalide : {$cle} manquant ou non numerique.");
        }

        return $valeur;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function identifiantFacultatif(array $payload, string $cle): ?string
    {
        $valeur = $payload[$cle] ?? null;

        if ((is_string($valeur) || is_int($valeur)) && preg_match('/^[1-9]\d{0,19}$/', (string) $valeur) === 1) {
            return (string) $valeur;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function texteObligatoire(array $payload, string $cle): string
    {
        $valeur = $payload[$cle] ?? null;

        if (! is_string($valeur) || trim($valeur) === '') {
            throw new InvalidArgumentException("Payload invalide : {$cle} manquant.");
        }

        return $valeur;
    }
}
