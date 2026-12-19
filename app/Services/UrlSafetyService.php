<?php

namespace App\Services;

use App\Exceptions\VideoAnalysisException;
use Illuminate\Support\Str;

class UrlSafetyService
{
    /**
     * @return array{scheme: string, host: string}
     */
    public function validate(string $url): array
    {
        $parts = parse_url($url);
        $scheme = Str::lower((string) ($parts['scheme'] ?? ''));
        $host = Str::lower((string) ($parts['host'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user'], $parts['pass'])) {
            throw new VideoAnalysisException('Enter a public http or https video URL.');
        }

        if (isset($parts['port']) && ! in_array((int) $parts['port'], [80, 443], true)) {
            throw new VideoAnalysisException('That URL uses an unsupported network port.');
        }

        if ($this->isBlockedHost($host)) {
            throw new VideoAnalysisException('That URL points to a private or local network address.');
        }

        $addresses = [];
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $addresses[] = $host;
        } else {
            foreach (@dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $record) {
                $address = $record['ip'] ?? $record['ipv6'] ?? null;
                if (is_string($address) && $address !== '') {
                    $addresses[] = $address;
                }
            }
        }

        if ($addresses === []) {
            throw new VideoAnalysisException('The video host could not be resolved.');
        }

        foreach ($addresses as $address) {
            if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new VideoAnalysisException('That URL resolves to a private or reserved network address.');
            }
        }

        return ['scheme' => $scheme, 'host' => $host];
    }

    private function isBlockedHost(string $host): bool
    {
        return $host === 'localhost'
            || Str::endsWith($host, ['.localhost', '.local', '.internal'])
            || (filter_var($host, FILTER_VALIDATE_IP) !== false
                && ! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE));
    }
}
