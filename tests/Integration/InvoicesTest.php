<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Test\Integration;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use Polkurier\Webservice\Dto\Request\Invoice\GetInvoiceDocumentMessage;
use Polkurier\Webservice\Dto\Request\Invoice\GetInvoicesMessage;
use Polkurier\Webservice\Dto\Request\Invoice\GetInvoiceSummaryListMessage;
use Polkurier\Webservice\Enum\Invoice\InvoiceSummaryFormatEnum;
use Polkurier\Webservice\Enum\Invoice\InvoiceTypeEnum;

#[Group('integration')]
#[CoversNothing]
final class InvoicesTest extends IntegrationTestCase
{
    public function testInvoicesRead(): void
    {
        $this->assertReads(
            fn() => $this->sdk->invoices()->getInvoices(new GetInvoicesMessage(type: InvoiceTypeEnum::Invoice)),
        );
    }

    public function testAnInvoicePdfNeedsANumber(): void
    {
        self::assertApiError(
            fn() => self::client(validatePayloads: false)->invoices()->getInvoicePdf(
                new GetInvoiceDocumentMessage(number: ''),
            ),
            'PARAMS_IS_EMPTY',
        );
    }

    public function testASummaryOfAnUnknownInvoiceIsNotFound(): void
    {
        self::assertApiError(
            fn() => $this->sdk->invoices()->getInvoiceSummaryList(
                new GetInvoiceSummaryListMessage(number: '0000/00/0000/POL'),
            ),
            'NOT_FOUND',
        );
    }

    public function testTheInvoicePdfReads(): void
    {
        $document = $this->sdk->invoices()->getInvoicePdf(
            new GetInvoiceDocumentMessage(number: $this->anInvoiceNumber()),
        );

        self::assertNotSame('', $document->file);
        self::assertNotSame('', $document->filename);
    }

    public function testTheSummaryReadsInEveryFormat(): void
    {
        $number = $this->anInvoiceNumber();

        foreach (InvoiceSummaryFormatEnum::cases() as $format) {
            $summary = $this->sdk->invoices()->getInvoiceSummaryList(
                new GetInvoiceSummaryListMessage(number: $number, format: $format),
            );

            self::assertNotSame('', $summary->file, $format->value);
        }
    }

    /**
     * The API has no invoice to quote, so the document tests read one of the account's own.
     *
     * @return string
     */
    private function anInvoiceNumber(): string
    {
        $page = $this->sdk->invoices()->getInvoices(new GetInvoicesMessage(type: InvoiceTypeEnum::Invoice));
        if ($page->result === []) {
            self::markTestSkipped('The account has no invoice to read a document of.');
        }

        return $page->result[0]->number;
    }
}
