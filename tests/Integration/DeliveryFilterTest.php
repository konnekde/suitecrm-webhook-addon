<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;

/** The administrator narrows the list of deliveries down by status, by event, or by both. */
final class DeliveryFilterTest extends WebhookTestCase
{
    private const LIST = 'module=KonnekWebhookDeliveries&action=index';

    /** @param list<string> $expected the record names listed, newest first */
    #[DataProvider('filters')]
    public function testTheListShowsOnlyTheDeliveriesOfTheChosenStatusAndEvent(string $filter, array $expected): void
    {
        $this->deliveries([
            ['Anna', 'created', 'sent'],
            ['Ben', 'created', 'failed'],
            ['Carl', 'updated', 'failed'],
            ['Dora', 'updated', 'waiting'],
        ]);

        $page = $this->suiteCrm->administrator()->legacyGet(self::LIST . $filter);

        preg_match_all('~data-field="record">([^<]*)</td>~', $page['body'], $records);
        self::assertSame($expected, $records[1]);
    }

    /** @return array<string, array{string, list<string>}> */
    public static function filters(): array
    {
        return [
            'no filter' => ['', ['Dora', 'Carl', 'Ben', 'Anna']],
            'failed' => ['&status=failed', ['Carl', 'Ben']],
            'waiting' => ['&status=waiting', ['Dora']],
            'created' => ['&event=created', ['Ben', 'Anna']],
            'failed and created' => ['&status=failed&event=created', ['Ben']],
            'nothing matches' => ['&status=sent&event=updated', []],
            'an unknown status and event' => ['&status=lost&event=moved', ['Dora', 'Carl', 'Ben', 'Anna']],
        ];
    }

    public function testTheFilterStaysChosenAndTheNextPageKeepsIt(): void
    {
        $this->deliveries(array_fill(0, 51, ['Anna', 'created', 'failed']));

        $body = $this->suiteCrm->administrator()->legacyGet(self::LIST . '&status=failed&event=created')['body'];

        preg_match_all('~<option value="(\w*)" selected>~', $body, $chosen);
        self::assertSame(['failed', 'created'], $chosen[1]);
        preg_match_all('~id="pager_next" href="([^"]*)"~', $body, $next);
        self::assertSame(
            ['index.php?module=KonnekWebhookDeliveries&amp;action=index&amp;status=failed&amp;event=created&amp;page=1'],
            $next[1]
        );
    }

    /**
     * Deliveries of leads that do not exist, one a second apart, the first the oldest.
     *
     * @param list<array{string, string, string}> $rows record name, event, status
     */
    private function deliveries(array $rows): void
    {
        $values = [];
        foreach ($rows as $second => [$name, $event, $status]) {
            $values[] = "(UUID(), NOW() - INTERVAL 1 HOUR + INTERVAL $second SECOND, 0, 'Leads', '$event', UUID(),"
                . " '$name', '$status')";
        }
        $this->suiteCrm->sql(
            'INSERT INTO konnek_webhook_deliveries (id, date_entered, deleted, module_name, event, record_id, record_name, status)'
            . ' VALUES ' . implode(', ', $values)
        );
    }
}
