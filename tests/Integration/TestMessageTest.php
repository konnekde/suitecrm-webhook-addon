<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;

/** The message an admin sends to check a subscription's connection: no record, no delivery row, a result to tell. */
final class TestMessageTest extends WebhookTestCase
{
    public function testTheTestMessageIsSignedCarriesNoRecordAndWritesNoDelivery(): void
    {
        $this->konnek->answersPostWith(self::PATH, 200);
        $subscriptionId = $this->subscribeTo('Leads', ['created']);

        $result = $this->suiteCrm->sendTestMessage($subscriptionId);

        self::assertSame('konnek accepted the test message.', $result);
        $requests = $this->konnek->received(self::PATH);
        self::assertCount(1, $requests);
        self::assertSame('POST', $requests[0]['method']);
        self::assertSame('application/json', $requests[0]['headers']['content-type']);
        self::assertSame('Bearer ' . self::KEY, $requests[0]['headers']['authorization']);
        self::assertMatchesRegularExpression(self::UUID, $requests[0]['headers']['konnek-delivery-id']);
        $this->assertSignedWith($requests[0], self::SECRET);
        $message = $this->messageIn($requests[0]);
        self::assertSame('test', $message['event']);
        self::assertSame('Leads', $message['module']);
        self::assertSame('New Leads', $message['subscription']);
        self::assertStringContainsString('"record_id":null', $requests[0]['body']);
        self::assertStringContainsString('"record":{}', $requests[0]['body']);
        self::assertSame(0, $this->suiteCrm->deliveryCount());
    }

    #[DataProvider('answersKonnekRefuses')]
    public function testAnAnswerKonnekRefusesIsReportedAndWritesNoDelivery(int $answer, string $reported): void
    {
        $this->konnek->answersPostWith(self::PATH, $answer);
        $subscriptionId = $this->subscribeTo('Leads', ['created']);

        $result = $this->suiteCrm->sendTestMessage($subscriptionId);

        self::assertSame($reported, $result);
        self::assertSame(0, $this->suiteCrm->deliveryCount());
    }

    /** @return array<string, array{int, string}> */
    public static function answersKonnekRefuses(): array
    {
        return [
            'answers 401' => [
                401,
                'konnek did not accept the key or signing secret. Create new keys in konnek and paste them here.',
            ],
            'answers 429' => [429, 'konnek received too many messages at once. Send again in a minute.'],
            'answers 500' => [500, 'konnek answered with an error (code 500).'],
        ];
    }
}
