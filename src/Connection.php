<?php

namespace ClientFence\Flarum;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

final readonly class Connection
{
    private function __construct(public string $portal, public string $name, public string $id, private string $key)
    {
    }

    public static function decode(mixed $code): ?self
    {
        if (!is_string($code) || !preg_match('/^cff_([a-zA-Z0-9_-]+)$/D', $code, $match)) {
            return null;
        }

        $data = json_decode(base64_decode(strtr($match[1], '-_', '+/'), true));
        $portal = $data->portal ?? null;
        if (($data->v ?? null) !== 1
            || !is_string($portal) || !filter_var($portal, FILTER_VALIDATE_URL)
            || !str_starts_with($portal, 'https://') || strpbrk($portal, '@?#') !== false
            || !is_string($data->name ?? null) || trim($data->name) === ''
            || !is_string($data->id ?? null) || !preg_match('/^[a-f0-9]{16}$/iD', $data->id)
            || !is_string($data->key ?? null) || !preg_match('/^[a-f0-9]{64}$/iD', $data->key)) {
            return null;
        }

        return new self(rtrim($portal, '/'), $data->name, $data->id, $data->key);
    }

    public function secret(): string
    {
        return hash_hmac('sha256', 'oauth', $this->key);
    }

    public function signature(string $method, string $path, string $time, string $body): string
    {
        $message = "$method\n$path\n$time\n".hash('sha256', $body);

        return hash_hmac('sha256', $message, hash_hmac('sha256', 'messages', $this->key));
    }

    public function accepts(string $method, string $path, string $time, string $body, string $signature): bool
    {
        return ctype_digit($time) && abs(time() - (int) $time) <= 300
            && hash_equals($this->signature($method, $path, $time, $body), $signature);
    }

    public function post(string $endpoint, array $data): ?array
    {
        $url = $this->portal.'/flarum/'.$endpoint;
        $body = json_encode($data, JSON_THROW_ON_ERROR);
        $time = (string) time();

        try {
            $response = (new Client())->post($url, [
                'timeout' => 5,
                'allow_redirects' => false,
                'headers' => [
                    'Content-Type' => 'application/json',
                    'X-ClientFence-Time' => $time,
                    'X-ClientFence-Signature' => $this->signature('POST', parse_url($url, PHP_URL_PATH), $time, $body),
                ],
                'body' => $body,
            ]);
        } catch (GuzzleException) {
            return null;
        }

        $result = json_decode((string) $response->getBody(), true);

        return $response->getStatusCode() === 200 && is_array($result) ? $result : null;
    }
}
