<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Mission de livraison (livraison_db.livraisons).
 * Les identifiants inter-services sont des copies locales : aucune jointure
 * vers une autre base. lignes_json est un instantané des lignes de commande.
 *
 * Statuts : a_affecter (recherche d'un livreur) -> acceptee (en route vers le
 * marché) -> en_cours (récupérée, en route vers le client) -> livree ; echec
 * depuis acceptee ou en_cours ; annulee si la commande est annulée avant la
 * récupération.
 */
class Livraison extends Model
{
    protected $table = 'livraisons';

    /** Statuts où un livreur est engagé sur la course. */
    public const STATUTS_ACTIFS = ['acceptee', 'en_cours'];

    /** Une mission commence au tour de recherche 1 (DEFAULT de la colonne). */
    protected $attributes = [
        'tour_recherche' => 1,
    ];

    protected $fillable = [
        'commande_id',
        'client_id',
        'client_nom',
        'client_prenom',
        'marchand_id',
        'marche_id',
        'marche_nom',
        'marche_ville_normalisee',
        'depart_latitude',
        'depart_longitude',
        'livreur_id',
        'livreur_prenom',
        'livreur_telephone',
        'mode_livraison',
        'adresse',
        'ville',
        'destination_latitude',
        'destination_longitude',
        'telephone_client',
        'note_client',
        'date_souhaitee',
        'date_reelle',
        'montant_total',
        'frais_livraison',
        'lignes_json',
        'statut',
        'motif_echec',
        'recherche_depuis_le',
        'tour_recherche',
        'sans_livreur_le',
        'recuperee_le',
        'proche_notifie_le',
        'arrivee_le',
    ];

    protected $casts = [
        'id' => 'string',
        'commande_id' => 'string',
        'client_id' => 'string',
        'marchand_id' => 'string',
        'marche_id' => 'string',
        'livreur_id' => 'string',
        'depart_latitude' => 'float',
        'depart_longitude' => 'float',
        'destination_latitude' => 'float',
        'destination_longitude' => 'float',
        'date_souhaitee' => 'date',
        'date_reelle' => 'date',
        'montant_total' => 'decimal:2',
        'frais_livraison' => 'decimal:2',
        'lignes_json' => 'array',
        'recherche_depuis_le' => 'datetime',
        'tour_recherche' => 'integer',
        'sans_livreur_le' => 'datetime',
        'recuperee_le' => 'datetime',
        'proche_notifie_le' => 'datetime',
        'arrivee_le' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * @return HasMany<LivraisonHistorique, $this>
     */
    public function historique(): HasMany
    {
        return $this->hasMany(LivraisonHistorique::class, 'livraison_id')
            ->orderBy('created_at')
            ->orderBy('id');
    }

    /**
     * @return HasMany<OffreLivraison, $this>
     */
    public function offres(): HasMany
    {
        return $this->hasMany(OffreLivraison::class, 'livraison_id')->orderBy('rang');
    }

    /**
     * Étape lisible, partagée avec commandes (livraison_etape) et le frontend.
     */
    public function etape(): string
    {
        return match ($this->statut) {
            'a_affecter' => $this->sans_livreur_le !== null ? 'sans_livreur' : 'recherche',
            'acceptee' => 'vers_marche',
            'en_cours' => $this->arrivee_le !== null ? 'arrive' : 'vers_client',
            default => (string) $this->statut,
        };
    }

    /**
     * Moment à partir duquel le livreur peut annuler pour client injoignable.
     */
    public function annulationClientAbsentPossibleLe(): ?\Illuminate\Support\Carbon
    {
        return $this->arrivee_le?->copy()->addMinutes((int) config('livraison.delai_attente_client_min'));
    }
}
