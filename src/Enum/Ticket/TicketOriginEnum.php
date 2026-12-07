<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Enum\Ticket;

/**
 * The channel a support ticket was raised from.
 *
 * Defaults to {@see self::Api}. The mobile values belong to the Polkurier mobile app: sent by any
 * other client, the API records the ticket as {@see self::Api}.
 *
 * @api
 */
enum TicketOriginEnum: string
{
    /**
     * Raised through the API.
     */
    case Api = 'API';

    /**
     * Raised from the Android app.
     */
    case MobileAndroid = 'MOBILE_ANDROID';

    /**
     * Raised from the iOS app.
     */
    case MobileIos = 'MOBILE_IOS';

    /**
     * Raised from the mobile app on another platform. API 1.16 and later.
     */
    case MobileOther = 'MOBILE_OTHER';
}
