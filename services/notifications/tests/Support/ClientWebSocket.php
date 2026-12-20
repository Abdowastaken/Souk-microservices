<?php

namespace Tests\Support;

use RuntimeException;

/**
 * Client WebSocket minimal (RFC 6455, texte uniquement) pour les tests de
 * bout en bout contre le vrai serveur Reverb. Les trames du client sont
 * masquées, celles du serveur ne le sont pas.
 */
final class ClientWebSocket
{
    /** @var resource */
    private $flux;

    private function __construct($flux)
    {
        $this->flux = $flux;
    }

    /**
     * Ouvre la connexion et renvoie null si le serveur est injoignable
     * (conteneur notifications-reverb absent).
     */
    public static function ouvrir(string $hote, int $port, string $chemin, string $origine, float $delai = 3.0): ?self
    {
        $flux = @stream_socket_client("tcp://{$hote}:{$port}", $code, $message, $delai);

        if ($flux === false) {
            return null;
        }

        stream_set_timeout($flux, (int) ceil($delai));

        $cle = base64_encode(random_bytes(16));
        fwrite($flux, "GET {$chemin} HTTP/1.1\r\n"
            ."Host: {$hote}:{$port}\r\n"
            ."Upgrade: websocket\r\n"
            ."Connection: Upgrade\r\n"
            ."Sec-WebSocket-Key: {$cle}\r\n"
            ."Sec-WebSocket-Version: 13\r\n"
            ."Origin: {$origine}\r\n\r\n");

        $entetes = '';

        while (! str_contains($entetes, "\r\n\r\n")) {
            $ligne = fgets($flux);

            if ($ligne === false) {
                throw new RuntimeException('Poignée de main WebSocket interrompue : '.$entetes);
            }

            $entetes .= $ligne;
        }

        if (! str_starts_with($entetes, 'HTTP/1.1 101')) {
            throw new RuntimeException('Poignée de main WebSocket refusée : '.strtok($entetes, "\r\n"));
        }

        return new self($flux);
    }

    /**
     * @param  array<string, mixed>  $message
     */
    public function envoyer(array $message): void
    {
        $donnees = json_encode($message, JSON_THROW_ON_ERROR);
        $longueur = strlen($donnees);
        $trame = chr(0x81);

        if ($longueur < 126) {
            $trame .= chr(0x80 | $longueur);
        } elseif ($longueur < 65536) {
            $trame .= chr(0x80 | 126).pack('n', $longueur);
        } else {
            $trame .= chr(0x80 | 127).pack('J', $longueur);
        }

        $masque = random_bytes(4);
        $trame .= $masque;

        for ($i = 0; $i < $longueur; $i++) {
            $trame .= $donnees[$i] ^ $masque[$i % 4];
        }

        fwrite($this->flux, $trame);
    }

    /**
     * Lit les messages jusqu'à trouver l'événement Pusher attendu.
     *
     * @return array<string, mixed>|null null si le délai expire
     */
    public function attendre(string $evenement, float $delai = 5.0): ?array
    {
        $limite = microtime(true) + $delai;

        while (microtime(true) < $limite) {
            $message = $this->lire();

            if ($message === null) {
                continue;
            }

            if (($message['event'] ?? null) === $evenement) {
                return $message;
            }
        }

        return null;
    }

    public function fermer(): void
    {
        if (is_resource($this->flux)) {
            fwrite($this->flux, chr(0x88).chr(0x80).random_bytes(4));
            fclose($this->flux);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function lire(): ?array
    {
        $entete = $this->octets(2);

        if ($entete === null) {
            return null;
        }

        $opcode = ord($entete[0]) & 0x0F;
        $longueur = ord($entete[1]) & 0x7F;

        if ($longueur === 126) {
            $longueur = unpack('n', (string) $this->octets(2))[1];
        } elseif ($longueur === 127) {
            $longueur = unpack('J', (string) $this->octets(8))[1];
        }

        $donnees = $longueur > 0 ? (string) $this->octets($longueur) : '';

        if ($opcode === 0x9) {
            // Ping de contrôle : réponse pong masquée, même contenu.
            $masque = random_bytes(4);
            $pong = chr(0x8A).chr(0x80 | strlen($donnees)).$masque;

            for ($i = 0; $i < strlen($donnees); $i++) {
                $pong .= $donnees[$i] ^ $masque[$i % 4];
            }

            fwrite($this->flux, $pong);

            return null;
        }

        if ($opcode !== 0x1) {
            return null;
        }

        $message = json_decode($donnees, true);

        return is_array($message) ? $message : null;
    }

    private function octets(int $nombre): ?string
    {
        $lus = '';

        while (strlen($lus) < $nombre) {
            $morceau = fread($this->flux, $nombre - strlen($lus));

            if ($morceau === false || $morceau === '') {
                if (stream_get_meta_data($this->flux)['timed_out'] ?? false) {
                    return $lus === '' ? null : throw new RuntimeException('Trame WebSocket tronquée.');
                }

                if (feof($this->flux)) {
                    throw new RuntimeException('Connexion WebSocket fermée par le serveur.');
                }

                continue;
            }

            $lus .= $morceau;
        }

        return $lus;
    }
}
