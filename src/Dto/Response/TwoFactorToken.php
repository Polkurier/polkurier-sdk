<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Dto\Response;

use Polkurier\Webservice\Api\MessageInterface;
use Polkurier\Webservice\Api\ParsedResponseInterface;
use Polkurier\Webservice\Dto\Response\TwoFactorToken\TransportMethodMessage;
use Polkurier\Webservice\Http\Response\KeepsRawResponseTrait;
use Polkurier\Webservice\Log\Attribute\PersonalData;
use Polkurier\Webservice\Log\Attribute\Sensitive;
use Symfony\Component\Serializer\Attribute as Serializer;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;

/**
 * A registered two-factor confirmation, and how long it stays valid.
 *
 * @api
 */
final readonly class TwoFactorToken implements MessageInterface, ParsedResponseInterface
{
    use KeepsRawResponseTrait;

    /**+@#
     * JSON parameter keys
     */
    public const string FIELD_ID = 'id';
    public const string FIELD_PHONE_NUMBER = 'phone_number';
    public const string FIELD_OPERATION_TITLE = 'operation_title';
    public const string FIELD_OPERATION_NUMBER = 'operation_number';
    public const string FIELD_OPERATION_DATE = 'operation_date';
    public const string FIELD_SENT_AT = 'sent_at';
    public const string FIELD_MESSAGE_SENT_AT = 'message_sent_at';
    public const string FIELD_EXPIRES_AT = 'expires_at';
    public const string FIELD_TRANSPORT_METHOD = 'transport_method';
    public const string FIELD_AVAILABLE_METHODS = 'available_methods';
    /**-@#*/

    /**
     * @param string $id
     * @param string $phoneNumber
     * @param string $operationTitle
     * @param int $operationNumber
     * @param \DateTimeInterface|null $operationDate
     * @param \DateTimeInterface|null $sentAt when the code was last delivered. For an authenticator app,
     *        when the app was chosen; nothing is sent then
     * @param \DateTimeInterface|null $expiresAt
     * @param TransportMethodMessage|null $transportMethod how the code was sent
     * @param TransportMethodMessage[] $availableMethods the channels the customer can switch to for this
     *        operation. The fallback e-mail channel is never listed, so the current one is missing when it
     *        is e-mail
     * @param \DateTimeInterface|null $messageSentAt when the last message with the code (text message,
     *        e-mail) went out in this confirmation. The resend window counts from it. null when no
     *        message has been sent, e.g. a confirmation on an authenticator app from the start, and
     *        from an API older than 1.16, where null doesn't mean you can send at once
     * @param string|null $rawResponse the body of the response, as the API sent it
     */
    public function __construct(
        #[Serializer\SerializedName(self::FIELD_ID)]
        #[Sensitive]
        public string $id,

        /**
         * @var string can be empty. To tell the customer where the code went, use the transport method's name instead,
         *         see {@see self::$transportMethod}
         */
        #[Serializer\SerializedName(self::FIELD_PHONE_NUMBER)]
        #[PersonalData]
        public string $phoneNumber,

        #[Serializer\SerializedName(self::FIELD_OPERATION_TITLE)]
        public string $operationTitle,

        #[Serializer\SerializedName(self::FIELD_OPERATION_NUMBER)]
        public int $operationNumber,

        #[Serializer\SerializedName(self::FIELD_OPERATION_DATE)]
        #[Serializer\Context([DateTimeNormalizer::FORMAT_KEY => \DateTimeInterface::ATOM])]
        public ?\DateTimeInterface $operationDate,

        /**
         * @var \DateTimeInterface|null the last delivery of the code; for an authenticator app, the moment
         *      it was chosen. null if the code hasn't been delivered
         */
        #[Serializer\SerializedName(self::FIELD_SENT_AT)]
        #[Serializer\Context([DateTimeNormalizer::FORMAT_KEY => \DateTimeInterface::ATOM])]
        public ?\DateTimeInterface $sentAt,

        #[Serializer\SerializedName(self::FIELD_EXPIRES_AT)]
        #[Serializer\Context([DateTimeNormalizer::FORMAT_KEY => \DateTimeInterface::ATOM])]
        public ?\DateTimeInterface $expiresAt,

        /**
         * How the code was sent. Its name says where, e.g. a masked phone number, so show that to tell
         * the customer where to look.
         *
         * @var TransportMethodMessage|null null if the token has no transport method
         */
        #[Serializer\SerializedName(self::FIELD_TRANSPORT_METHOD)]
        public ?TransportMethodMessage $transportMethod = null,

        /**
         * The channels the customer can switch to for this operation: an authenticator app and text
         * messages. The fallback e-mail channel is never listed, so the current channel is missing when
         * it is e-mail. Pass one's id to
         * {@see \Polkurier\Webservice\Api\Service\TwoFactorTokenServiceInterface::changeTransportMethod()}.
         *
         * @var TransportMethodMessage[]
         */
        #[Serializer\SerializedName(self::FIELD_AVAILABLE_METHODS)]
        public array $availableMethods = [],

        /**
         * The last message with the code (text message, e-mail). The wait before another message,
         * `security.two_factor_resend_throttle` in get_system_info, counts from it.
         *
         * @var \DateTimeInterface|null null if no message has been sent, and from an API older than 1.16
         */
        #[Serializer\SerializedName(self::FIELD_MESSAGE_SENT_AT)]
        #[Serializer\Context([DateTimeNormalizer::FORMAT_KEY => \DateTimeInterface::ATOM])]
        public ?\DateTimeInterface $messageSentAt = null,

        #[Serializer\Ignore]
        private ?string $rawResponse = null,
    ) {}
}
