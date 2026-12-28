<?php

namespace ClientFence\Flarum;

use Flarum\Api\Context;
use Flarum\Api\Endpoint\Create;
use Flarum\Api\Resource\ForumResource;
use Flarum\Api\Resource\UserResource;
use Flarum\Api\Schema\Boolean;
use Flarum\Api\Schema\Str;
use Flarum\Extend;
use Flarum\Foundation\ValidationException;
use Flarum\Frontend\Document;
use Flarum\Locale\TranslatorInterface;
use Flarum\Settings\Event\Saving;
use Flarum\User\User;
use FoF\OAuth\Events\OAuthLoginSuccessful;
use FoF\OAuth\Events\UnlinkingFromProvider;
use FoF\OAuth\Extend\RegisterProvider;
use Illuminate\Database\ConnectionInterface;

return [
    new Extend\Locales(__DIR__.'/locale'),
    new RegisterProvider(Provider::class),

    (new Extend\Frontend('forum'))
        ->js(__DIR__.'/js/dist/forum.js')
        ->css(__DIR__.'/less/forum.less'),

    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js')
        ->content(function (Document $document) {
            // FoF's generic toggle and sign-up group would conflict with the portal.
            $document->payload['fof-oauth'] = array_values(array_filter(
                $document->payload['fof-oauth'],
                fn ($provider) => $provider['name'] !== 'clientfence'
            ));
        }, -1),

    (new Extend\Event())
        ->listen(Saving::class, function (Saving $event) {
            $key = 'fof-oauth.clientfence.connection';
            if (!array_key_exists($key, $event->settings)) {
                return;
            }
            $connection = Connection::decode($event->settings[$key]);
            if (!$connection) {
                throw new ValidationException([
                    $key => resolve(TranslatorInterface::class)->trans('cpfence-clientfence.admin.invalid_code'),
                ]);
            }
            // Also after "Reset Settings", which deletes the code but keeps the links.
            if (resolve(Provider::class)->connection()?->id !== $connection->id) {
                resolve(ConnectionInterface::class)->transaction(fn (ConnectionInterface $db) => Members::clear($db));
            }
        })
        ->listen(OAuthLoginSuccessful::class, [Members::class, 'login'])
        ->listen(UnlinkingFromProvider::class, [Members::class, 'unlink']),

    (new Extend\ApiResource(UserResource::class))
        ->endpoint(Create::class, fn (Create $endpoint) => $endpoint->after(function (Context $context, User $user) {
            $token = $context->getParam('token');
            if ($token?->provider === 'clientfence') {
                resolve(Members::class)->linked($user, $token->identifier, $token->payload['groups']);
            }

            return $user;
        })),

    (new Extend\ApiResource(ForumResource::class))
        ->fields(fn () => [
            Str::make('clientFenceName')
                ->get(fn () => resolve(Provider::class)->connection()?->name),
            Boolean::make('canViewClientFenceServices')
                ->get(fn ($forum, Context $context) => $context->getActor()->can('clientfence.viewServices')),
        ]),

    (new Extend\Routes('api'))
        ->get('/clientfence/groups', 'clientfence.groups', PortalController::class)
        ->post('/clientfence/members', 'clientfence.members', PortalController::class)
        ->post('/clientfence/unlink', 'clientfence.unlink', PortalController::class)
        ->get('/clientfence/services/{userId:[0-9]+}', 'clientfence.services', ServicesController::class),

    (new Extend\Csrf())
        ->exemptRoute('clientfence.members')
        ->exemptRoute('clientfence.unlink'),
];
