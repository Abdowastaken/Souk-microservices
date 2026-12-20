<?php

namespace App\Support;

/**
 * Compteurs et histogrammes Prometheus minimalistes, persistés en JSON dans
 * storage/. Aucune dépendance Composer ni service externe : chaque service
 * reste autonome. Les écritures sont sérialisées par flock, ce qui reste
 * correct avec plusieurs workers PHP.
 */
final class Metriques
{
    private const FICHIER = 'app/metriques.json';

    /** Bornes de l'histogramme de durée HTTP, en secondes. */
    private const BORNES = [0.05, 0.1, 0.25, 0.5, 1.0, 2.5, 5.0, 10.0];

    public static function incrementer(string $nom, array $etiquettes = [], float $valeur = 1.0): void
    {
        $cle = self::cle($nom, $etiquettes);

        self::muter(function (array &$donnees) use ($cle, $valeur): void {
            $donnees['compteurs'][$cle] = ($donnees['compteurs'][$cle] ?? 0.0) + $valeur;
        });
    }

    public static function observerDuree(string $nom, array $etiquettes, float $secondes): void
    {
        $cle = self::cle($nom, $etiquettes);

        self::muter(function (array &$donnees) use ($cle, $secondes): void {
            $histogramme = $donnees['histogrammes'][$cle] ?? [
                'somme' => 0.0,
                'total' => 0,
                'bornes' => [],
            ];

            $histogramme['somme'] += $secondes;
            $histogramme['total']++;

            foreach (self::BORNES as $borne) {
                if ($secondes <= $borne) {
                    $nomBorne = self::nombre($borne);
                    $histogramme['bornes'][$nomBorne] = ($histogramme['bornes'][$nomBorne] ?? 0) + 1;
                }
            }

            $donnees['histogrammes'][$cle] = $histogramme;
        });
    }

    /**
     * Rend les séries accumulées au format texte Prometheus 0.0.4.
     */
    public static function exposer(): string
    {
        $donnees = self::lire();
        $lignes = [];

        $compteurs = [];

        foreach (($donnees['compteurs'] ?? []) as $cle => $valeur) {
            [$nom, $etiquettes] = self::decomposer((string) $cle);
            $compteurs[$nom][] = [$etiquettes, (float) $valeur];
        }

        ksort($compteurs);

        foreach ($compteurs as $nom => $series) {
            $lignes[] = '# TYPE '.$nom.' counter';

            foreach ($series as [$etiquettes, $valeur]) {
                $lignes[] = $nom.self::etiquettesTexte($etiquettes).' '.self::nombre($valeur);
            }
        }

        $histogrammes = [];

        foreach (($donnees['histogrammes'] ?? []) as $cle => $histogramme) {
            [$nom, $etiquettes] = self::decomposer((string) $cle);
            $histogrammes[$nom][] = [$etiquettes, (array) $histogramme];
        }

        ksort($histogrammes);

        foreach ($histogrammes as $nom => $series) {
            $lignes[] = '# TYPE '.$nom.' histogram';

            foreach ($series as [$etiquettes, $histogramme]) {
                foreach (self::BORNES as $borne) {
                    $nomBorne = self::nombre($borne);
                    $cumul = (int) ($histogramme['bornes'][$nomBorne] ?? 0);
                    $lignes[] = $nom.'_bucket'
                        .self::etiquettesTexte($etiquettes + ['le' => $nomBorne])
                        .' '.$cumul;
                }

                $total = (int) ($histogramme['total'] ?? 0);

                $lignes[] = $nom.'_bucket'.self::etiquettesTexte($etiquettes + ['le' => '+Inf']).' '.$total;
                $lignes[] = $nom.'_sum'.self::etiquettesTexte($etiquettes)
                    .' '.self::nombre((float) ($histogramme['somme'] ?? 0));
                $lignes[] = $nom.'_count'.self::etiquettesTexte($etiquettes).' '.$total;
            }
        }

        return implode("\n", $lignes)."\n";
    }

    private static function cle(string $nom, array $etiquettes): string
    {
        ksort($etiquettes);

        return (string) json_encode(
            [$nom, $etiquettes],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }

    /**
     * @return array{0: string, 1: array<string, string>}
     */
    private static function decomposer(string $cle): array
    {
        $decomposee = json_decode($cle, true);

        if (! is_array($decomposee) || count($decomposee) !== 2) {
            return ['metrique_invalide', []];
        }

        return [(string) $decomposee[0], (array) $decomposee[1]];
    }

    private static function etiquettesTexte(array $etiquettes): string
    {
        if ($etiquettes === []) {
            return '';
        }

        $paires = [];

        foreach ($etiquettes as $nom => $valeur) {
            $paires[] = $nom.'="'.self::echapper((string) $valeur).'"';
        }

        return '{'.implode(',', $paires).'}';
    }

    private static function echapper(string $valeur): string
    {
        return str_replace(['\\', '"', "\n"], ['\\\\', '\\"', '\\n'], $valeur);
    }

    private static function nombre(float $valeur): string
    {
        if (! is_finite($valeur)) {
            return '0';
        }

        $texte = rtrim(rtrim(number_format($valeur, 6, '.', ''), '0'), '.');

        return $texte === '' || $texte === '-' ? '0' : $texte;
    }

    private static function lire(): array
    {
        $chemin = storage_path(self::FICHIER);

        if (! is_file($chemin)) {
            return [];
        }

        $poignee = @fopen($chemin, 'r');

        if ($poignee === false) {
            return [];
        }

        $donnees = [];

        if (flock($poignee, LOCK_SH)) {
            $contenu = stream_get_contents($poignee);
            $decodees = json_decode($contenu === false ? '{}' : $contenu, true);
            $donnees = is_array($decodees) ? $decodees : [];
            flock($poignee, LOCK_UN);
        }

        fclose($poignee);

        return $donnees;
    }

    private static function muter(callable $mutation): void
    {
        $chemin = storage_path(self::FICHIER);
        $dossier = dirname($chemin);

        if (! is_dir($dossier) && ! @mkdir($dossier, 0775, true) && ! is_dir($dossier)) {
            return;
        }

        $poignee = @fopen($chemin, 'c+');

        if ($poignee === false) {
            return;
        }

        if (! flock($poignee, LOCK_EX)) {
            fclose($poignee);

            return;
        }

        $contenu = stream_get_contents($poignee);
        $donnees = json_decode($contenu === false ? '{}' : $contenu, true);

        if (! is_array($donnees)) {
            $donnees = [];
        }

        $donnees['compteurs'] ??= [];
        $donnees['histogrammes'] ??= [];

        $mutation($donnees);

        ftruncate($poignee, 0);
        rewind($poignee);
        fwrite($poignee, (string) json_encode(
            $donnees,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        ));
        fflush($poignee);
        flock($poignee, LOCK_UN);
        fclose($poignee);
    }
}
