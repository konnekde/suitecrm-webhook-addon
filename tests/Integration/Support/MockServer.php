<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Integration\Support;

use GuzzleHttp\Client;

/** konnek, as the tests see it: a MockServer that answers the add-on and records what the add-on sent. */
final class MockServer
{
    private Client $api;

    /** @param string $networkUrl where SuiteCRM reaches MockServer; $hostPort where the tests reach its REST API */
    public function __construct(private string $networkUrl, private int $hostPort)
    {
        $this->api = new Client(['base_uri' => $this->apiUrl()]);
    }

    /** Where this host reaches MockServer's REST API. */
    public function apiUrl(): string
    {
        return "http://127.0.0.1:$this->hostPort";
    }

    /** The address a subscription sends to for this path. */
    public function url(string $path): string
    {
        return $this->networkUrl . $path;
    }

    public function reset(): void
    {
        $this->api->put('/mockserver/reset');
    }

    /**
     * Makes konnek answer a POST to this path. Answers can queue up: one that holds for $times requests is followed by
     * the next that was set, and an unlimited one (the default) answers every request left.
     *
     * @param array<string, string> $headers
     */
    public function answersPostWith(
        string $path,
        int $status,
        array $headers = [],
        ?string $body = null,
        int $delaySeconds = 0,
        ?int $times = null,
    ): void {
        $answer = ['statusCode' => $status];
        foreach ($headers as $name => $value) {
            $answer['headers'][$name] = [$value];
        }
        if ($body !== null) {
            $answer['body'] = $body;
        }
        if ($delaySeconds > 0) {
            $answer['delay'] = ['timeUnit' => 'SECONDS', 'value' => $delaySeconds];
        }
        $expectation = ['httpRequest' => ['method' => 'POST', 'path' => $path], 'httpResponse' => $answer];
        if ($times !== null) {
            $expectation['times'] = ['remainingTimes' => $times, 'unlimited' => false];
        }
        $this->api->put('/mockserver/expectation', ['json' => $expectation]);
    }

    /** Where GitHub's latest release of the add-on is asked for, once SuiteCRM is told to ask here. */
    public const LATEST_RELEASE = '/repos/konnekde/suitecrm-webhook-addon/releases/latest';

    /**
     * Answers as GitHub does for the add-on's latest release: the release, then its zip and the zip's checksum file
     * where each is given (a file not given is not found).
     */
    public function servesRelease(string $version, ?string $zip = null, ?string $checksum = null): void
    {
        $zipName = "suitecrm-webhooks-$version.zip";
        $files = [$zipName => $zip, "$zipName.sha256" => $checksum];
        $assets = [];
        foreach ($files as $name => $bytes) {
            $assets[] = ['name' => $name, 'browser_download_url' => $this->url("/download/$name")];
            if ($bytes !== null) {
                $this->answersGetWith("/download/$name", 200, $bytes);
            }
        }
        $this->answersGetWith(self::LATEST_RELEASE, 200, (string) json_encode([
            'tag_name' => "v$version",
            'html_url' => "https://github.com/konnekde/suitecrm-webhook-addon/releases/tag/v$version",
            'assets' => $assets,
        ]));
    }

    /**
     * Makes it answer a GET to this path with these bytes, as GitHub answers for a release and its files.
     *
     * @param array<string, string> $headers
     */
    public function answersGetWith(string $path, int $status, string $body = '', array $headers = []): void
    {
        $answer = ['statusCode' => $status, 'body' => ['type' => 'BINARY', 'base64Bytes' => base64_encode($body)]];
        foreach ($headers as $name => $value) {
            $answer['headers'][$name] = [$value];
        }
        $this->api->put('/mockserver/expectation', ['json' => [
            'httpRequest' => ['method' => 'GET', 'path' => $path],
            'httpResponse' => $answer,
        ]]);
    }

    /**
     * What it received on this path, oldest first. A body is the bytes as they came (MockServer's parsed JSON would
     * lose the exact text a signature is made of), and a header has one value, under its lower-cased name.
     *
     * @return list<array{method: string, headers: array<string, string>, body: string}>
     */
    public function received(string $path): array
    {
        $response = $this->api->put('/mockserver/retrieve', [
            'query' => ['type' => 'REQUESTS'],
            'json' => ['path' => $path],
        ]);

        /** @var list<array{method: string, headers: array<string, list<string>>, body: array{rawBytes?: string}}> $requests */
        $requests = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        return array_map(
            static fn(array $request): array => [
                'method' => $request['method'],
                'headers' => array_change_key_case(
                    array_map(static fn(array $values): string => $values[0], $request['headers'])
                ),
                'body' => (string) base64_decode($request['body']['rawBytes'] ?? '', true),
            ],
            $requests
        );
    }
}
