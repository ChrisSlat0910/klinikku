<?php

namespace Tests\Feature;

use App\Services\GoogleIdentity;
use Firebase\JWT\JWT;
use Google\Client as GoogleClient;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Tests\TestCase;

class GoogleIdentityTest extends TestCase
{
    public function test_rejects_invalid_signature_and_missing_or_wrong_required_claims(): void
    {
        config(['services.google.client_id' => 'staging-client.example.test']);
        $options = [
            'config' => __DIR__.'/../Fixtures/openssl.cnf',
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'private_key_bits' => 2048,
        ];
        $key = openssl_pkey_new($options);
        $otherKey = openssl_pkey_new($options);
        $this->assertNotFalse($key);
        $this->assertNotFalse($otherKey);
        $public = openssl_pkey_get_details($key)['rsa'];
        $base64url = static fn (string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
        $jwks = ['keys' => [[
            'kid' => 'fixture-key', 'kty' => 'RSA', 'alg' => 'RS256',
            'n' => $base64url($public['n']), 'e' => $base64url($public['e']),
        ]]];
        $response = new Response(200, ['Cache-Control' => 'max-age=600'], json_encode($jwks, JSON_THROW_ON_ERROR));
        $client = new GoogleClient;
        $client->setHttpClient(new HttpClient(['handler' => HandlerStack::create(new MockHandler(array_fill(0, 8, $response)))]));
        $identity = new GoogleIdentity($client);
        $claims = [
            'iss' => 'https://accounts.google.com', 'aud' => 'staging-client.example.test',
            'sub' => 'fixture-subject', 'exp' => time() + 60,
        ];
        $encode = static fn (array $payload, $signingKey): string => JWT::encode($payload, $signingKey, 'RS256', 'fixture-key');

        $this->assertSame('fixture-subject', $identity->subject($encode($claims, $key)));
        $this->assertNull($identity->subject($encode($claims, $otherKey)));
        $this->assertNull($identity->subject($encode(['aud' => 'another-client'] + $claims, $key)));
        $this->assertNull($identity->subject($encode(['iss' => 'https://another.example.test'] + $claims, $key)));
        $this->assertNull($identity->subject($encode(['exp' => time() - 60] + $claims, $key)));
        unset($claims['aud'], $claims['exp']);
        $this->assertNull($identity->subject($encode($claims, $key)));
    }
}
