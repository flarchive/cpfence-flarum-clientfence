<?php

namespace ClientFence\Flarum\Tests;

use ClientFence\Flarum\Connection;
use ClientFence\Flarum\Groups;
use ClientFence\Flarum\Members;
use ClientFence\Flarum\Provider;
use Flarum\Forum\Auth\Registration;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\ConnectionInterface;
use League\OAuth2\Client\Provider\GenericResourceOwner;
use PHPUnit\Framework\TestCase;

final class ExtensionTest extends TestCase
{
    private function code(string $portal): string
    {
        $json = json_encode(['v' => 1, 'portal' => $portal, 'name' => 'Example Host', 'id' => '0123456789abcdef', 'key' => str_repeat('ab', 32)]);

        return 'cff_'.rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }

    public function test_connection_code(): void
    {
        $code = $this->code('https://portal.example/billing/');
        $connection = Connection::decode($code);
        self::assertSame('https://portal.example/billing', $connection->portal);
        self::assertSame('Example Host', $connection->name);
        self::assertSame('0123456789abcdef', $connection->id);
        self::assertSame(hash_hmac('sha256', 'oauth', str_repeat('ab', 32)), $connection->secret());
        self::assertNull(Connection::decode(substr($code, 4)));
        self::assertNull(Connection::decode($code.'='));
        self::assertNull(Connection::decode($this->code('http://portal.example')));
    }

    public function test_signed_messages(): void
    {
        $connection = Connection::decode($this->code('https://portal.example'));
        $path = '/forum/api/clientfence/members';
        $body = '{"members": []}';
        $key = hash_hmac('sha256', 'messages', str_repeat('ab', 32));
        $now = time();
        foreach ([$now, $now - 301, $now + 310] as $time) {
            $signature = hash_hmac('sha256', "POST\n$path\n$time\n".hash('sha256', $body), $key);
            self::assertSame($time === $now, $connection->accepts('POST', $path, $time, $body, $signature));
        }
        self::assertFalse($connection->accepts('POST', $path, $now, $body.' ', $connection->signature('POST', $path, $now, $body)));
    }

    public function test_email_is_only_suggested(): void
    {
        $provider = new Provider($this->createStub(SettingsRepositoryInterface::class));
        $user = new GenericResourceOwner([
            'id' => 'client:12', 'email' => 'member@example.com', 'name' => 'Member', 'groups' => [5],
        ], 'id');
        $registration = new Registration();
        $provider->suggestions($registration, $user, 'token');

        self::assertSame('member@example.com', $registration->getSuggested()['email']);
        self::assertArrayNotHasKey('email', $registration->getProvided());
        self::assertNull($provider->getProviderVerifiedEmail($user, 'token'));
    }

    private function groupsDatabase(): ConnectionInterface
    {
        $manager = new Manager();
        $manager->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true]);
        $manager->bootEloquent();
        $db = $manager->getConnection();
        $db->statement('CREATE TABLE groups (id INTEGER PRIMARY KEY)');
        $db->statement('CREATE TABLE group_user (user_id INTEGER, group_id INTEGER, PRIMARY KEY (user_id, group_id))');
        $migration = require __DIR__.'/../migrations/2026_01_01_000000_create_clientfence_groups.php';
        $migration['up']($db->getSchemaBuilder());
        $db->statement('INSERT INTO groups VALUES (1), (2), (3), (4), (5), (6)');

        return $db;
    }

    public function test_only_groups_added_by_the_extension_are_removed(): void
    {
        $db = $this->groupsDatabase();
        $user = new User();
        $user->id = 31;
        $user->groups()->attach(4);

        Groups::sync($user, [1, 2, 3, 4, 5, 6, 99]);
        self::assertEqualsCanonicalizing([4, 5, 6], $user->groups()->allRelatedIds()->all());
        Groups::sync($user, [6]);
        self::assertEqualsCanonicalizing([4, 6], $user->groups()->allRelatedIds()->all());
        Groups::sync($user, []);
        self::assertSame([4], $user->groups()->allRelatedIds()->all());
        self::assertSame(0, $db->table('clientfence_groups')->count());
    }

    public function test_clear_removes_only_clientfence_group_assignments_links_and_tokens(): void
    {
        $db = $this->groupsDatabase();
        $db->statement('INSERT INTO group_user VALUES (31, 4), (31, 5), (32, 5)');
        $db->statement('INSERT INTO clientfence_groups VALUES (31, 5)');
        foreach (['login_providers', 'registration_tokens'] as $table) {
            $db->statement("CREATE TABLE $table (provider TEXT)");
            $db->table($table)->insert([['provider' => 'clientfence'], ['provider' => 'github']]);
        }

        Members::clear($db);

        $groups = $db->table('group_user')->orderBy('user_id')->get()->map(static fn ($row) => [$row->user_id, $row->group_id]);
        self::assertSame([[31, 4], [32, 5]], $groups->all());
        self::assertSame(0, $db->table('clientfence_groups')->count());
        self::assertSame(['github'], $db->table('login_providers')->pluck('provider')->all());
        self::assertSame(['github'], $db->table('registration_tokens')->pluck('provider')->all());
    }
}
