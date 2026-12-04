<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
/**
 * accept_order_individual_pricing — accept the offer for an individually priced order.
 *
 * The order was placed with the INDIVIDUAL_PRICING courier; get_orders shows the offer under
 * individual_pricing. Accepting sends a real e-mail to the pricing department, and the sandbox
 * refuses it. Pass the order number.
 */
declare(strict_types=1);

use Polkurier\Webservice\Dto\Request\Order\AcceptOrderIndividualPricingMessage;
use Polkurier\Webservice\Exception\Exception;


require __DIR__ . '/bootstrap.php';

if (!hasFlag('--confirm')) {
    echo "This example accepts a real offer and e-mails the pricing department. "
        . "Re-run with --confirm to do it for real.\n";
    exit(0);
}

$orderNumber = arguments()[0] ?? '12345-678';

try {
    $order = polkurier()->orders()->acceptOrderIndividualPricing(
        new AcceptOrderIndividualPricingMessage(orderNo: $orderNumber)
    );

    $confirmed = $order->getIndividualPricing()?->customerConfirmedDate;
    \printf(
        "Offer for %s accepted%s.\n",
        $order->getNumber() ?? $orderNumber,
        $confirmed !== null ? ' on ' . $confirmed->format('Y-m-d H:i') : ''
    );
} catch (Exception $e) {
    \fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
