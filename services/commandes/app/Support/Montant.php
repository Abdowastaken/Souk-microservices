<?php

namespace App\Support;

/**
 * Calculs monétaires et quantités en bcmath : jamais de float.
 */
final class Montant
{
    /**
     * Arrondit un montant décimal (chaîne bcmath) au centime, demi vers le haut.
     */
    public static function arrondir(string $valeur): string
    {
        return bcadd($valeur, '0.005', 2);
    }

    /**
     * Normalise une quantité décimale en chaîne à 3 décimales (kg), sans float.
     */
    public static function quantite(string $valeur): string
    {
        $valeur = str_replace(',', '.', trim($valeur));

        if (! str_contains($valeur, '.')) {
            return $valeur.'.000';
        }

        [$entier, $decimal] = explode('.', $valeur, 2);

        return $entier.'.'.str_pad(substr($decimal, 0, 3), 3, '0');
    }
}
