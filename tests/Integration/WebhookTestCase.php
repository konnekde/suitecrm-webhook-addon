<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Integration;

use Konnek\WebhookAddon\Tests\Integration\Support\MockServer;
use Konnek\WebhookAddon\Tests\Integration\Support\Stack;
use Konnek\WebhookAddon\Tests\Integration\Support\SuiteCrm;
use PHPUnit\Framework\TestCase;

/**
 * What a test of the add-on shares: the one running stack, konnek forgotten before it and what it made removed after.
 *
 * @phpstan-type Message array{
 *     event: string,
 *     module: string,
 *     record_id: string|null,
 *     occurred_at: string,
 *     subscription: string,
 *     record: array<string, mixed>,
 *     ...<string, mixed>
 * }
 */
abstract class WebhookTestCase extends TestCase
{
    protected const PATH = '/hooks/konnek';
    protected const KEY = 'test-key';
    protected const SECRET = 'test-signing-secret';
    protected const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    protected SuiteCrm $suiteCrm;

    protected MockServer $konnek;

    protected function setUp(): void
    {
        $stack = Stack::get();
        $this->suiteCrm = $stack->suiteCrm;
        $this->konnek = $stack->konnek;
        $this->konnek->reset();
    }

    protected function tearDown(): void
    {
        $this->suiteCrm->removeWhatTheTestMade();
    }

    /**
     * A subscription as an admin makes it, sending to konnek at PATH with KEY and SECRET.
     *
     * @param list<string> $events
     */
    protected function subscribeTo(string $module, array $events, bool $active = true): string
    {
        return $this->suiteCrm->createSubscription(
            'New ' . $module,
            $module,
            $events,
            $this->konnek->url(self::PATH),
            self::KEY,
            self::SECRET,
            $active
        );
    }

    /**
     * The messages konnek received on PATH, oldest first, once every background send has ended.
     *
     * @return list<Message>
     */
    protected function messagesReceived(): array
    {
        $this->suiteCrm->awaitNoSendInTheBackground();

        return array_map($this->messageIn(...), $this->konnek->received(self::PATH));
    }

    /**
     * The message a request carried.
     *
     * @param array{body: string} $request
     *
     * @return Message
     */
    protected function messageIn(array $request): array
    {
        /** @var Message $message */
        $message = json_decode($request['body'], true, 512, JSON_THROW_ON_ERROR);

        return $message;
    }

    /** SuiteCRM reads a save in the second a record was created in as its create, so a change waits that second out. */
    protected function aSecondPasses(): void
    {
        usleep((int) ((1.05 - fmod(microtime(true), 1.0)) * 1_000_000));
    }

    /** @param array{headers: array<string, string>, body: string} $request */
    protected function assertSignedWith(array $request, string $secret): void
    {
        self::assertSame(
            'sha256=' . hash_hmac('sha256', $request['body'], $secret),
            $request['headers']['konnek-signature']
        );
    }
}
