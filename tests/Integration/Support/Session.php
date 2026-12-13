<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Integration\Support;

use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;

/** One user of SuiteCRM in a browser's place: signed in on the legacy login form and on SuiteCRM 8's own login. */
final class Session
{
    private ?Client $legacy = null;
    private ?Client $api = null;
    private CookieJar $apiCookies;

    public function __construct(
        private string $url,
        private string $legacyPath,
        private string $user,
        private string $password,
    ) {
        $this->apiCookies = new CookieJar();
    }

    /** The older screens, signed in on the legacy login form. SuiteCRM refuses a page opened with no referer. */
    public function legacy(): Client
    {
        if ($this->legacy !== null) {
            return $this->legacy;
        }
        $client = new Client([
            'base_uri' => $this->url,
            'cookies' => true,
            'headers' => ['Referer' => $this->url . '/'],
        ]);
        $client->get($this->legacyPath . '/index.php?action=Login&module=Users');
        $client->post($this->legacyPath . '/index.php', ['form_params' => [
            'module' => 'Users',
            'action' => 'Authenticate',
            'return_module' => 'Users',
            'return_action' => 'Login',
            'user_name' => $this->user,
            'username_password' => $this->password,
            'Login' => 'Log In',
        ]]);

        return $this->legacy = $client;
    }

    /**
     * What a browser gets for a page of the legacy screens.
     *
     * @return array{status: int, body: string}
     */
    public function legacyGet(string $path): array
    {
        $response = $this->legacy()->get($this->legacyPath . '/index.php?' . $path);

        return ['status' => $response->getStatusCode(), 'body' => (string) $response->getBody()];
    }

    /**
     * What a browser gets for a form of the legacy screens it sends.
     *
     * @param array<string, string|list<string>> $form
     *
     * @return array{status: int, body: string}
     */
    public function legacyPost(array $form): array
    {
        $response = $this->legacy()->post($this->legacyPath . '/index.php', ['form_params' => $form]);

        return ['status' => $response->getStatusCode(), 'body' => (string) $response->getBody()];
    }

    /**
     * What SuiteCRM 8's own screens ask the server over GraphQL, signed in on its JSON login (which wants the CSRF
     * token its cookie carries).
     *
     * @return array{status: int, body: string}
     */
    public function graphql(string $query): array
    {
        $response = $this->api()->post('/api/graphql', ['json' => ['query' => $query], 'headers' => $this->csrfHeader()]);

        return ['status' => $response->getStatusCode(), 'body' => (string) $response->getBody()];
    }

    private function api(): Client
    {
        if ($this->api !== null) {
            return $this->api;
        }
        $client = new Client(['base_uri' => $this->url, 'cookies' => $this->apiCookies, 'http_errors' => false]);
        $client->get('/');
        $login = $client->post('/login', [
            'json' => ['username' => $this->user, 'password' => $this->password],
            'headers' => $this->csrfHeader(),
        ]);
        $login->getStatusCode() === 200 || throw new \RuntimeException('SuiteCRM 8 refused ' . $this->user . ': ' . $login->getBody());

        return $this->api = $client;
    }

    /** @return array<string, string> */
    private function csrfHeader(): array
    {
        $cookie = $this->apiCookies->getCookieByName('XSRF-TOKEN');

        return ['X-XSRF-TOKEN' => $cookie === null ? '' : (string) $cookie->getValue()];
    }
}
