<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Dto\Request\Order;

use Polkurier\Webservice\Serializer\Attribute\OmitWhenEmpty;
use Symfony\Component\Serializer\Attribute as Serializer;

/**
 * Accepts the offer prepared for an individually priced order.
 *
 * @api
 */
final readonly class AcceptOrderIndividualPricingMessage extends OrderIdMessage
{
    /**+@#
     * JSON parameter keys
     */
    public const string FIELD_PLATFORM = 'platform';
    /**-@#*/

    /**
     * @param string $orderNo number of an order priced individually
     * @param string|null $platform the platform accepting, for information only. One the API
     *        doesn't know is recorded as "API"
     */
    public function __construct(
        string $orderNo,

        #[Serializer\SerializedName(self::FIELD_PLATFORM)]
        #[OmitWhenEmpty]
        public ?string $platform = null,
    ) {
        parent::__construct($orderNo);
    }
}
