<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Test\Unit\Serializer;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Polkurier\Webservice\Dto\Response\Order\OrderStatusMessage;
use Polkurier\Webservice\Dto\Response\System\CourierMessage;
use Polkurier\Webservice\Dto\Response\System\SystemInfoMessage;
use Polkurier\Webservice\Enum\Courier\CourierMessageTypeEnum;
use Polkurier\Webservice\Serializer\SerializerConfig;
use Polkurier\Webservice\Test\Support\Responses;

/**
 * Responses shaped as the API sends them still read with unknown fields rejected.
 *
 * With `strictResponses` on, a single key the response class doesn't map fails the whole call,
 * so every key the API sends has to be mapped.
 */
#[CoversNothing]
final class StrictReadingTest extends TestCase
{
    public function testACarrierNoticeOfTheMessageKindReads(): void
    {
        $notices = self::read(CourierMessage::class . '[]', [
            [
                'courier' => 'FEDEX',
                'title' => 'Płatność kartą za pobranie',
                'message' => '<p>Uwaga! Przewoźnik nalicza opłatę…</p>',
                'type' => 'MESSAGE',
                'severity' => 'WARNING',
                'priority' => 5,
            ],
        ]);

        self::assertIsArray($notices);
        self::assertCount(1, $notices);
        [$notice] = $notices;
        self::assertInstanceOf(CourierMessage::class, $notice);
        self::assertSame(CourierMessageTypeEnum::Message, $notice->type);
        self::assertSame('Płatność kartą za pobranie', $notice->title);
        self::assertSame(5, $notice->priority);
        self::assertSame(0, $notice->hideTimeout);
    }

    public function testACarrierNoticeOfTheAlertKindReads(): void
    {
        $notices = self::read(CourierMessage::class . '[]', [
            [
                'courier' => 'FEDEX',
                'message' => 'Uwaga! U przewoźnika występują chwilowe utrudnienia…',
                'type' => 'ALERT',
                'severity' => 'WARNING',
                'hide_timeout' => 4,
            ],
        ]);

        self::assertIsArray($notices);
        [$notice] = $notices;
        self::assertInstanceOf(CourierMessage::class, $notice);
        self::assertSame(CourierMessageTypeEnum::Alert, $notice->type);
        self::assertSame(4, $notice->hideTimeout);
        self::assertSame('', $notice->title);
        self::assertSame(0, $notice->priority);
    }

    public function testTheSystemInfoReadsWithItsFeatureFlags(): void
    {
        $info = self::read(SystemInfoMessage::class, [
            'verification_transfer_amount_pln' => 2,
            'regulations_acceptance_period' => 15,
            'coupons' => ['min_length' => 6],
            'tickets' => ['max_file_size' => 10485760, 'max_image_size' => 20971520, 'max_files_count' => 5],
            'security' => [
                'user_pin_min_length' => 4,
                'user_pin_max_length' => 8,
                'two_factor_code_length' => 6,
                'two_factor_resend_throttle' => 60,
            ],
            'features' => ['sample_feature' => true, 'other_feature' => false],
        ]);

        self::assertInstanceOf(SystemInfoMessage::class, $info);
        self::assertSame(['sample_feature' => true, 'other_feature' => false], $info->features);
        self::assertSame(15, $info->regulationsAcceptancePeriod);
        self::assertSame(6, $info->coupons?->minLength);
    }

    /**
     * Before a waybill, or before its first status, `get_status` leaves out `url` and `status_date`
     * altogether. That is no difference from what the SDK expects.
     */
    public function testAStatusWithoutAWaybillReadsWithoutItsLinkAndDate(): void
    {
        $status = self::read(OrderStatusMessage::class, [
            'status' => 'Oczekuje',
            'status_code' => 'O',
            'delivered_date' => null,
            'tracking' => [],
        ]);

        self::assertInstanceOf(OrderStatusMessage::class, $status);
        self::assertSame('', $status->url);
        self::assertNull($status->statusDate);
    }

    /**
     * `get_status` sends the status date to the minute, not as ISO 8601 as `get_orders` does.
     */
    public function testAStatusDateReadsToTheMinute(): void
    {
        $status = self::read(OrderStatusMessage::class, [
            'status' => 'Doręczona',
            'status_code' => 'D',
            'url' => 'https://example.com/track/12345',
            'status_date' => '2026-12-02 14:35',
            'delivered_date' => '2026-12-02',
            'tracking' => [],
        ]);

        self::assertInstanceOf(OrderStatusMessage::class, $status);
        self::assertSame('2026-12-02 14:35', $status->statusDate?->format('Y-m-d H:i'));
    }

    /**
     * @param string $format
     * @param array<array-key, mixed> $payload
     *
     * @return mixed
     */
    private static function read(string $format, array $payload): mixed
    {
        return Responses::read($format, $payload, new SerializerConfig(strictResponses: true));
    }
}
