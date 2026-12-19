<?php

namespace App\Services;

use DateInterval;
use DateTimeInterface;
use Illuminate\Support\Facades\URL;

class MediaSignedUrlService
{
    /**
     * Generate a media route signature without binding it to the current host.
     *
     * The path and query string remain covered by Laravel's HMAC signature,
     * while localhost aliases, reverse proxies, and production hostnames do
     * not invalidate an otherwise unchanged media URL.
     *
     * @param  array<string, mixed>  $parameters
     */
    public function signed(string $route, array $parameters = []): string
    {
        return URL::signedRoute($route, $parameters, absolute: false);
    }

    /**
     * Generate an expiring relative media signature.
     *
     * @param  array<string, mixed>  $parameters
     */
    public function temporary(string $route, DateTimeInterface|DateInterval|int $expiration, array $parameters = []): string
    {
        return URL::temporarySignedRoute($route, $expiration, $parameters, absolute: false);
    }
}
