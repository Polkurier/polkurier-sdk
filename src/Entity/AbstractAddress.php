<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Entity;

use Polkurier\Webservice\Api\MessageInterface;

/**
 * What an address book entry and the address an order is sent with have in common.
 *
 * The two are not interchangeable. They differ in what the API reads from each and in which
 * fields each requires, so the properties and every rule naming one stay on the class that
 * declares them. What is the same for both lives here: the keys the shared fields are written
 * under.
 *
 * @api
 */
abstract class AbstractAddress implements MessageInterface
{
    /**+@#
     * JSON parameter keys
     */
    public const string FIELD_PERSON = 'person';
    public const string FIELD_COMPANY = 'company';
    public const string FIELD_STREET = 'street';
    public const string FIELD_HOUSE_NUMBER = 'housenumber';
    public const string FIELD_FLAT_NUMBER = 'flatnumber';
    public const string FIELD_POSTCODE = 'postcode';
    public const string FIELD_CITY = 'city';
    public const string FIELD_PROVINCE = 'province';
    public const string FIELD_COUNTRY = 'country';
    public const string FIELD_EMAIL = 'email';
    public const string FIELD_PHONE = 'phone';
    public const string FIELD_POINT_ID = 'point_id';
    public const string FIELD_POINT = 'point';
    /**-@#*/

    /**
     * The country an address is read as when it names none.
     */
    public const string DEFAULT_COUNTRY = 'PL';
}
