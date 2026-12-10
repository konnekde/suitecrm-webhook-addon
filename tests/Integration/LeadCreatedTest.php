<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Integration;

/** Scenario: creating a lead sends the created message to konnek with the right headers, signature and payload. */
final class LeadCreatedTest extends WebhookTestCase
{
    public function testCreatingALeadSendsTheCreatedMessageToKonnek(): void
    {
        $this->konnek->answersPostWith(self::PATH, 200);
        $this->subscribeTo('Leads', ['created']);

        $leadId = $this->suiteCrm->createLead('Berg', 'Asked for an offer');

        $delivery = $this->suiteCrm->awaitDelivery($leadId);
        $received = $this->konnek->received(self::PATH);
        self::assertCount(1, $received, 'konnek received one message');
        $request = $received[0];
        self::assertSame('POST', $request['method']);
        self::assertSame('application/json', $request['headers']['content-type']);
        self::assertSame('Bearer ' . self::KEY, $request['headers']['authorization']);
        self::assertMatchesRegularExpression(self::UUID, $request['headers']['konnek-delivery-id']);
        $this->assertSignedWith($request, self::SECRET);

        $message = $this->messageIn($request);
        self::assertSame('created', $message['event']);
        self::assertSame('Leads', $message['module']);
        self::assertSame($leadId, $message['record_id']);
        self::assertSame('New Leads', $message['subscription']);
        self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $message['occurred_at']);
        self::assertEqualsWithDelta(time(), strtotime($message['occurred_at']), 60);
        self::assertSame('Berg', $message['record']['last_name']);
        self::assertSame('Asked for an offer', $message['record']['description']);
        foreach (['related_module', 'related_id', 'relationship'] as $key) {
            self::assertArrayNotHasKey($key, $message);
        }
        $keys = array_keys($message['record']);
        sort($keys);
        self::assertSame($this->goldenKeys('lead_record_keys.json'), $keys, 'the fields of a lead record');

        self::assertSame('sent', $delivery['status']);
    }

    /** @return list<string> */
    private function goldenKeys(string $file): array
    {
        /** @var list<string> $keys */
        $keys = json_decode((string) file_get_contents(__DIR__ . '/golden/' . $file), true, 512, JSON_THROW_ON_ERROR);
        sort($keys);

        return $keys;
    }
}
