<?php

namespace ClientFence\Flarum;

use Flarum\User\LoginProvider;
use Flarum\User\User;
use FoF\OAuth\Events\OAuthLoginSuccessful;
use FoF\OAuth\Events\UnlinkingFromProvider;
use Illuminate\Database\ConnectionInterface;

final class Members
{
    public function __construct(private Provider $provider)
    {
    }

    public static function link(string $person): ?LoginProvider
    {
        return LoginProvider::where('provider', 'clientfence')->where('identifier', $person)->first();
    }

    public static function clear(ConnectionInterface $db): void
    {
        $db->table('group_user')->whereExists(
            $db->table('clientfence_groups')
                ->whereColumn('clientfence_groups.user_id', 'group_user.user_id')
                ->whereColumn('clientfence_groups.group_id', 'group_user.group_id')
        )->delete();
        $db->table('clientfence_groups')->delete();
        $db->table('login_providers')->where('provider', 'clientfence')->delete();
        $db->table('registration_tokens')->where('provider', 'clientfence')->delete();
    }

    public static function details(User $user, string $person, bool $linked): array
    {
        return [
            'person' => $person,
            'linked' => $linked,
            'forum_id' => $user->id,
            'username' => $user->username,
        ];
    }

    public function login(OAuthLoginSuccessful $event): void
    {
        if ($event->providerName === 'clientfence' && ($link = self::link($event->identifier))) {
            $this->linked($link->user, $event->identifier, $event->userResource->toArray()['groups']);
        }
    }

    public function linked(User $user, string $person, array $groups): void
    {
        $reply = $this->provider->connection()?->post('member', self::details($user, $person, true));
        Groups::sync($user, Groups::valid($reply['groups'] ?? null) ? $reply['groups'] : $groups);
    }

    public function unlink(UnlinkingFromProvider $event): void
    {
        if ($event->provider->provider === 'clientfence') {
            Groups::sync($event->user, []);
            $this->provider->connection()?->post('member', self::details($event->user, $event->provider->identifier, false));
        }
    }
}
