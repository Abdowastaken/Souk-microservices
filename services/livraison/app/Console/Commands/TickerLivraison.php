<?php

namespace App\Console\Commands;

use App\Messaging\RelaisOutbox;
use App\Services\DispatchLivraison;
use Illuminate\Console\Command;
use Throwable;

/**
 * Horloge du dispatch, toutes les INTERVALLE_TICKER_S secondes (2 par défaut) :
 *  1. expire les offres échues et sollicite le livreur suivant ;
 *  2. lance le dispatch des missions en recherche sans offre en attente ;
 *  3. publie les événements de l'outbox sur RabbitMQ.
 *
 * Chaque étape est isolée : une erreur (RabbitMQ ou auth-users arrêté) est
 * journalisée et l'étape est reprise au tour suivant. Un fichier de battement
 * (storage/app/ticker.battement) sert au healthcheck Docker.
 */
class TickerLivraison extends Command
{
    protected $signature = 'livraison:ticker {--une-fois : Un seul passage, puis arrêt}';

    protected $description = 'Expire les offres, envoie les suivantes et publie l’outbox (boucle)';

    private bool $arret = false;

    public function handle(DispatchLivraison $dispatch, RelaisOutbox $relais): int
    {
        if (function_exists('pcntl_async_signals')) {
            pcntl_async_signals(true);
            pcntl_signal(SIGTERM, fn () => $this->arret = true);
            pcntl_signal(SIGINT, fn () => $this->arret = true);
        }

        $intervalle = max(1, (int) config('livraison.intervalle_ticker_s'));

        do {
            $this->etape('expiration', fn () => $dispatch->expirerOffres());
            $this->etape('dispatch', fn () => $dispatch->dispatcherEnAttente());
            $this->etape('outbox', function () use ($relais) {
                $resultat = $relais->relayer();

                return $resultat['publies'] + $resultat['echecs'];
            });

            @file_put_contents(storage_path('app/ticker.battement'), (string) time());

            if ($this->option('une-fois')) {
                break;
            }

            sleep($intervalle);
        } while (! $this->arret);

        return self::SUCCESS;
    }

    /**
     * @param  callable(): int  $traitement
     */
    private function etape(string $nom, callable $traitement): void
    {
        try {
            $nombre = $traitement();

            if ($nombre > 0) {
                $this->line(sprintf('[%s] %s : %d', now()->format('H:i:s'), $nom, $nombre));
            }
        } catch (Throwable $exception) {
            $this->error(sprintf('[%s] %s en erreur : %s', now()->format('H:i:s'), $nom, $exception->getMessage()));
        }
    }
}
