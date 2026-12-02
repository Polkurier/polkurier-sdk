<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Validator;

use Polkurier\Webservice\Api\MessageInterface;
use Polkurier\Webservice\Api\Validation\ValidatorInterface;
use Polkurier\Webservice\Exception\InvalidArgumentException;
use Polkurier\Webservice\Exception\ValidationException;
use Polkurier\Webservice\Validator\Rule\ValidatedBy;

/**
 * Base for a validator that checks one whole message.
 *
 * A {@see \Polkurier\Webservice\Validator\Rule\ValueValidatorInterface} checks a single value
 * against a format. A message validator checks the payload as a whole. It decides which fields are
 * required, applies the value rules to them, and checks rules that span several fields, e.g. an
 * email address that the sender needs and the recipient doesn't, or an amount that only a prepaid
 * top-up requires.
 *
 * Subclasses add failures to the pool instead of throwing, so all problems are reported together.
 *
 * A subclass doesn't declare which messages it is run for. The message names its validators with
 * {@see \Polkurier\Webservice\Validator\Rule\ValidatedBy}. Declaring the link in one place
 * means it can't get out of sync and silently stop a validator from running. What a subclass may
 * declare is the message it was written for, see {@see self::readMessageClass()}: that is a condition
 * on what reaches it, not a second half of the wiring, and nothing about it can stop a validator
 * running.
 *
 * @template T of MessageInterface
 */
abstract class AbstractMessageValidator implements ValidatorInterface
{
    /**
     * @param MessageInterface $data
     *
     * @return void
     * @throws InvalidArgumentException when the message is not the one this validator is for
     * @throws ValidationException
     */
    public function validate(MessageInterface $data): void
    {
        $expected = static::readMessageClass();
        if (!$data instanceof $expected) {
            throw new InvalidArgumentException(\sprintf(
                '%s is written for %s, so it cannot check %s. A %s naming it is on the wrong class.',
                static::class,
                $expected,
                $data::class,
                ValidatedBy::class,
            ));
        }

        $violations = new ViolationPool();
        $this->collect($data, $violations);
        $violations->throwIfAny();
    }

    /**
     * The message this validator was written for.
     *
     * {@see self::validate()} refuses anything else, so the class a subclass narrows
     * {@see self::collect()} to in its `@param` is checked rather than assumed: a
     * {@see ValidatedBy} putting the validator on another message is reported instead of reaching
     * a method that message does not have.
     *
     * The default accepts every message, so a subclass that names none behaves as it did before.
     *
     * @return class-string<MessageInterface>
     */
    public static function readMessageClass(): string
    {
        return MessageInterface::class;
    }

    /**
     * Gathers everything wrong with the message.
     *
     * @param T $data
     * @param ViolationPool $violations
     *
     * @return void
     */
    abstract protected function collect(MessageInterface $data, ViolationPool $violations): void;
}
