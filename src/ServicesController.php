<?php

namespace ClientFence\Flarum;

use Flarum\Http\RequestUtil;
use Flarum\Locale\TranslatorInterface;
use Flarum\User\LoginProvider;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class ServicesController implements RequestHandlerInterface
{
    public function __construct(private Provider $provider, private TranslatorInterface $translator)
    {
    }

    public function handle(ServerRequestInterface $request): JsonResponse
    {
        $actor = RequestUtil::getActor($request);
        $actor->assertRegistered();
        $actor->assertPermission(!$request->getAttribute('apiKey'));
        $actor->assertCan('clientfence.viewServices');

        $person = LoginProvider::where('provider', 'clientfence')
            ->where('user_id', $request->getQueryParams()['userId'])->value('identifier');
        $headers = ['Cache-Control' => 'no-store'];
        if ($person === null) {
            return new JsonResponse(['message' => $this->translator->trans('cpfence-clientfence.forum.not_linked')], 404, $headers);
        }

        $reply = $this->provider->connection()?->post('services', ['person' => $person]);
        if (!$reply || !array_key_exists('services', $reply)) {
            return new JsonResponse(['message' => $this->translator->trans('cpfence-clientfence.forum.no_answer')], 503, $headers);
        }

        return new JsonResponse($reply, 200, $headers);
    }
}
