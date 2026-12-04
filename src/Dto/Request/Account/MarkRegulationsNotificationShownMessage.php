<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Dto\Request\Account;

use Polkurier\Webservice\Api\MessageInterface;
use Polkurier\Webservice\Validator\Rule as Validate;
use Symfony\Component\Serializer\Attribute as Serializer;

/**
 * Records that the customer has been shown the notice about revised terms.
 *
 * Takes the id of the terms in force, from
 * {@see \Polkurier\Webservice\Api\Service\AccountServiceInterface::getRegulations()}. It does not
 * accept them.
 *
 * @api
 */
final readonly class MarkRegulationsNotificationShownMessage implements MessageInterface
{
    /**+@#
     * JSON parameter keys
     */
    public const string FIELD_REGULATIONS_ID = 'regulations_id';
    /**-@#*/

    /**
     * @param string $regulationsId UUID of the terms version in force
     */
    public function __construct(
        #[Serializer\SerializedName(self::FIELD_REGULATIONS_ID)]
        #[Validate\NotBlank]
        public string $regulationsId,
    ) {}
}
