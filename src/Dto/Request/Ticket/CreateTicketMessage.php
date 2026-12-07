<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Dto\Request\Ticket;

use Polkurier\Webservice\Api\MessageInterface;
use Polkurier\Webservice\Enum\Ticket\TicketOriginEnum;
use Polkurier\Webservice\Log\Attribute\PersonalData;
use Polkurier\Webservice\Serializer\Attribute\OmitWhenEmpty;
use Polkurier\Webservice\Validator\Rule as Validate;
use Symfony\Component\Serializer\Attribute as Serializer;

/**
 * Creates a support ticket.
 *
 * Takes an optional topic id from
 * {@see \Polkurier\Webservice\Api\Service\TicketsServiceInterface::getContactTopics()}, which sets
 * the ticket's subject and department. Without a known one the ticket goes to customer service under
 * the subject given here, or a general one ("Wiadomość przez API") without it.
 *
 * Attachments are sent inline as base64, see
 * {@see \Polkurier\Webservice\Dto\Request\Ticket\TicketAttachmentMessage} for what the API accepts.
 * `get_system_info` reports the limits under `tickets`: maximum file size, maximum image size and
 * how many files can be attached at once.
 *
 * @api
 */
#[Validate\RequiredWhen(field: 'content', property: 'files', equals: [], reason: 'is required without files')]
final readonly class CreateTicketMessage implements MessageInterface
{
    /**+@#
     * JSON parameter keys
     */
    public const string FIELD_TOPIC_ID = 'topic_id';
    public const string FIELD_CONTENT = 'content';
    public const string FIELD_NAME = 'name';
    public const string FIELD_ORIGIN = 'origin';
    public const string FIELD_FILES = 'files';
    public const string FIELD_SUBJECT = 'subject';
    /**-@#*/

    /**
     * The longest subject the API takes, counted after its whitespace runs are joined into single
     * spaces and the ends trimmed. A longer one fails with PARAMETER_OUT_OF_RANGE.
     */
    public const int SUBJECT_MAX_LENGTH = 255;

    /**
     * @param string $topicId a topic id from getContactTopics(), or empty for none
     * @param string $content the message body, may be empty when files are attached
     * @param string $name the sender's name
     * @param TicketOriginEnum|null $origin which channel created it, defaults to API
     * @param TicketAttachmentMessage[] $files attachments, up to the `max_files_count` that
     *        `get_system_info` reports
     * @param string $subject the ticket's subject when no known topic id sets it, one line of up
     *        to {@see self::SUBJECT_MAX_LENGTH} characters. API 1.16 and later
     */
    public function __construct(
        #[Serializer\SerializedName(self::FIELD_TOPIC_ID)]
        #[OmitWhenEmpty]
        public string $topicId = '',

        #[Serializer\SerializedName(self::FIELD_CONTENT)]
        public string $content = '',

        #[Serializer\SerializedName(self::FIELD_NAME)]
        #[PersonalData]
        public string $name = '',

        #[Serializer\SerializedName(self::FIELD_ORIGIN)]
        #[OmitWhenEmpty]
        public ?TicketOriginEnum $origin = null,

        /**
         * @var TicketAttachmentMessage[]
         */
        #[Serializer\SerializedName(self::FIELD_FILES)]
        #[OmitWhenEmpty]
        #[Validate\Each(Validate\OfType::class, TicketAttachmentMessage::class)]
        public array $files = [],

        #[Serializer\SerializedName(self::FIELD_SUBJECT)]
        #[OmitWhenEmpty]
        public string $subject = '',
    ) {}
}
