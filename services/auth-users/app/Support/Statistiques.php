<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Format commun des endpoints de statistiques (identique dans les 5 services) :
 *
 *   { "periode": { "debut": "Y-m-d", "fin": "Y-m-d" },
 *     "series":  { "<nom>": [ { "libelle": "...", "valeur": 0 } ] },
 *     "totaux":  { "<nom>": 0 } }
 *
 * La période couvre les N derniers mois calendaires, mois courant inclus.
 * Les séries mensuelles contiennent toujours N points (valeur 0 pour un mois
 * sans donnée) afin que les courbes du frontend restent continues.
 */
final class Statistiques
{
    public const MOIS_DEFAUT = 6;

    public const MOIS_MAX = 24;

    public readonly CarbonImmutable $debut;

    /** Dernier jour du mois courant (inclus). */
    public readonly CarbonImmutable $fin;

    /** Premier instant du mois suivant : borne exclusive des requêtes. */
    public readonly CarbonImmutable $finExclusive;

    public function __construct(public readonly int $mois = self::MOIS_DEFAUT)
    {
        $courant = CarbonImmutable::now()->startOfMonth();

        $this->debut = $courant->subMonthsNoOverflow($mois - 1);
        $this->finExclusive = $courant->addMonthNoOverflow();
        $this->fin = $this->finExclusive->subDay();
    }

    /**
     * Libellés "Y-m" de chaque mois de la période, du plus ancien au plus récent.
     *
     * @return array<int, string>
     */
    public function libellesMois(): array
    {
        $libelles = [];

        for ($i = 0; $i < $this->mois; $i++) {
            $libelles[] = $this->debut->addMonthsNoOverflow($i)->format('Y-m');
        }

        return $libelles;
    }

    /**
     * Série mensuelle complétée à 0. $valeurs est indexé par "Y-m".
     *
     * @param  iterable<string, int|float|string|null>  $valeurs
     * @return array<int, array{libelle: string, valeur: int|float}>
     */
    public function serieMensuelle(iterable $valeurs, int $decimales = 0): array
    {
        return self::serieCategories($valeurs, $this->libellesMois(), $decimales);
    }

    /**
     * Série à catégories connues, dans l'ordre donné, complétée à 0.
     *
     * @param  iterable<string, int|float|string|null>  $valeurs
     * @param  array<int, string>  $categories
     * @return array<int, array{libelle: string, valeur: int|float}>
     */
    public static function serieCategories(iterable $valeurs, array $categories, int $decimales = 0): array
    {
        $valeurs = self::tableau($valeurs);

        return array_map(
            fn (string $categorie) => [
                'libelle' => $categorie,
                'valeur' => self::nombre($valeurs[$categorie] ?? 0, $decimales),
            ],
            $categories,
        );
    }

    /**
     * Série libre (catégories issues des données), ordre conservé.
     *
     * @param  iterable<string, int|float|string|null>  $valeurs
     * @return array<int, array{libelle: string, valeur: int|float}>
     */
    public static function serie(iterable $valeurs, int $decimales = 0): array
    {
        $serie = [];

        foreach ($valeurs as $libelle => $valeur) {
            $serie[] = ['libelle' => (string) $libelle, 'valeur' => self::nombre($valeur, $decimales)];
        }

        return $serie;
    }

    /**
     * Somme des valeurs d'une série.
     *
     * @param  array<int, array{libelle: string, valeur: int|float}>  $serie
     */
    public static function somme(array $serie, int $decimales = 0): int|float
    {
        return self::nombre(array_sum(array_column($serie, 'valeur')), $decimales);
    }

    /**
     * @param  array<string, array<int, array{libelle: string, valeur: int|float}>>  $series
     * @param  array<string, int|float>  $totaux
     * @return array{periode: array{debut: string, fin: string}, series: array<string, mixed>, totaux: array<string, int|float>}
     */
    public function reponse(array $series, array $totaux): array
    {
        return [
            'periode' => [
                'debut' => $this->debut->toDateString(),
                'fin' => $this->fin->toDateString(),
            ],
            'series' => $series,
            'totaux' => $totaux,
        ];
    }

    /**
     * Expression SQL du mois "Y-m" d'une colonne date/datetime.
     */
    public static function sqlMois(string $colonne): string
    {
        return "DATE_FORMAT({$colonne}, '%Y-%m')";
    }

    public static function nombre(int|float|string|null $valeur, int $decimales = 0): int|float
    {
        return $decimales === 0
            ? (int) round((float) $valeur)
            : round((float) $valeur, $decimales);
    }

    /**
     * @param  iterable<string, mixed>  $valeurs
     * @return array<string, mixed>
     */
    private static function tableau(iterable $valeurs): array
    {
        $tableau = [];

        foreach ($valeurs as $cle => $valeur) {
            $tableau[(string) $cle] = $valeur;
        }

        return $tableau;
    }
}
