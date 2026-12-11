<?php

namespace App\Support;

/**
 * Calculs monétaires et quantités en bcmath : jamais de float.
 */
final class Montant
{
    public static function arrondir(string $valeur): string
    {
        return bcadd($valeur, '0.005', 2);
    }

    /**
     * Normalise une quantité décimale en chaîne à 3 décimales (kg).
     */
    public static function quantite(string $valeur): string
    {
        $valeur = str_replace(',', '.', trim($valeur));

        if ($valeur === '' || $valeur === '-') {
            return '0.000';
        }

        $negatif = str_starts_with($valeur, '-');

        if ($negatif) {
            $valeur = substr($valeur, 1);
        }

        if (! str_contains($valeur, '.')) {
            $valeur .= '.000';
        }

        [$entier, $decimal] = explode('.', $valeur, 2);

        $normalisee = $entier.'.'.str_pad(substr($decimal, 0, 3), 3, '0');

        return $negatif ? '-'.$normalisee : $normalisee;
    }
}
