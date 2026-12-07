<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
/**
 * mark_regulations_notification_shown — record that the notice about revised terms was shown.
 *
 * get_account_info keeps reporting is_new_regulations until this is called or the terms are
 * accepted. It does not accept them. The id comes from get_regulations.
 */
declare(strict_types=1);

use Polkurier\Webservice\Dto\Request\Account\GetRegulationsMessage;
use Polkurier\Webservice\Dto\Request\Account\MarkRegulationsNotificationShownMessage;
use Polkurier\Webservice\Enum\Account\RegulationsTypeEnum;
use Polkurier\Webservice\Exception\Exception;


require __DIR__ . '/bootstrap.php';

if (!hasFlag('--confirm')) {
    echo "This example hides the notice about revised terms, here and in the customer panel. "
        . "Re-run with --confirm to do it for real.\n";
    exit(0);
}

$sdk = polkurier();

try {
    if (!$sdk->account()->getAccountInfo()->newRegulations) {
        echo "No notice about revised terms is waiting.\n";
        exit(0);
    }

    $regulations = $sdk->account()->getRegulations(
        new GetRegulationsMessage(type: RegulationsTypeEnum::Regulations)
    );

    // Show the notice to the customer here, then record that it was shown.
    $marked = $sdk->account()->markRegulationsNotificationShown(
        new MarkRegulationsNotificationShownMessage(regulationsId: $regulations->id)
    );

    echo $marked ? "The notice about {$regulations->id} is marked as shown.\n" : "Nothing was recorded.\n";
} catch (Exception $e) {
    \fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
