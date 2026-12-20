<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Accès en lecture aux claims du jeton, posés par VerifieJetonJwt.
 */
final class UtilisateurConnecte
{
    /**
     * @return array{id: string, role: string, marche_id: string|null, statut: string}
     */
    public static function depuis(Request $request): array
    {
        return $request->attributes->get('utilisateur', []);
    }

    public static function id(Request $request): string
    {
        return (string) (self::depuis($request)['id'] ?? '');
    }

    public static function role(Request $request): string
    {
        return (string) (self::depuis($request)['role'] ?? '');
    }

    public static function marcheId(Request $request): ?string
    {
        return self::depuis($request)['marche_id'] ?? null;
    }

    public static function estAdmin(Request $request): bool
    {
        return self::role($request) === 'admin';
    }

    /**
     * Un admin voit tous les marchés ; un responsable uniquement le sien.
     */
    public static function peutAccederAuMarche(Request $request, string $marcheId): bool
    {
        if (self::estAdmin($request)) {
            return true;
        }

        return self::marcheId($request) === (string) $marcheId;
    }
}
