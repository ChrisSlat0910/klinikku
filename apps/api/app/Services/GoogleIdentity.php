<?php

namespace App\Services;

use Google\Client;
use UnexpectedValueException;

class GoogleIdentity
{
    public function __construct(private Client $client) {}

    public function configured(): bool
    {
        return trim((string) config('services.google.client_id')) !== '';
    }

    public function subject(string $token): ?string
    {
        if (! $this->configured()) {
            return null;
        }

        $audience = trim((string) config('services.google.client_id'));
        $this->client->setClientId($audience);
        try {
            $claims = $this->client->verifyIdToken($token);
        } catch (UnexpectedValueException) {
            return null;
        }

        if (! is_array($claims) || ($claims['aud'] ?? null) !== $audience
            || ! in_array($claims['iss'] ?? null, ['accounts.google.com', 'https://accounts.google.com'], true)
            || ! is_int($claims['exp'] ?? null) || $claims['exp'] <= time()) {
            return null;
        }

        $subject = $claims['sub'] ?? null;

        return is_string($subject) && $subject !== '' && strlen($subject) <= 255 ? $subject : null;
    }
}
