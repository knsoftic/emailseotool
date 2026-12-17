<?php

namespace App\Services\Dns;

/**
 * Checks that a host serves a valid TLS certificate for its own name.
 */
class TlsProbe
{
    /**
     * @return array{ok: bool, message: string}
     */
    public function check(string $host, int $port, int $timeout = 6): array
    {
        $context = stream_context_create(['ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'peer_name' => $host,
            'capture_peer_cert' => true,
            'SNI_enabled' => true,
        ]]);

        $client = @stream_socket_client("ssl://{$host}:{$port}", $errno, $error, $timeout, STREAM_CLIENT_CONNECT, $context);

        if ($client === false) {
            $reason = trim((string) $error) ?: (error_get_last()['message'] ?? 'connection failed');

            return ['ok' => false, 'message' => "No valid SSL on {$host}:{$port} ({$reason})."];
        }

        $params = stream_context_get_params($client);
        fclose($client);

        $cert = isset($params['options']['ssl']['peer_certificate'])
            ? openssl_x509_parse($params['options']['ssl']['peer_certificate'])
            : false;

        $until = $cert ? date('d M Y', $cert['validTo_time_t']) : null;

        return ['ok' => true, 'message' => "Valid certificate on {$host}:{$port}".($until ? ", expires {$until}." : '.')];
    }
}
