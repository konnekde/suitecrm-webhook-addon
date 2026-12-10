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
        $this->assertCount(1, $received, 'konnek received one message');
        $request = $received[0];
        $this->assertSame('POST', $request['method']);
        $this->assertSame('application/json', $request['headers']['content-type']);
        $this->assertSame('Bearer ' . self::KEY, $request['headers']['authorization']);
        $this->assertMatchesRegularExpression(self::UUID, $request['headers']['konnek-delivery-id']);
        $this->assertSignedWith($request, self::SECRET);

        $message = json_decode($request['body'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('created', $message['event']);
        $this->assertSame('Leads', $message['module']);
        $this->assertSame($leadId, $message['record_id']);
        $this->assertSame('New Leads', $message['subscription']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $message['occurred_at']);
        $this->assertEqualsWithDelta(time(), strtotime($message['occurred_at']), 60);
        $this->assertSame('Berg', $message['record']['last_name']);
        $this->assertSame('Asked for an offer', $message['record']['description']);
        foreach (['related_module', 'related_id', 'relationship'] as $key) {
            $this->assertArrayNotHasKey($key, $message);
        }
        $keys = array_keys($message['record']);
        sort($keys);
        $this->assertSame($this->goldenKeys('lead_record_keys.json'), $keys, 'the fields of a lead record');

        $this->assertSame('sent', $delivery['status']);
    }

    /** @return list<string> */
    private function goldenKeys(string $file): array
    {
        $keys = json_decode(file_get_contents(__DIR__ . '/golden/' . $file), true, 512, JSON_THROW_ON_ERROR);
        sort($keys);

        return $keys;
    }
}
