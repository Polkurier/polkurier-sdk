<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Api\Service;

use Polkurier\Webservice\Dto\Request\System\GetCouriersMessagesMessage;
use Polkurier\Webservice\Dto\Request\System\ValidateCouponMessage;
use Polkurier\Webservice\Dto\Response\System\CouponValidationMessage;
use Polkurier\Webservice\Dto\Response\System\CourierMessage;
use Polkurier\Webservice\Dto\Response\System\SystemInfoMessage;
use Polkurier\Webservice\Exception\AuthorizationException;
use Polkurier\Webservice\Exception\ConnectionException;
use Polkurier\Webservice\Exception\InvalidArgumentException;
use Polkurier\Webservice\Exception\MalformedResponseException;
use Polkurier\Webservice\Exception\TransientException;
use Polkurier\Webservice\Exception\ValidationException;
use Polkurier\Webservice\Exception\WebserviceException;

/**
 * Service-wide configuration, carrier notices and coupon checks.
 *
 * None of this is tied to a particular order or resource.
 *
 * Errors come back with HTTP 200 and `status: "error"`, so check the envelope, not the HTTP status.
 * `status_code` and `error_code` are both optional: an error may have both, one or neither:
 * ```json
 * {"status": "error", "status_code": 15, "error_code": "PARAMS_IS_EMPTY",
 *  "response": "Brak wymaganego parametru lub jest pusty: [couriers]"}
 * ```
 * ```json
 * {"status": "error", "response": "Parametr [orderno] ma niepoprawny format"}
 * ```
 * The SDK throws these as exceptions. Each method lists the ones it can throw.
 *
 * @api
 */
interface SystemServiceInterface
{
    /**
     * Returns the service limits to validate input against.
     *
     * This covers security PIN lengths, the two-factor code length and resend window, attachment
     * size limits, the minimum coupon length, the bank verification transfer amount, and how long a
     * customer has to accept revised terms. These values can change without an API version bump.
     *
     * `features` holds feature flags keyed by name; a key the response does not carry tells nothing
     * about the feature. `bank_account_verification` carries the service-wide switch for requiring a
     * declared account holder on cash-on-delivery returns, and is sent whether it is on or off. Off,
     * no account is asked to declare; on, an account is asked unless the service exempts it.
     *
     * `bank_accounts` holds the wording of that declaration, to show word for word.
     *
     * The response has no account data, so it can be cached and shared across a process.
     *
     * Endpoint: `get_system_info`
     *
     * Request:
     * ```json
     * {
     *     "apimethod": "get_system_info",
     *     "authorization": {"login": "12345", "token": "…"}
     * }
     * ```
     *
     * Response:
     * ```json
     * {
     *     "status": "success",
     *     "response": {
     *         "verification_transfer_amount_pln": 2,
     *         "regulations_acceptance_period": 15,
     *         "coupons": {"min_length": 6},
     *         "tickets": {"max_file_size": 10485760, "max_image_size": 20971520, "max_files_count": 5},
     *         "security": {
     *             "user_pin_min_length": 4,
     *             "user_pin_max_length": 8,
     *             "two_factor_code_length": 6,
     *             "two_factor_resend_throttle": 60
     *         },
     *         "bank_accounts": {
     *             "ownership_statement": "…",
     *             "ownership_statement_version": 1
     *         },
     *         "features": {"fcm_multi_account": true, "bank_account_verification": true}
     *     }
     * }
     * ```
     *
     * @return SystemInfoMessage payload:
     *         {@see \Polkurier\Webservice\Dto\Response\System\SystemInfoMessage}
     * @throws AuthorizationException
     * @throws ConnectionException
     * @throws InvalidArgumentException
     * @throws MalformedResponseException
     * @throws TransientException
     * @throws ValidationException
     * @throws WebserviceException
     */
    public function getSystemInfo(): SystemInfoMessage;

