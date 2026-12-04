<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Validator\Rule;

use Attribute;
use Polkurier\Webservice\Enum\Validator\ValidationErrorCodeEnum;
use Polkurier\Webservice\Validator\RuleFailure;

/**
 * A phone number.
 *
 * It is groups of digits separated by at most one space, dash or dot, any group optionally in
 * parentheses, the whole optionally behind a plus sign. Anything else is refused.
 *
 * Its digits are then counted, the prefix for dialling out left out, so one number counts alike
 * whether it was written with `+` or with `00`: at most {@see self::MAX_DIGITS}, and at least
 * $minDigits. Dots are rare in Poland and usual elsewhere, as is a number shorter than a Polish
 * one, which is why that default is 4, the shortest national number E.164 allows: a recipient
 * abroad is refused for neither.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
class PhoneNumber implements ValueValidatorInterface
{
    /**
     * The shortest national number E.164 allows, and the default for a field that takes any
     * country's number.
     */
    private const int MIN_DIGITS = 4;

    /**
     * How a number is written: its groups of digits, the single separator each may follow, and
     * the parentheses or plus sign a country code is given with.
     *
     * Each run of digits is taken possessively, and so is the repetition: given back, a run can be
     * read as one group or as several with the separator between them left out, so a long run that
     * ends in anything else is tried every way there is. The engine stops that at its backtrack
     * limit rather than at the end of the number, and answers that it gave up where it would have
     * answered that the number is not one.
     */
    private const string PATTERN = '/^\+?(?:\(\d++\)|\d++)(?:[ .-]?(?:\(\d++\)|\d++))*+$/';

    /**
     * The most digits a number holds, its country code counted: E.164's ceiling. The prefix for
     * dialling out is not part of a number, so it is cut before counting and the same number
     * counts alike whether it was written with `+` or with `00`.
     */
    private const int MAX_DIGITS = 15;

    /**
     * @param int $minDigits the fewest digits the field accepts, not counting the separators
     */
    public function __construct(
        public readonly int $minDigits = self::MIN_DIGITS,
    ) {}

    /**
     * @param mixed $value
     *
     * @return RuleFailure[]
     */
    public function validate(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        if (!\is_string($value) || \preg_match(self::PATTERN, \trim($value)) !== 1) {
            return [new RuleFailure(ValidationErrorCodeEnum::NotAPhoneNumber, 'must be a phone number')];
        }

        $digits = \preg_replace('/\D/', '', $value) ?? '';
        // The `+` went with the other non-digits; a leading `00` is the same prefix.
        if (\str_starts_with($digits, '00')) {
            $digits = \substr($digits, 2);
        }

        if (\strlen($digits) > self::MAX_DIGITS) {
            return [
                new RuleFailure(
                    ValidationErrorCodeEnum::PhoneNumberTooLong,
                    \sprintf('is too long to be a phone number: it holds at most %d digits', self::MAX_DIGITS),
                    ['maximum' => self::MAX_DIGITS],
                ),
            ];
        }
        if (\strlen($digits) < $this->minDigits) {
            return [
                new RuleFailure(
                    ValidationErrorCodeEnum::PhoneNumberTooShort,
                    \sprintf('is too short to be a phone number: it needs %d digits', $this->minDigits),
                    ['minimum' => $this->minDigits],
                ),
            ];
        }

        return [];
    }
}
