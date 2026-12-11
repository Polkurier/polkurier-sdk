<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Entity;

use Polkurier\Webservice\Api\MessageInterface;
use Polkurier\Webservice\Api\ParsedResponseInterface;
use Polkurier\Webservice\Log\Attribute\PersonalData;
use Polkurier\Webservice\Serializer\Attribute\OmitWhenEmpty;
use Polkurier\Webservice\Serializer\Attribute\ResponseOnly;
use Polkurier\Webservice\Serializer\KeepsRawResponseTrait;
use Polkurier\Webservice\Validator\Rule as Validate;
use Symfony\Component\Serializer\Attribute as Serializer;

/**
 * A registered bank account. A money box payout to a bank account must name one of these.
 *
 * Saving one without an id registers it, with an id updates that account. Setting `default` makes it
 * the default account and removes the flag from the previous one.
 *
 * An account the owner has declared themselves the holder of is verified. Where the API enforces
 * verification, only a verified account takes a cash-on-delivery return.
 *
 * @api
 */
class BankAccount implements MessageInterface, ParsedResponseInterface
{
    use KeepsRawResponseTrait;

    /**+@#
     * JSON parameter keys
     */
    public const string FIELD_ID = 'id';
    public const string FIELD_NAME = 'name';
    public const string FIELD_NUMBER = 'number';
    public const string FIELD_DEFAULT = 'default';
    public const string FIELD_VERIFIED = 'verified';
    /**-@#*/

    /**
     * @param string $name the customer's own label for the account
     * @param string $number a Polish account number, as an IBAN or the bare national number. Read
     *        back as the national number, digits only
     * @param string|null $id null for an account not registered yet
     * @param bool $default
     * @param bool|null $verified
     * @param string|null $rawResponse the body of the response, as the API sent it
     */
    public function __construct(
        #[Serializer\SerializedName(self::FIELD_NAME)]
        #[Validate\NotBlank]
        private string $name,

        #[Serializer\SerializedName(self::FIELD_NUMBER)]
        #[Validate\NotBlank]
        #[Validate\Iban(foreign: false)]
        #[PersonalData]
        private string $number,

        #[Serializer\SerializedName(self::FIELD_ID)]
        #[OmitWhenEmpty]
        private ?string $id = null,

        #[Serializer\SerializedName(self::FIELD_DEFAULT)]
        private bool $default = false,

        /**
         * A subaccount's own declaration is what counts for it; the parent account's does not carry
         * over.
         *
         * @var bool|null null when the response carried no such field. Distinct from false, which is
         *      the API saying the account is unverified
         */
        #[Serializer\SerializedName(self::FIELD_VERIFIED)]
        #[ResponseOnly]
        private readonly ?bool $verified = null,

        #[Serializer\Ignore]
        private readonly ?string $rawResponse = null,
    ) {}

    /**
     * @return string|null
     */
    public function getId(): ?string
    {
        return $this->id;
    }

    /**
     * @param string|null $id
     *
     * @return static
     */
    public function setId(?string $id): static
    {
        $this->id = $id;

        return $this;
    }

    /**
     * @return string
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @param string $name
     *
     * @return static
     */
    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    /**
     * @return string
     */
    public function getNumber(): string
    {
        return $this->number;
    }

    /**
     * @param string $number
     *
     * @return static
     */
    public function setNumber(string $number): static
    {
        $this->number = $number;

        return $this;
    }

    /**
     * @return bool
     */
    public function isDefault(): bool
    {
        return $this->default;
    }

    /**
     * @param bool $default
     *
     * @return static
     */
    public function setDefault(bool $default): static
    {
        $this->default = $default;

        return $this;
    }

    /**
     * @return bool|null
     */
    public function isVerified(): ?bool
    {
        return $this->verified;
    }
}
