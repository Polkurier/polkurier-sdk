<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Dto\Request\BankAccount;

use Polkurier\Webservice\Api\MessageInterface;
use Polkurier\Webservice\Dto\Request\Common\TwoFactorFieldsInterface;
use Polkurier\Webservice\Entity\BankAccount;
use Polkurier\Webservice\Log\Attribute\Sensitive;
use Polkurier\Webservice\Serializer\Attribute\InlineFields;
use Polkurier\Webservice\Serializer\Attribute\OmitWhenEmpty;
use Symfony\Component\Serializer\Attribute as Serializer;

/**
 * Registers or updates a bank account, with the confirmations the API may require.
 *
 * Two of them, decided independently of each other, so a save can need both. The access PIN,
 * while `get_account_info` reports the bank-account PIN lock on, unlocks editing. A confirmed
 * two-factor token is what registering an account, changing its number, changing the default flag,
 * or declaring the account holder for a number this account has not verified yet each need.
 * Renaming alone needs no token.
 *
 * @api
 */
final readonly class SaveBankAccountMessage implements MessageInterface, TwoFactorFieldsInterface
{
    /**+@#
     * JSON parameter keys
     */
    public const string FIELD_ACCESS_PIN = 'access_pin';
    public const string FIELD_OWNERSHIP_STATEMENT_ACCEPTED = 'ownership_statement_accepted';
    /**-@#*/

    /**
     * @param BankAccount $bankAccount the account to save. Its fields are sent at the top level
     * @param string|null $twoFactorToken
     * @param string|null $twoFactorCode
     * @param string|null $accessPin required only while the bank-account PIN lock is engaged
     * @param bool|null $ownershipStatementAccepted true declares the owner to be the holder or a
     *        joint holder of the account, which is what verifies it
     */
    public function __construct(
        #[InlineFields]
        public BankAccount $bankAccount,

        #[Serializer\SerializedName(self::FIELD_TWO_FACTOR_TOKEN)]
        #[OmitWhenEmpty]
        #[Sensitive]
        public ?string $twoFactorToken = null,

        #[Serializer\SerializedName(self::FIELD_TWO_FACTOR_CODE)]
        #[OmitWhenEmpty]
        #[Sensitive]
        public ?string $twoFactorCode = null,

        #[Serializer\SerializedName(self::FIELD_ACCESS_PIN)]
        #[OmitWhenEmpty]
        #[Sensitive]
        public ?string $accessPin = null,

        /**
         * The owner's declaration that they hold, or jointly hold, the account.
         *
         * Send it only for a declaration the owner made themselves, having read the statement
         * `get_system_info` returns. Left unset it stays out of the request, and the API reads both
         * a missing field and false as no declaration.
         *
         * Where the API enforces verification, registering an account or changing its number
         * without this is refused with BANK_ACCOUNT_OWNERSHIP_STATEMENT_REQUIRED, before the
         * two-factor code is checked, so a refused call does not spend the code.
         */
        #[Serializer\SerializedName(self::FIELD_OWNERSHIP_STATEMENT_ACCEPTED)]
        #[OmitWhenEmpty]
        public ?bool $ownershipStatementAccepted = null,
    ) {}
}
