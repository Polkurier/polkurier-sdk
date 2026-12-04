<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Dto\Response\Payment;

use Polkurier\Webservice\Api\MessageInterface;
use Polkurier\Webservice\Api\ParsedResponseInterface;
use Polkurier\Webservice\Enum\Payment\PaymentStateEnum;
use Polkurier\Webservice\Log\Attribute\Sensitive;
use Polkurier\Webservice\Serializer\KeepsRawResponseTrait;
use Symfony\Component\Serializer\Attribute as Serializer;

/**
 * A registered payment.
 *
 * The payment page is opened with the address the API returns, or built from the transaction id
 * and the access token where it returns none. The transaction id is the only way to look up the
 * payment later.
 *
 * @api
 */
final readonly class RegisteredPaymentMessage implements MessageInterface, ParsedResponseInterface
{
    use KeepsRawResponseTrait;

    /**+@#
     * JSON parameter keys
     */
    public const string FIELD_TRANSACTION_ID = 'transaction_id';
    public const string FIELD_STATE = 'state';
    public const string FIELD_ACCESS_TOKEN = 'access_token';
    public const string FIELD_PAYMENT_URL = 'payment_url';
    /**-@#*/

    /**
     * @param string $transactionId identifier to quote when checking status
     * @param PaymentStateEnum|null $state how far the payment has got
     * @param string|null $accessToken opens the payment page, together with the transaction id
     * @param string|null $rawResponse the body of the response, as the API sent it
     * @param string|null $paymentUrl the payment page for this transaction, null where the API
     *        sends none
     */
    public function __construct(
        #[Serializer\SerializedName(self::FIELD_TRANSACTION_ID)]
        public string $transactionId = '',

        /**
         * @var PaymentStateEnum|null null for a value the SDK doesn't know
         */
        #[Serializer\SerializedName(self::FIELD_STATE)]
        public ?PaymentStateEnum $state = null,

        #[Serializer\SerializedName(self::FIELD_ACCESS_TOKEN)]
        #[Sensitive]
        public ?string $accessToken = null,

        #[Serializer\Ignore]
        private ?string $rawResponse = null,

        /**
         * Behind $rawResponse so that a four-argument call written before this field existed
         * still fills it. It moves in front of it in 3.0.0, see docs/changelog/planned.md.
         */
        #[Serializer\SerializedName(self::FIELD_PAYMENT_URL)]
        #[Sensitive]
        public ?string $paymentUrl = null,
    ) {}
}
