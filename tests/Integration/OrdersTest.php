<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Test\Integration;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\Group;
use Polkurier\Webservice\Dto\Request\Order\AcceptOrderIndividualPricingMessage;
use Polkurier\Webservice\Dto\Request\Order\CancelOrderMessage;
use Polkurier\Webservice\Dto\Request\Order\GetDocumentMessage;
use Polkurier\Webservice\Dto\Request\Order\GetOrderFileMessage;
use Polkurier\Webservice\Dto\Request\Order\GetOrdersMessage;
use Polkurier\Webservice\Dto\Request\Order\GetStatusMessage;
use Polkurier\Webservice\Dto\Request\Order\MultiPickupAvailabilityRequestMessage;
use Polkurier\Webservice\Dto\Request\Order\MultiPickupRequestMessage;
use Polkurier\Webservice\Enum\Order\ShipmentTypeEnum;

/**
 * One order placed, read back in every way and cancelled.
 */
#[Group('integration')]
#[CoversNothing]
final class OrdersTest extends IntegrationTestCase
{
    public function testAnOrderIsPricedByEveryCarrier(): void
    {
        self::assertNotEmpty($this->sdk->orders()->orderValuation(self::order()));
    }

    public function testAnOrderIsPricedByOneCarrier(): void
    {
        $quotes = $this->sdk->orders()->orderValuation(self::order(), 'DPD');

        self::assertCount(1, $quotes);
    }

    public function testOrdersReadAsAPage(): void
    {
        $page = $this->sdk->orders()->getOrders(new GetOrdersMessage(pageSize: 5, page: 1));

        self::assertLessThanOrEqual(5, \count($page->result));
    }

    public function testAnOrderIsPlaced(): string
    {
        self::requireDisposableData();

        $created = $this->sdk->orders()->createOrder(self::order());

        self::assertNotSame('', $created->orderNumber);

        return $created->orderNumber;
    }

    #[Depends('testAnOrderIsPlaced')]
    public function testTheOrderReadsBackByItsNumber(string $orderNumber): void
    {
        $page = $this->sdk->orders()->getOrders(new GetOrdersMessage(orderNo: $orderNumber));

        self::assertSame($orderNumber, $page->result[0]->getNumber());
    }

    #[Depends('testAnOrderIsPlaced')]
    public function testTheOrderHasAStatus(string $orderNumber): void
    {
        $this->assertReads(fn() => $this->sdk->orders()->getStatus(new GetStatusMessage(orderNo: $orderNumber)));
    }

    #[Depends('testAnOrderIsPlaced')]
    public function testTheOrderHasALabelAndAProtocol(string $orderNumber): void
    {
        $label = $this->sdk->orders()->getLabel(new GetDocumentMessage(orderNo: [$orderNumber]));
        $protocol = $this->sdk->orders()->getProtocol(new GetDocumentMessage(orderNo: [$orderNumber]));

        self::assertNotSame('', $label->file);
        self::assertNotSame('', $protocol->file);
    }

    #[Depends('testAnOrderIsPlaced')]
    public function testAnUnknownOrderFileIsNotFound(string $orderNumber): void
    {
        self::assertApiError(
            fn() => $this->sdk->orders()->getOrderFile(
                new GetOrderFileMessage(orderNo: $orderNumber, filename: 'potwierdzenie.pdf'),
            ),
            'NOT_FOUND',
        );
    }

    /**
     * Accepting an offer e-mails the pricing department, so only the sandbox's refusal is checked.
     */
    public function testTheSandboxRefusesToAcceptAnOffer(): void
    {
        self::requireSandbox();

        self::assertApiError(
            fn() => $this->sdk->orders()->acceptOrderIndividualPricing(
                new AcceptOrderIndividualPricingMessage(orderNo: '12345-678'),
            ),
            'FORBIDDEN',
        );
    }

    public function testACollectivePickupIsChecked(): void
    {
        $this->assertReads(fn() => $this->sdk->orders()->isMultiPickupAvailable(
            new MultiPickupAvailabilityRequestMessage(
                courier: 'DPD',
                packs: [self::pack()],
                senderPostCode: '61-001',
                shipmentType: ShipmentTypeEnum::Box,
            ),
        ));
    }

    #[Depends('testAnOrderIsPlaced')]
    public function testACollectivePickupReportsEachOrder(string $orderNumber): void
    {
        $day = self::nextWorkday();
        $result = $this->sdk->orders()->createMultiOrderPickup(new MultiPickupRequestMessage(
            pickupDate: $day,
            pickupTimeFrom: $day->setTime(10, 0),
            pickupTimeTo: $day->setTime(14, 0),
            orders: [$orderNumber, '1-999999'],
        ));

        self::assertCount(2, [...$result->success, ...$result->failed]);
    }

    #[Depends('testAnOrderIsPlaced')]
    public function testTheOrderIsCancelled(string $orderNumber): void
    {
        self::assertTrue(
            $this->sdk->orders()->cancelOrder(new CancelOrderMessage(orderNo: $orderNumber))->cancellation,
        );
    }

    /**
     * The files are asked for with the order, because the list leaves them out by default. An
     * order has none until the carrier issues one, which it may not have done yet.
     */
    #[Depends('testAnOrderIsPlaced')]
    public function testAnOrderFileReads(string $orderNumber): void
    {
        $page = $this->sdk->orders()->getOrders(new GetOrdersMessage(orderNo: $orderNumber, files: true));
        $files = $page->result[0]->getFiles() ?? [];
        if ($files === []) {
            self::markTestSkipped('The order carries no files.');
        }

        $file = $this->sdk->orders()->getOrderFile(
            new GetOrderFileMessage(orderNo: $orderNumber, filename: $files[0]->name),
        );

        self::assertSame($files[0]->name, $file->name);
        self::assertNotSame('', $file->file);
    }
}
