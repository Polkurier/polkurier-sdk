<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Webhook;

use Polkurier\Webservice\Api\SerializerConfigInterface;
use Polkurier\Webservice\Api\Webhook\OrderReaderInterface;
use Polkurier\Webservice\Dto\Response\Webhook\OrderEventMessage;
use Polkurier\Webservice\Entity\Order;
use Polkurier\Webservice\Exception\InvalidArgumentException;
use Polkurier\Webservice\Serializer\ResponseDriftCollector;
use Polkurier\Webservice\Serializer\SerializerConfig;
use Polkurier\Webservice\Serializer\SerializerProvider;
use Symfony\Component\Serializer\Encoder\CsvEncoder;
use Symfony\Component\Serializer\Exception\ExceptionInterface as SerializerException;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;

/**
 * Reads order events as {@see OrderReaderInterface} describes.
 *
 * @todo 3.0.0 drop @api, see docs/changelog/planned.md
 *
 * @api
 */
readonly class OrderReader implements OrderReaderInterface
{
    /**
     * The most key-value pairs a body may hold.
     *
     * A fully populated order event is under 200, and the count grows with the order's packs and
     * their items, so this leaves room for an order far larger than any the API accepts while
     * still bounding what an unsigned request can ask the reader to build.
     */
    private const int MAX_FIELDS = 20000;

    /**
     * The most levels a key may nest.
     *
     * An order event's deepest key uses five brackets. Nesting past this describes no event, and
     * without the limit a key of a few thousand brackets builds an array of that depth and ends
     * the process rather than the request.
     */
    private const int MAX_DEPTH = 32;

    /**
     * @var SerializerProvider
     */
    protected SerializerProvider $serializerProvider;

    /**
     * @param SerializerConfigInterface|null $serializerConfig how the order in an event is read. Defaults to
     *        the SDK's own settings
     */
    public function __construct(?SerializerConfigInterface $serializerConfig = null)
    {
        $this->serializerProvider = new SerializerProvider($serializerConfig ?? new SerializerConfig());
    }

    /**
     * Whether the event was signed with the webhook's secret.
     *
     * The hash is an HMAC-SHA256 of the event's other fields, form-encoded, keyed with the secret.
     *
     * Polkurier builds the body with `http_build_query()` and appends `hash` last, so the hashed
     * string is the body up to `&hash=`. Decoding the fields and encoding them again reproduces
     * it: PHP's own encoding is what both sides use, and the event's top-level names carry
     * nothing `parse_str()` would rewrite.
     *
     * @param string $body the request body, as it came
     * @param string $secret the secret the Polkurier panel gives for the webhook
     *
     * @return bool false also when the body has no hash, or the secret is empty
     * @throws InvalidArgumentException when the body is past {@see self::MAX_FIELDS} or
     *         {@see self::MAX_DEPTH}, which {@see self::decode()} refuses
     */
    public function isAuthentic(string $body, string $secret): bool
    {
        $fields = $this->decode($body);
        $hash = $fields[OrderEventMessage::FIELD_HASH] ?? null;
        if ($secret === '' || !\is_string($hash) || $hash === '') {
            return false;
        }
        unset($fields[OrderEventMessage::FIELD_HASH]);

        // The separator is given rather than left to `arg_separator.output`, which an installation
        // can set to something else and which would then make every genuine event look forged.
        return \hash_equals(
            \hash_hmac('sha256', \http_build_query($fields, '', '&'), $secret),
            \strtolower(\trim($hash)),
        );
    }

    /**
     * Reads the event. It doesn't check the hash, see {@see self::isAuthentic()}.
     *
     * @param string $body the request body, as it came
     *
     * @return ReadEvent
     * @throws InvalidArgumentException when the body isn't an order event
     * @throws \ArgumentCountError when the class the payload maps onto cannot be built from any
     *         payload, which is a defect in that class rather than in what arrived
     */
    public function read(string $body): ReadEvent
    {
        $fields = $this->decode($body);
        if (!isset($fields[OrderEventMessage::FIELD_TYPE])
            || !\is_array($fields[OrderEventMessage::FIELD_DATA] ?? null)
        ) {
            throw new InvalidArgumentException('The body is not a Polkurier order event: it has no type or no order.');
        }

        $drift = new ResponseDriftCollector();

        try {
            // Form fields are all strings. For a text format such as CSV, the serializer casts a
            // string to the scalar type the property declares. A form leaves out null values and
            // empty lists, so a field that can be null may be absent, and an order without waybills
            // arrives without the field. An order that differs from what the SDK expects is read
            // as in a response, and the differences come back with the event.
            $message = $this->serializerProvider->getSerializer()->denormalize(
                $fields,
                OrderEventMessage::class,
                CsvEncoder::FORMAT,
                [
                    AbstractNormalizer::REQUIRE_ALL_PROPERTIES => false,
                    AbstractNormalizer::DEFAULT_CONSTRUCTOR_ARGUMENTS => [Order::class => ['waybills' => []]],
                    ResponseDriftCollector::CONTEXT_KEY => $drift,
                ],
            );
        } catch (\ArgumentCountError $e) {
            // The event class cannot be built from form fields at all, which is a defect in that
            // class rather than in what was posted.
            throw $e;
        } catch (SerializerException | \TypeError $e) {
            // A constructor refusing what the denormalizer built raises a TypeError, which is
            // outside the SDK's hierarchy just as the serializer's own exceptions are.
            throw new InvalidArgumentException(
                'The order in the Polkurier order event could not be read: ' . $e->getMessage(),
                0,
                $e,
            );
        }

        if (!$message instanceof OrderEventMessage) {
            throw new InvalidArgumentException('The body is not a Polkurier order event.');
        }

        return new ReadEvent($message, $drift->getDrift());
    }

    /**
     * Decodes a form-encoded body into nested arrays, as PHP does for `$_POST` but without its
     * `max_input_vars` limit, which an order with many items exceeds.
     *
     * A key is kept as sent. PHP rewrites `.` and a space in a top-level name to `_`; an order
     * event carries no such name, and rewriting one would hide it from the field it belongs to.
     *
     * @param string $body
     *
     * @return array<array-key, mixed>
     * @throws InvalidArgumentException when the body holds more than {@see self::MAX_FIELDS}
     *         pairs, or a field name nests deeper than {@see self::MAX_DEPTH}
     */
    protected function decode(string $body): array
    {
        // Split no further than the limit: an unlimited explode builds every pair before the count
        // can be read, so a body of separators alone exhausts the memory limit instead of being
        // refused. The last element holds the rest of the body, so one element past the limit means
        // the body is past it.
        $pairs = \explode('&', $body, self::MAX_FIELDS + 1);
        if (\count($pairs) > self::MAX_FIELDS) {
            throw new InvalidArgumentException(\sprintf(
                'The body holds more than %d fields, which no order event does.',
                self::MAX_FIELDS,
            ));
        }

        $fields = [];

        foreach ($pairs as $pair) {
            if ($pair === '') {
                continue;
            }

            [$name, $value] = \array_pad(\explode('=', $pair, 2), 2, '');
            $name = \urldecode($name);
            $value = \urldecode($value);

            $open = \strpos($name, '[');
            if ($open === false || $open === 0) {
                $path = [$name];
            } else {
                \preg_match_all('/\[([^\]]*)\]/', \substr($name, $open), $matches);
                $path = [\substr($name, 0, $open), ...$matches[1]];
            }

            if (\count($path) > self::MAX_DEPTH) {
                throw new InvalidArgumentException(\sprintf(
                    'A field name nests more than %d levels deep, which no order event does.',
                    self::MAX_DEPTH,
                ));
            }

            self::placeValue($fields, $path, $value);
        }

        return $fields;
    }

    /**
     * Puts one value where its key's path says, making the levels above it that are missing.
     *
     * Walked with a reference along a loop rather than by rebuilding each level and returning
     * it: returning copied the whole array once per pair, so the parse cost grew with the square
     * of the number of pairs, and the descent spent a stack frame per bracket.
     *
     * An empty bracket appends, so each one makes its own entry. A level holding something other
     * than an array is replaced, since a key cannot be both a value and a level.
     *
     * @param array<array-key, mixed> $fields
     * @param list<string> $path
     * @param string $value
     *
     * @return void
     */
    private static function placeValue(array &$fields, array $path, string $value): void
    {
        $cursor = &$fields;
        $last = \count($path) - 1;

        foreach ($path as $index => $key) {
            if ($index === $last) {
                if ($key === '') {
                    $cursor[] = $value;
                } else {
                    $cursor[$key] = $value;
                }

                return;
            }

            if ($key === '') {
                $cursor[] = [];
                $key = \array_key_last($cursor);
            } elseif (!isset($cursor[$key]) || !\is_array($cursor[$key])) {
                $cursor[$key] = [];
            }

            $cursor = &$cursor[$key];
        }
    }
}
