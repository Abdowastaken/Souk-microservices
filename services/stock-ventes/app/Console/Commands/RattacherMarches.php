<?php

namespace App\Console\Commands;

use App\Exceptions\ServiceIndisponible;
use App\Models\Stock;
use App\Services\ClientAuthUsers;
use Illuminate\Console\Command;

/**
 * Renseigne stocks.marche_id pour les stocks créés avant SOUK-36 : le marché
 * est celui du marchand, lu dans auth-users (une requête par marchand).
 * Idempotent : seuls les stocks sans marché sont modifiés, sauf --tous.
 */
class RattacherMarches extends Command
{
    protected $signature = 'stocks:rattacher-marches {--tous : Recalcule aussi les stocks déjà rattachés}';

    protected $description = 'Rattache chaque stock au marché de son marchand (auth-users)';

    public function handle(ClientAuthUsers $authUsers): int
    {
        $marchands = Stock::query()
            ->when(! $this->option('tous'), fn ($q) => $q->whereNull('marche_id'))
            ->distinct()
            ->orderBy('marchand_id')
            ->pluck('marchand_id');

        if ($marchands->isEmpty()) {
            $this->info('Tous les stocks sont déjà rattachés à un marché.');

            return self::SUCCESS;
        }

        $modifies = 0;
        $echecs = 0;

        foreach ($marchands as $marchandId) {
            try {
                $marchand = $authUsers->marchand((string) $marchandId);
            } catch (ServiceIndisponible $exception) {
                $this->error('auth-users indisponible : '.$exception->getMessage());

                return self::FAILURE;
            }

            if ($marchand === null || ($marchand['marche_id'] ?? null) === null) {
                $this->warn("Marchand {$marchandId} : introuvable ou sans marché, stocks laissés tels quels.");
                $echecs++;

                continue;
            }

            $nombre = Stock::query()
                ->where('marchand_id', $marchandId)
                ->when(! $this->option('tous'), fn ($q) => $q->whereNull('marche_id'))
                ->update(['marche_id' => $marchand['marche_id']]);

            $this->line("Marchand {$marchandId} : {$nombre} stock(s) rattaché(s) au marché {$marchand['marche_id']}.");
            $modifies += $nombre;
        }

        $this->info("{$modifies} stock(s) rattaché(s), {$echecs} marchand(s) non résolu(s).");

        return $echecs === 0 ? self::SUCCESS : self::FAILURE;
    }
}
