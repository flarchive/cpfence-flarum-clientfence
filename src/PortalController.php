<?php

namespace ClientFence\Flarum;

use Flarum\Extension\ExtensionManager;
use Flarum\Http\UrlGenerator;
use Flarum\User\LoginProvider;
use Laminas\Diactoros\Response\EmptyResponse;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class PortalController implements RequestHandlerInterface
{
    public function __construct(
        private Provider $provider,
        private UrlGenerator $url,
        private ExtensionManager $extensions,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $base = $this->url->to('api')->base();
        $path = parse_url($base, PHP_URL_PATH).$request->getUri()->getPath();
        $body = (string) $request->getBody();
        if (!str_starts_with($base, 'https://') || !$this->provider->connection()?->accepts(
            $request->getMethod(),
            $path,
            $request->getHeaderLine('X-ClientFence-Time'),
            $body,
            $request->getHeaderLine('X-ClientFence-Signature')
        )) {
            return new EmptyResponse(401);
        }

        $route = $request->getAttribute('routeName');
        if ($route === 'clientfence.groups') {
            return new JsonResponse(['groups' => Groups::available()->get(['id', 'name_singular as name', 'color'])]);
        }

        $data = json_decode($body);
        if ($route === 'clientfence.unlink') {
            if (!is_string($data->person ?? null) || $data->person === '') {
                return new EmptyResponse(400);
            }

            if ($link = Members::link($data->person)) {
                $link->getConnection()->transaction(function () use ($link) {
                    Groups::sync($link->user, []);
                    $link->delete();
                });
            }

            return new JsonResponse(['ok' => true]);
        }

        if (!is_bool($data->sync_names ?? null) || !is_array($data->members ?? null) || count($data->members) > 100) {
            return new EmptyResponse(400);
        }
        foreach ($data->members as $member) {
            if (!is_string($member->person ?? null) || $member->person === ''
                || !is_string($member->name ?? null) || !Groups::valid($member->groups ?? null)) {
                return new EmptyResponse(400);
            }
        }

        $links = LoginProvider::where('provider', 'clientfence')
            ->whereIn('identifier', array_column($data->members, 'person'))
            ->with('user')->get()->keyBy('identifier');
        $syncNames = $data->sync_names && $this->extensions->isEnabled('flarum-nicknames');
        $members = [];
        foreach ($data->members as $member) {
            $user = $links->get($member->person)?->user;
            if (!$user) {
                $members[] = ['person' => $member->person, 'linked' => false];
                continue;
            }

            Groups::sync($user, $member->groups);
            if ($syncNames) {
                $user->nickname = $member->name;
                $user->save();
            }
            $members[] = Members::details($user, $member->person, true);
        }

        return new JsonResponse(['members' => $members]);
    }
}
