<?php

namespace ClientFence\Flarum;

use Flarum\Forum\Auth\Registration;
use GuzzleHttp\Client;
use League\OAuth2\Client\Provider\GenericProvider;

final class Provider extends \FoF\OAuth\Provider
{
    public function name(): string
    {
        return 'clientfence';
    }

    public function icon(): string
    {
        return 'fas fa-shield-alt';
    }

    public function link(): string
    {
        return $this->connection()?->portal ?? '';
    }

    public function fields(): array
    {
        return [];
    }

    public function connection(): ?Connection
    {
        return Connection::decode($this->getSetting('connection'));
    }

    public function enabled(): bool
    {
        return $this->connection() !== null;
    }

    public function pkceEnabled(): bool
    {
        return true;
    }

    public function provider(string $redirectUri): GenericProvider
    {
        $connection = $this->connection();

        return new GenericProvider([
            'clientId' => $connection->id,
            'clientSecret' => $connection->secret(),
            'redirectUri' => $redirectUri,
            'urlAuthorize' => $connection->portal.'/light/flarum/authorize',
            'urlAccessToken' => $connection->portal.'/flarum/access',
            'urlResourceOwnerDetails' => $connection->portal.'/flarum/userinfo',
        ], ['httpClient' => new Client(['timeout' => 10, 'allow_redirects' => false])]);
    }

    public function suggestions(Registration $registration, mixed $user, string $token): void
    {
        $info = $user->toArray();
        $registration->suggestEmail($info['email'])
            ->suggestUsername($info['name'])
            ->setPayload(['groups' => $info['groups']]);
    }

    public function getProviderVerifiedEmail(mixed $user, string $token): ?string
    {
        return null;
    }
}
