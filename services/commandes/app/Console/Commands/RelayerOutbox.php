<?php

namespace App\Console\Commands;

use App\Messaging\RelaisOutbox;
use Illuminate\Console\Command;
use Throwable;

/**
 * Relais de l'outbox : publie en boucle les événements en attente.
 * Un fichier de battement (storage/app/outbox.battement) est réécrit à chaque
 * tour : le healthcheck Docker vérifie qu'il a moins de 30 secondes.
 */
class RelayerOutbox extends Command
{
    protected $signature = 'outbox:relayer
        {--une-fois : Un seul passage, puis arrêt}
        {--intervalle=1 : Pause entre deux passages, en secondes}';

    protected $description = 'Publie sur RabbitMQ les événements en attente de l’outbox';

    private bool $arret = false;

    public function handle(RelaisOutbox $relais): int
    {
        if (function_exists('pcntl_async_signals')) {
            pcntl_async_signals(true);
            pcntl_signal(SIGTERM, fn () => $this->arret = true);
            pcntl_signal(SIGINT, fn () => $this->arret = true);
        }

        $intervalle = max(1, (int) $this->option('intervalle'));

        do {
            try {
                $resultat = $relais->relayer();

                if ($resultat['publies'] > 0 || $resultat['echecs'] > 0) {
                    $this->line(sprintf('[outbox] %d publié(s), %d échec(s)', $resultat['publies'], $resultat['echecs']));
                }
            } catch (Throwable $exception) {
                $this->error('Relais de l’outbox en erreur : '.$exception->getMessage());
            }

            @file_put_contents(storage_path('app/outbox.battement'), (string) time());

            if ($this->option('une-fois')) {
                break;
            }

            sleep($intervalle);
        } while (! $this->arret);

        return self::SUCCESS;
    }
}
