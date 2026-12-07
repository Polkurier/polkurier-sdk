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
use Polkurier\Webservice\Http\Response\KeepsRawResponseTrait;
use Polkurier\Webservice\Log\Attribute\Sensitive;
use Symfony\Component\Serializer\Attribute as Serializer;

/**
 * A registered payment.
 *
 * Send the customer to the payment URL to pay. The transaction id and the access token together
 * name the same page. The transaction id is the only way to look up the payment later.
 *
 * A payment that is already paid (state DONE, e.g. orders covered in full by the prepaid balance)
 * has no payment URL, and getPaymentInfo() doesn't find it.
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
     * @param string|null $paymentUrl the payment page to send the customer to. null when there is
     *        nothing left to pay (state DONE), and from an API older than 1.16
     * @param string|null $rawResponse the body of the response, as the API sent it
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

        /**
         * @var string|null the payment page. It carries the access token, so treat it as a secret
         */
        #[Serializer\SerializedName(self::FIELD_PAYMENT_URL)]
        #[Sensitive]
        public ?string $paymentUrl = null,

        #[Serializer\Ignore]
        private ?string $rawResponse = null,
    ) {}
}
