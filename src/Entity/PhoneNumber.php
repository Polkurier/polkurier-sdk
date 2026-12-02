<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Entity;

use Polkurier\Webservice\Api\MessageInterface;
use Polkurier\Webservice\Api\ParsedResponseInterface;
use Polkurier\Webservice\Dto\Response\KeepsRawResponseTrait;
use Polkurier\Webservice\Log\Attribute\PersonalData;
use Polkurier\Webservice\Serializer\Attribute\ResponseOnly;
use Polkurier\Webservice\Validator\Rule as Validate;
use Symfony\Component\Serializer\Attribute as Serializer;

/**
 * One phone number on the account.
 *
 * Removed numbers are not listed. At most one number is the default. Two-factor codes sent by text
 * message go to it. Formatting such as spaces or dashes does not matter when adding a number. An
 * invalid number is rejected with an error on the `number` field.
 *
 * @api
 */
class PhoneNumber implements MessageInterface, ParsedResponseInterface
{
    use KeepsRawResponseTrait;

    /**+@#
     * JSON parameter keys
     */
    public const string FIELD_ID = 'id';
    public const string FIELD_NUMBER = 'number';
    public const string FIELD_NAME = 'name';
    public const string FIELD_DEFAULT = 'default';
    /**-@#*/

    /**
     * The fewest digits a number on the account may hold. The account's own numbers are Polish,
     * and a Polish mobile has 9, so the shorter numbers a recipient abroad may have are refused
     * here.
     */
    private const int MIN_DIGITS = 9;

    /**
     * @param string $number read back as digits only
     * @param string $name the customer's own label for the number, empty if none
     * @param bool $default whether this is the account's primary number
     * @param string $id opaque identifier, used when deleting. Assigned by the API
     * @param string|null $rawResponse the body of the response, as the API sent it
     */
    public function __construct(
        #[Serializer\SerializedName(self::FIELD_NUMBER)]
        #[Validate\NotBlank]
        #[Validate\PhoneNumber(minDigits: self::MIN_DIGITS)]
        #[PersonalData]
        private string $number = '',

        #[Serializer\SerializedName(self::FIELD_NAME)]
        private string $name = '',

        #[Serializer\SerializedName(self::FIELD_DEFAULT)]
        private bool $default = false,

        #[Serializer\SerializedName(self::FIELD_ID)]
        #[ResponseOnly]
        private string $id = '',

        #[Serializer\Ignore]
        private readonly ?string $rawResponse = null,
    ) {}

    /**
     * @return string
     */
    public function getId(): string
    {
        return $this->id;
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
}
