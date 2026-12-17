<?php

namespace App\Services\Dkim;

use RuntimeException;

/**
 * Creates a 2048-bit RSA key pair for DKIM signing.
 */
class DkimKeyGenerator
{
    /**
     * @return array{private: string, public: string} private = PEM, public = base64 for the "p=" tag
     */
    public function generate(): array
    {
        foreach ($this->configCandidates() as $config) {
            $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA] + ($config ? ['config' => $config] : []);

            $key = @openssl_pkey_new($options);
            if ($key === false || ! @openssl_pkey_export($key, $private, null, $options)) {
                continue;
            }

            $details = openssl_pkey_get_details($key);
            $public = preg_replace('/-----[^-]+-----|\s+/', '', $details['key']);

            return ['private' => $private, 'public' => $public];
        }

        throw new RuntimeException('Could not create a DKIM key: OpenSSL failed ('.openssl_error_string().'). On Windows set OPENSSL_CONFIG_PATH in .env.');
    }

    /**
     * Try the system default first, then a configured or XAMPP openssl.cnf.
     *
     * @return list<string|null>
     */
    private function configCandidates(): array
    {
        $candidates = [null, config('mailserver.openssl_config'), dirname(PHP_BINARY).'/extras/ssl/openssl.cnf'];

        return array_values(array_unique(array_filter(
            $candidates,
            fn ($path) => $path === null || is_file($path),
        ), SORT_REGULAR));
    }
}
