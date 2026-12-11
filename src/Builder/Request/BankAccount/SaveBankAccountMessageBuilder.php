<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Builder\Request\BankAccount;

use Polkurier\Webservice\Builder\AbstractBuilder;
use Polkurier\Webservice\Dto\Request\BankAccount\SaveBankAccountMessage;
use Polkurier\Webservice\Entity\BankAccount;
use Polkurier\Webservice\Exception\InvalidArgumentException;

/**
 * Assembles a save of a bank account, with the confirmations the API may require.
 *
 * The access PIN, while `get_account_info` reports the bank-account PIN lock on, and the two-factor
 * fields are decided independently of each other, so a save can need both.
 *
 * @api
 */
class SaveBankAccountMessageBuilder extends AbstractBuilder
{
    /**
     * @param BankAccount $bankAccount required before build()
     *
     * @return static
     */
    public function setBankAccount(BankAccount $bankAccount): static
    {
        return $this->set('bankAccount', $bankAccount);
    }

    /**
     * @param string|null $twoFactorToken
     *
     * @return static
     */
    public function setTwoFactorToken(?string $twoFactorToken): static
    {
        return $this->set('twoFactorToken', $twoFactorToken);
    }

    /**
     * @param string|null $twoFactorCode
     *
     * @return static
     */
    public function setTwoFactorCode(?string $twoFactorCode): static
    {
        return $this->set('twoFactorCode', $twoFactorCode);
    }

    /**
     * @param string|null $accessPin
     *
     * @return static
     */
    public function setAccessPin(?string $accessPin): static
    {
        return $this->set('accessPin', $accessPin);
    }

    /**
     * @param bool|null $ownershipStatementAccepted true only for a declaration the owner made
     *        themselves, having read the statement `get_system_info` returns
     *
     * @return static
     */
    public function setOwnershipStatementAccepted(?bool $ownershipStatementAccepted): static
    {
        return $this->set('ownershipStatementAccepted', $ownershipStatementAccepted);
    }

    /**
     * @return SaveBankAccountMessage
     * @throws InvalidArgumentException
     */
    public function build(): SaveBankAccountMessage
    {
        return $this->make(SaveBankAccountMessage::class);
    }
}
