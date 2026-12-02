<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Test\Unit\Serializer;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Polkurier\Webservice\Entity\Address;
use Polkurier\Webservice\Entity\Order\Pickup;
use Polkurier\Webservice\Enum\Address\AddressTypeEnum;
use Polkurier\Webservice\Serializer\LenientObjectDenormalizer;
use Polkurier\Webservice\Serializer\SerializerConfig;
use Polkurier\Webservice\Serializer\SerializerProvider;
use Symfony\Component\Serializer\Exception\ExtraAttributesException;

/**
 * Each setting has to reach the serializer, or it is decoration.
 */
#[CoversClass(SerializerConfig::class)]
#[CoversClass(SerializerProvider::class)]
#[CoversClass(LenientObjectDenormalizer::class)]
final class SerializerConfigTest extends TestCase
{
    public function testUtf8IsSentAsItselfRatherThanEscaped(): void
    {
        $json = (new SerializerProvider())->getSerializer()->serialize(self::address(), 'json');

        self::assertStringContainsString('Poznań', $json);
        self::assertStringNotContainsString('Pozna\\u0144', $json);
    }

    /**
     * Without JSON_PRESERVE_ZERO_FRACTION an amount of 250.0 goes out as `250`, so the default
     * has to carry it and this is the guard against an override quietly dropping it.
     */
    public function testAWholeAmountStaysAFloat(): void
    {
        $json = (new SerializerProvider())->getSerializer()->serialize(['amount' => 250.0], 'json');

        self::assertSame('{"amount":250.0}', $json);
    }

    public function testEncodeOptionsAreTakenFromTheConfiguration(): void
    {
        $provider = new SerializerProvider(
            new SerializerConfig(jsonEncodeOptions: SerializerConfig::DEFAULT_JSON_OPTIONS | \JSON_PRETTY_PRINT)
        );

        self::assertStringContainsString("\n", $provider->getSerializer()->serialize(self::address(), 'json'));
    }

    public function testAnUnknownFieldIsIgnoredByDefaultAndRejectedWhenAsked(): void
    {
        $payload = ['pickupdate' => '2026-09-24', 'something_the_api_just_added' => 'x'];

        $tolerant = (new SerializerProvider())->getSerializer();
        self::assertInstanceOf(Pickup::class, $tolerant->denormalize($payload, Pickup::class, 'json'));

        $strict = (new SerializerProvider(new SerializerConfig(strictResponses: true)))->getSerializer();

        $this->expectException(ExtraAttributesException::class);
        $strict->denormalize($payload, Pickup::class, 'json');
    }

    public function testDatesAreReadIntoTheConfiguredTimezone(): void
    {
        $provider = new SerializerProvider(new SerializerConfig(timezone: new \DateTimeZone('UTC')));

        /** @var Pickup $pickup */
        $pickup = $provider->getSerializer()->denormalize(
            ['pickupdate' => '2026-09-24'],
            Pickup::class,
            'json',
        );

        self::assertSame('UTC', $pickup->getPickupDate()?->getTimezone()->getName());
    }

    /**
     * Each field entry holds the wire name and ignored flag that denormalizer's own metadata
     * factory gave, and the item type its own extractor gave, so two serializers built in one
     * process must not share them: whichever read a class first would decide for the other.
     *
     * @return void
     */
    public function testTwoSerializersDoNotShareWhatTheyReadAboutAClass(): void
    {
        $first = self::fieldReaderOf(new SerializerProvider());
        $second = self::fieldReaderOf(new SerializerProvider());

        self::assertNotSame($first, $second);

        $read = new \ReflectionMethod($first, 'readFields');
        $cache = new \ReflectionProperty($first, 'fields');
        $read->invoke($first, Address::class);

        self::assertArrayHasKey(Address::class, $cache->getValue($first));
        self::assertSame([], $cache->getValue($second), 'The second serializer inherited the first\'s reading.');
    }

    /**
     * The denormalizer holding that cache, reached through the decorators wrapping it.
     *
     * @param SerializerProvider $provider
     *
     * @return LenientObjectDenormalizer
     */
    private static function fieldReaderOf(SerializerProvider $provider): LenientObjectDenormalizer
    {
        $serializer = (new \ReflectionProperty($provider, 'serializer'))->getValue($provider);
        $normalizers = (new \ReflectionProperty($serializer, 'normalizers'))->getValue($serializer);

        foreach ((array)$normalizers as $normalizer) {
            $pending = [$normalizer];
            while ($pending !== []) {
                $current = \array_pop($pending);
                if ($current instanceof LenientObjectDenormalizer) {
                    return $current;
                }
                if (!\is_object($current)) {
                    continue;
                }
                foreach ((new \ReflectionClass($current))->getProperties() as $property) {
                    if ($property->getName() === 'inner') {
                        $pending[] = $property->getValue($current);
                    }
                }
            }
        }

        self::fail('The serializer has no ' . LenientObjectDenormalizer::class . '.');
    }

    /**
     * @return Address
     */
    private static function address(): Address
    {
        return new Address(
            name: 'Magazyn',
            person: 'Jan Kowalski',
            street: 'Długa',
            houseNumber: '12',
            postcode: '61-001',
            city: 'Poznań',
            email: 'jan@example.com',
            phone: '500600700',
            type: AddressTypeEnum::Sender,
        );
    }
}
