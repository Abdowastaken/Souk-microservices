<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Calculs géographiques simples (sphère terrestre) et normalisation des
 * villes pour comparer la ville d'un livreur et celle d'un marché.
 */
final class Geo
{
    private const RAYON_TERRE_M = 6371008.8;

    /**
     * Distance de Haversine en mètres.
     */
    public static function distanceM(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $phi1 = deg2rad($lat1);
        $phi2 = deg2rad($lat2);
        $dPhi = deg2rad($lat2 - $lat1);
        $dLambda = deg2rad($lon2 - $lon1);

        $a = sin($dPhi / 2) ** 2 + cos($phi1) * cos($phi2) * sin($dLambda / 2) ** 2;

        return 2 * self::RAYON_TERRE_M * asin(min(1.0, sqrt($a)));
    }

    /**
     * « Fès », « fes », « FES » => « fes » (trim, minuscules, sans accents).
     */
    public static function normaliserVille(?string $ville): ?string
    {
        if ($ville === null || trim($ville) === '') {
            return null;
        }

        return (string) Str::of($ville)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', ' ')->squish();
    }
}
