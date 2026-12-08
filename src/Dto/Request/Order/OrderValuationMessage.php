<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Dto\Request\Order;

use Polkurier\Webservice\Api\MessageInterface;
use Polkurier\Webservice\Serializer\Attribute\InlineFields;
use Polkurier\Webservice\Validator\Rule as Validate;
use Symfony\Component\Serializer\Attribute as Serializer;

/**
 * An order to price for one carrier.
 *
 * The order's fields are sent as they are for placing it, with `returnvaluations` next to them.
 * {@see \Polkurier\Webservice\Api\Service\OrdersServiceInterface::orderValuation()} builds it when
 * given a carrier. A rejected order field is reported under its own name, e.g. `sender.postcode`.
 *
 * In 3.0.0 that method takes this message instead of an order and a carrier code, and `$courier`
 * becomes nullable: null prices the order for every carrier that can carry it, which is the call
 * that sends the order's fields on their own today.
 *
 * @todo 3.0.0 new signature: __construct(CreateOrderMessage $order, ?string $courier = null),
 *       see docs/changelog/planned.md
 *
 * @api
 */
final readonly class OrderValuationMessage implements MessageInterface
{
    /**+@#
     * JSON parameter keys
     */
    public const string FIELD_RETURN_VALUATIONS = 'returnvaluations';
    /**-@#*/

    /**
     * @param CreateOrderMessage $order the order to price. Its fields are sent at the top level
     * @param string $courier the carrier to price it for, a service code from
     *        {@see \Polkurier\Webservice\Api\Service\CourierServiceInterface::getAvailableCarriers()}
     */
    public function __construct(
        #[InlineFields]
        public CreateOrderMessage $order,

        #[Serializer\SerializedName(self::FIELD_RETURN_VALUATIONS)]
        #[Validate\NotBlank]
        public string $courier,
    ) {}
}