    /**
     * Returns current carrier notices: delays, suspensions and general information.
     *
     * Each notice has a `type`. An alert usually means orders placed now will be affected. The
     * others are informational. `severity` is only a display hint.
     *
     * Show these before a customer picks a carrier. The message is HTML in Polish, see
     * {@see \Polkurier\Webservice\Dto\Response\System\CourierMessage::$message}. There is no
     * machine-readable reason code.
     *
     * Endpoint: `get_couriers_messages`
     *
     * Request:
     * ```json
     * {
     *     "apimethod": "get_couriers_messages",
     *     "authorization": {"login": "12345", "token": "…"}
     * }
     * ```
     *
     * `ALERT` notices have `hide_timeout`; `MESSAGE` notices have `title` and `priority` instead.
     * Alerts come first, then messages by descending `priority`.
     *
     * Response:
     * ```json
     * {
     *     "status": "success",
     *     "response": [
     *         {
     *             "courier": "FEDEX",
     *             "message": "Uwaga! U przewoźnika występują chwilowe utrudnienia…",
     *             "type": "ALERT",
     *             "severity": "WARNING",
     *             "hide_timeout": 4
     *         },
     *         {
     *             "courier": "FEDEX",
     *             "title": "Płatność kartą za pobranie",
     *             "message": "<p>Uwaga! Przewoźnik nalicza opłatę w sytuacji, gdy odbiorca opłaci pobranie kartą…</p>",
     *             "type": "MESSAGE",
     *             "severity": "WARNING",
     *             "priority": 5
     *         }
     *     ]
     * }
     * ```
     *
     * With nothing to report the response is `[]`.
     *
     * @param GetCouriersMessagesMessage|null $getCouriersMessagesMessage a carrier to narrow the
     *        list to
     *
     * @return CourierMessage[] payload:
     *         {@see \Polkurier\Webservice\Dto\Response\System\CourierMessage}[]
     * @throws AuthorizationException
     * @throws ConnectionException
     * @throws InvalidArgumentException
     * @throws MalformedResponseException
     * @throws TransientException
     * @throws ValidationException
     * @throws WebserviceException
     */
    public function getCouriersMessages(?GetCouriersMessagesMessage $getCouriersMessagesMessage = null): array;

    /**
     * Checks a discount coupon, optionally against a specific order.
     *
     * The returned `code` may differ from the one sent. Use the returned form when placing the
     * order.
     *
     * The response has 2 separate verdicts. `valid` means the coupon exists and this account may use
     * it. `valid_for_order` also checks it against the carrier, shipment type and parcels passed.
     * Without them it is always false, meaning "not checked".
     *
     * Send the carrier, shipment type and parcels together or not at all. With payload validation
     * on (the default), the SDK throws {@see \Polkurier\Webservice\Exception\ValidationException}
     * for a partial set before sending the request, listing every missing field.
     *
     * Endpoint: `validate_coupon_code`
     *
     * Request, code only:
     * ```json
     * {
     *     "apimethod": "validate_coupon_code",
     *     "authorization": {"login": "12345", "token": "…"},
     *     "data": {"coupon_code": "SPRING10"}
     * }
     * ```
     *
     * Request, checked against an order:
     * ```json
     * {
     *     "apimethod": "validate_coupon_code",
     *     "authorization": {"login": "12345", "token": "…"},
     *     "data": {
     *         "coupon_code": "SPRING10",
     *         "courier": "UPS",
     *         "shipmenttype": "box",
     *         "packs": [{"length": 30, "width": 20, "height": 15, "weight": 2.5, "type": "ST"}]
     *     }
     * }
     * ```
     *
     * Response, a valid coupon:
     * ```json
     * {
     *     "status": "success",
     *     "response": {
     *         "code": "SPRING10",
     *         "valid": true,
     *         "valid_for_order": true,
     *         "type": "PERCENT",
     *         "value": 10,
     *         "value_used": 0,
     *         "usage_type": "MULTI",
     *         "couriers": ["UPS"],
     *         "valid_to": "2026-12-31T23:59:59+01:00",
     *         "description": "Rabat 10% na przesyłki UPS"
     *     }
     * }
     * ```
     *
     * Response for a code that doesn't exist. The descriptive fields are null and `description` is
     * empty:
     * ```json
     * {
     *     "status": "success",
     *     "response": {
     *         "code": "NOPE123",
     *         "valid": false,
     *         "valid_for_order": false,
     *         "type": null, "value": null, "value_used": null, "usage_type": null,
     *         "couriers": null, "valid_to": null,
     *         "description": ""
     *     }
     * }
     * ```
     *
     * Common errors:
     * ```json
     * {"status": "error", "status_code": 15, "error_code": "PARAMS_IS_EMPTY",
     *  "response": "Brak wymaganego parametru lub jest pusty: [coupon_code]"}
     * ```
     * ```json
     * {"status": "error", "status_code": 15, "error_code": "PARAMS_IS_EMPTY",
     *  "response": "Brak wymaganego parametru lub jest pusty: [shipmenttype]"}
     * ```
     * The API's answer to a partial order context (with payload validation off). It names one of
     * the missing fields.
     *
     * @param ValidateCouponMessage $validateCouponMessage
     *
     * @return CouponValidationMessage payload:
     *         {@see \Polkurier\Webservice\Dto\Response\System\CouponValidationMessage}
     * @throws AuthorizationException
     * @throws ConnectionException
     * @throws InvalidArgumentException
     * @throws MalformedResponseException
     * @throws TransientException
     * @throws ValidationException
     * @throws WebserviceException
     */
    public function validateCouponCode(ValidateCouponMessage $validateCouponMessage): CouponValidationMessage;
}
