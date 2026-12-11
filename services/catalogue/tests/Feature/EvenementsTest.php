<?php

namespace Tests\Feature;

use App\Messaging\TraitementEvenements;
use App\Models\FournisseurBloque;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Consommateur fournisseur.suspendu / fournisseur.reactive :
 * écriture dans fournisseurs_bloques et idempotence via evenements_traites.
 */
class EvenementsTest extends TestCase
{
    use DatabaseTransactions;

    private function enveloppe(string $type, string $fournisseurId, ?string $marcheId = null, ?string $id = null): array
    {
        return [
            'evenement_id' => $id ?? (string) Str::uuid(),
            'type' => $type,
            'survenu_le' => now()->toIso8601String(),
            'correlation_id' => (string) Str::uuid(),
            'payload' => [
                'fournisseur_id' => $fournisseurId,
                'utilisateur_id' => '20',
                'marche_id' => $marcheId,
            ],
        ];
    }

    public function test_suspension_insere_un_blocage_global_et_deduplique(): void
    {
        $traitement = app(TraitementEvenements::class);
        $enveloppe = $this->enveloppe('fournisseur.suspendu', '9');

        $this->assertSame('traite', $traitement->traiter($enveloppe));
        $this->assertTrue(
            FournisseurBloque::where('fournisseur_id', '9')->whereNull('marche_id')->exists(),
        );

        // Rejeu du même événement : acquitté sans second effet.
        $this->assertSame('deja_traite', $traitement->traiter($enveloppe));
        $this->assertSame(1, FournisseurBloque::where('fournisseur_id', '9')->count());
    }

    public function test_reactivation_supprime_le_blocage(): void
    {
        $traitement = app(TraitementEvenements::class);

        $traitement->traiter($this->enveloppe('fournisseur.suspendu', '9', null));

        $this->assertSame('traite', $traitement->traiter($this->enveloppe('fournisseur.reactive', '9', null)));

        $this->assertFalse(
            FournisseurBloque::where('fournisseur_id', '9')->whereNull('marche_id')->exists(),
        );
    }

    public function test_blocage_limite_a_un_marche(): void
    {
        $traitement = app(TraitementEvenements::class);

        $traitement->traiter($this->enveloppe('fournisseur.suspendu', '9', '3'));

        $this->assertTrue(
            FournisseurBloque::where('fournisseur_id', '9')->where('marche_id', '3')->exists(),
        );
        $this->assertFalse(
            FournisseurBloque::where('fournisseur_id', '9')->whereNull('marche_id')->exists(),
        );
    }

    public function test_un_type_inconnu_est_rejete(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(TraitementEvenements::class)->traiter($this->enveloppe('fournisseur.mystere', '9'));
    }
}
