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
use Polkurier\Webservice\Dto\Request\Contact\GetContactFormMessage;
use Polkurier\Webservice\Dto\Request\Invoice\GetInvoicesMessage;
use Polkurier\Webservice\Dto\Request\Contact\SaveContactFormMessage;
use Polkurier\Webservice\Dto\Request\Ticket\CreateTicketMessage;
use Polkurier\Webservice\Dto\Request\Ticket\CreateTicketMessageMessage;
use Polkurier\Webservice\Dto\Request\Ticket\GetTicketMessageFileMessage;
use Polkurier\Webservice\Dto\Request\Ticket\GetTicketsMessage;
use Polkurier\Webservice\Dto\Request\Ticket\SetTicketStatusMessage;
use Polkurier\Webservice\Dto\Request\Ticket\TicketAttachmentMessage;
use Polkurier\Webservice\Dto\Request\Ticket\TicketIdMessage;
use Polkurier\Webservice\Dto\Response\Contact\ContactFormMessage;
use Polkurier\Webservice\Enum\Contact\ContactFormResultStatusEnum;
use Polkurier\Webservice\Enum\Invoice\InvoiceTypeEnum;
use Polkurier\Webservice\Enum\Ticket\TicketStatusEnum;

/**
 * One ticket opened, answered with a file, read back and closed. A contact form is submitted with
 * an answer the form takes and with one it rejects; the ticket the first opens cannot be closed
 * through the API.
 */
#[Group('integration')]
#[CoversNothing]
final class TicketsTest extends IntegrationTestCase
{
    private const string TOPIC = 'fc8db0b4-acad-4f15-b2af-a066629bc002';
    private const string INVOICE_TOPIC = 'ecd74aa3-c084-4d05-b425-618bcb37d37a';

    public function testTheTopicsRead(): void
    {
        self::assertNotEmpty($this->sdk->tickets()->getContactTopics());
    }

    public function testAContactFormReads(): void
    {
        $form = $this->formFor(self::TOPIC);

        self::assertNotSame('', $form->nonce);
    }

    public function testARejectedContactFormAnswerIsReported(): void
    {
        $form = $this->formFor(self::INVOICE_TOPIC);

        $error = self::assertApiError(
            fn() => $this->sdk->tickets()->saveContactForm(new SaveContactFormMessage(
                category: self::INVOICE_TOPIC,
                formId: $form->id,
                nonce: $form->nonce,
                fields: ['invoice_number' => 'FV/0000/00/00000'],
            )),
            'VALIDATION_ERROR',
        );

        self::assertNotEmpty($error->nonce);
    }

    /**
     * The invoice topic's form is checked against the account's own invoices, so the answer is a
     * number read from them. Submitting opens a ticket, which is why this one needs the sandbox
     * while the rejected answer above does not.
     */
    public function testAContactFormIsSubmitted(): void
    {
        self::requireDisposableData();

        $invoices = $this->sdk->invoices()->getInvoices(new GetInvoicesMessage(type: InvoiceTypeEnum::Invoice));
        if ($invoices->result === []) {
            self::markTestSkipped('The account has no invoice to name on the form.');
        }

        $form = $this->formFor(self::INVOICE_TOPIC);

        $result = $this->sdk->tickets()->saveContactForm(new SaveContactFormMessage(
            category: self::INVOICE_TOPIC,
            formId: $form->id,
            nonce: $form->nonce,
            fields: ['invoice_number' => $invoices->result[0]->number],
        ));

        self::assertSame(ContactFormResultStatusEnum::Success, $result->status);
    }

    /**
     * The topic's form, or a skip when the service has none for it.
     *
     * The ids above are one service's data: another names its topics differently, and the API
     * answers an id it does not know with `has_form` false, the same answer a real topic without a
     * form gives. Either way there is no form to submit, so the test says so rather than sending
     * an empty id and nonce.
     *
     * @param string $topic
     *
     * @return ContactFormMessage
     */
    private function formFor(string $topic): ContactFormMessage
    {
        $form = $this->sdk->tickets()->getContactForm(new GetContactFormMessage(category: $topic));
        if (!$form->hasForm) {
            self::markTestSkipped('The service publishes no contact form under ' . $topic . '.');
        }

        return $form;
    }

    public function testTicketsReadAsAPage(): void
    {
        $this->assertReads(fn() => $this->sdk->tickets()->getTickets(new GetTicketsMessage(pageSize: 100, page: 1)));
    }

    public function testATicketIsOpenedWithAFile(): string
    {
        self::requireDisposableData();

        $ticket = $this->sdk->tickets()->createTicket(new CreateTicketMessage(
            topicId: self::TOPIC,
            content: 'Test ticket sent by the Polkurier SDK integration tests.',
            name: 'Jan Kowalski',
            files: [self::attachment()],
        ));

        self::assertNotSame('', $ticket->id);

        return $ticket->id;
    }

    #[Depends('testATicketIsOpenedWithAFile')]
    public function testTheTicketReadsBackById(string $id): void
    {
        $page = $this->sdk->tickets()->getTickets(new GetTicketsMessage(id: $id));

        self::assertSame($id, $page->result[0]->id);
    }

    #[Depends('testATicketIsOpenedWithAFile')]
    public function testAReplyCarriesOnlyAFileAndTheFileReadsBack(string $id): void
    {
        $reply = $this->sdk->tickets()->createTicketMessage(
            new CreateTicketMessageMessage(ticketId: $id, content: '', files: [self::attachment()]),
        );
        $timeline = $this->sdk->tickets()->getTicketMessages(new TicketIdMessage(ticketId: $id));
        $entry = \array_values(\array_filter($timeline, static fn($item): bool => $item->id === $reply->id));
        self::assertNotEmpty($entry);
        self::assertNotEmpty($entry[0]->files);

        $file = $this->sdk->tickets()->getTicketMessageFile(new GetTicketMessageFileMessage(
            messageId: $reply->id,
            filename: $entry[0]->files[0]->name,
        ));

        self::assertSame("Example attachment\n", $file->file);
    }

    #[Depends('testATicketIsOpenedWithAFile')]
    public function testTheTicketIsClosed(string $id): void
    {
        $ticket = $this->sdk->tickets()->setTicketStatus(new SetTicketStatusMessage(ticketId: $id));

        self::assertSame(TicketStatusEnum::Closed, $ticket->status);
    }

    /**
     * @return TicketAttachmentMessage
     */
    private static function attachment(): TicketAttachmentMessage
    {
        return TicketAttachmentMessage::makeFromContents('note.txt', "Example attachment\n", 'text/plain');
    }
}
