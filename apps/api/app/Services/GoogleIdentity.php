<?php

namespace App\Services;

use Google\Client;
use UnexpectedValueException;

class GoogleIdentity
{
    public function configured(): bool
    {
        return trim((string) config('services.google.client_id')) !== '';
    }

    public function subject(string $token): ?string
    {
        $client = new Client(['client_id' => (string) config('services.google.client_id')]);
        try {
            $claims = $client->verifyIdToken($token);
        } catch (UnexpectedValueException) {
            return null;
        }

        $subject = is_array($claims) ? ($claims['sub'] ?? null) : null;

        return is_string($subject) && $subject !== '' && strlen($subject) <= 255 ? $subject : null;
    }
}
