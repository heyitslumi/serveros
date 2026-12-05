<?php

namespace App\Support\Integrations\Netbird;

use App\Support\Integrations\IntegrationFailed;
use App\Support\Integrations\PinnedAddress;
use App\Support\Integrations\ProviderClient;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * NetBird's API (api.netbird.io/api, Authorization: Token), on NetBird Cloud
 * or a self-hosted management server. Every request is pinned to the
 * management address it was given (PinnedAddress).
 */
final class NetbirdClient extends ProviderClient
{
    public const string URL = 'https://api.netbird.io';

    public function __construct(
        #[\SensitiveParameter] private readonly string $token,
        private readonly string $url = self::URL,
    ) {}

    /** The management address as it's kept, from what was typed (an /api on the end is dropped). */
    public static function normalise(?string $url): ?string
    {
        return PinnedAddress::normalise($url, '#/api$#');
    }

    protected function baseUrl(): string
    {
        return $this->url.'/api';
    }

    protected function providerName(): string
    {
        return 'NetBird';
    }

    protected function headers(): array
    {
        return ['Authorization' => 'Token '.$this->token];
    }

    protected function providerMessage(Response $response): ?string
    {
        $message = $response->json('message');

        return is_string($message) ? $message : null;
    }

    protected function request(): PendingRequest
    {
        return parent::request()->withOptions(PinnedAddress::options($this->url));
    }

    /** A redirect means the typed address isn't the one it runs at. */
    protected function decode(Response $response): array
    {
        if ($response->redirect()) {
            throw new IntegrationFailed($this->t('NetBird sent a redirect. Use the address it runs at, not one that forwards.'), IntegrationFailed::INVALID, null, 'url');
        }

        return parent::decode($response);
    }

    /**
     * Every peer on the account, with all fields.
     *
     * @return list<array<string, mixed>>
     *
     * @throws IntegrationFailed
     */
    public function peers(): array
    {
        return array_values(array_filter((array) $this->get('peers'), 'is_array'));
    }
}
