<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
/**
 * create_ticket — open a support ticket.
 *
 * The topic comes from get_contact_topics and sets the subject and department; without a known one
 * the ticket goes to customer service under the subject given here. Files can be attached at
 * creation: pass their paths after the topic id. The answer is the ticket as opened, with the number to quote afterwards and
 * the id the other ticket examples take.
 */
declare(strict_types=1);

use Polkurier\Webservice\Dto\Request\Ticket\CreateTicketMessage;
use Polkurier\Webservice\Enum\Ticket\TicketOriginEnum;
use Polkurier\Webservice\Exception\Exception;


require __DIR__ . '/bootstrap.php';

if (!hasFlag('--confirm')) {
    echo "This example opens a real ticket. Re-run with --confirm to do it for real.\n";
    exit(0);
}

try {
    $ticket = polkurier()->tickets()->createTicket(new CreateTicketMessage(
        topicId: arguments()[0] ?? 'topic-id-from-get_contact_topics',
        content: 'Przesyłka nie została odebrana w deklarowanym terminie.',
        subject: 'Przesyłka nieodebrana w terminie',
        name: 'Jan Kowalski',
        origin: TicketOriginEnum::Api,
        files: attachments(\array_slice(arguments(), 1)),
    ));

    \printf(
        "Ticket %s opened (%s). Its id, for the other ticket examples: %s\n",
        $ticket->number,
        $ticket->status->value ?? 'unknown',
        $ticket->id
    );
} catch (Exception $e) {
    \fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

