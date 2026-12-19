<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

/**
 * Compte utilisateur (utilisateurs_db.utilisateurs).
 *
 * Le CIN est chiffré au repos (cast "encrypted") ; cin_hash est un HMAC-SHA256
 * calculé avec APP_KEY qui sert à l'unicité et à la recherche sans jamais
 * exposer la valeur en clair.
 */
class Utilisateur extends Model implements JWTSubject
{
    use HasFactory;

    protected $table = 'utilisateurs';

    /**
     * Profils métier rattachés au compte, chargés ensemble dans les réponses
     * d'authentification (au plus un est renseigné selon le rôle).
     */
    public const PROFILS = ['fournisseur', 'livreur', 'client'];

    protected $fillable = [
        'nom',
        'prenom',
        'date_naissance',
        'sexe',
        'cin',
        'telephone',
        'email',
        'adresse',
        'ville',
        'mot_de_passe',
        'role',
        'marche_id',
        'statut',
        'derniere_connexion',
    ];

    protected $hidden = [
        'mot_de_passe',
        'cin',
        'cin_hash',
    ];

    protected $casts = [
        'id' => 'string',
        'marche_id' => 'string',
        'date_naissance' => 'date:Y-m-d',
        'derniere_connexion' => 'datetime',
        'cin' => 'encrypted',
        'mot_de_passe' => 'hashed',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $utilisateur): void {
            if ($utilisateur->isDirty('cin')) {
                $utilisateur->cin_hash = self::hacherCin($utilisateur->cin);
            }
        });
    }

    public static function normaliserCin(?string $cin): ?string
    {
        if ($cin === null) {
            return null;
        }

        $normalise = strtoupper(preg_replace('/\s+/', '', $cin));

        return $normalise === '' ? null : $normalise;
    }

    public static function hacherCin(?string $cin): ?string
    {
        $cin = self::normaliserCin($cin);

        if ($cin === null) {
            return null;
        }

        $cle = (string) config('app.key');

        if (str_starts_with($cle, 'base64:')) {
            $cle = (string) base64_decode(substr($cle, 7));
        }

        return hash_hmac('sha256', $cin, $cle);
    }

    public function fournisseur(): HasOne
    {
        return $this->hasOne(Fournisseur::class, 'utilisateur_id');
    }

    public function livreur(): HasOne
    {
        return $this->hasOne(Livreur::class, 'utilisateur_id');
    }

    public function client(): HasOne
    {
        return $this->hasOne(Client::class, 'utilisateur_id');
    }

    public function getJWTIdentifier(): mixed
    {
        return (string) $this->getKey();
    }

    /**
     * Claims métier partagés avec les autres services : ils évitent tout appel
     * réseau pour les contrôles d'accès courants.
     */
    public function getJWTCustomClaims(): array
    {
        return [
            'role' => $this->role,
            'marche_id' => $this->marche_id !== null ? (string) $this->marche_id : null,
            'statut' => $this->statut,
        ];
    }
}
