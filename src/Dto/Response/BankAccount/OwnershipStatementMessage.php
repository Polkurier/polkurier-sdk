<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Dto\Response\BankAccount;

use Polkurier\Webservice\Api\MessageInterface;
use Symfony\Component\Serializer\Attribute as Serializer;

/**
 * The declaration a bank account's owner makes about being its holder.
 *
 * Sent with a save as
 * {@see \Polkurier\Webservice\Dto\Request\BankAccount\SaveBankAccountMessage::$ownershipStatementAccepted}.
 *
 * @api
 */
final readonly class OwnershipStatementMessage implements MessageInterface
{
    /**+@#
     * JSON parameter keys
     */
    public const string FIELD_TEXT = 'ownership_statement';
    public const string FIELD_VERSION = 'ownership_statement_version';
    /**-@#*/

    /**
     * @param string $text what the owner declares. Show it word for word: it is the wording the
     *        declaration is made under
     * @param int $version rises whenever the wording changes
     */
    public function __construct(
        #[Serializer\SerializedName(self::FIELD_TEXT)]
        public string $text = '',

        #[Serializer\SerializedName(self::FIELD_VERSION)]
        public int $version = 0,
    ) {}
}
