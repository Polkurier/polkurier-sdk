<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Test\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\SkippedWithMessageException;
use PHPUnit\Framework\TestCase;
use Polkurier\Webservice\Config;
use Polkurier\Webservice\Test\Integration\IntegrationTestCase;

/**
 * The guard that keeps data-changing integration tests off a real account.
 *
 * It stands between a stray POLKURIER_API_URL and a customer's data, and the integration suite it
 * belongs to runs only where a service is configured, so its decisions are asserted here instead. A
 * spelling of the production host it fails to recognise is the costliest way for it to be wrong, so
 * each one is listed.
 */
#[CoversNothing]
final class DisposableDataGuardTest extends TestCase
{
    /**
     * @return list<array{string}>
     */
    public static function productionUrls(): array
    {
        return [
            [Config::API_URL],
            ['https://api.polkurier.pl/'],
            ['http://api.polkurier.pl'],
            ['https://API.Polkurier.PL'],
            ['https://api.polkurier.pl:443'],
            ['https://api.polkurier.pl/v2'],
            ['api.polkurier.pl'],
            ['api.polkurier.pl//v2'],
            ['api.polkurier.pl/'],
            ['  https://api.polkurier.pl  '],
        ];
    }

    #[DataProvider('productionUrls')]
    public function testTheProductionHostIsRefusedHoweverItIsSpelled(string $url): void
    {
        self::assertSame(
            'skipped',
            self::guard($url, disposable: true),
            'A data-changing test was allowed to run against ' . $url . '.',
        );
    }

    public function testAServiceMarkedDisposableRuns(): void
    {
        self::assertSame('ran', self::guard('http://api.polkurier.local/', disposable: true));
    }

    public function testAServiceNotMarkedDisposableIsRefused(): void
    {
        self::assertSame('skipped', self::guard('http://api.polkurier.local/', disposable: false));
    }

    public function testTheSandboxRunsWithoutTheMark(): void
    {
        self::assertSame('ran', self::guard(Config::SANDBOX_API_URL, disposable: false));
    }

    /**
     * @param string $url
     * @param bool $disposable
     *
     * @return string 'ran' when the guard let the test through, 'skipped' when it stopped it
     */
    private static function guard(string $url, bool $disposable): string
    {
        $previousUrl = \getenv('POLKURIER_API_URL');
        $previousMark = \getenv('POLKURIER_API_DISPOSABLE_DATA');
        \putenv('POLKURIER_API_URL=' . $url);
        \putenv($disposable ? 'POLKURIER_API_DISPOSABLE_DATA=1' : 'POLKURIER_API_DISPOSABLE_DATA');

        try {
            // Anonymous, so PHPUnit does not collect it as a test class of its own.
            new class('guard') extends IntegrationTestCase {
                public function callGuard(): void
                {
                    self::requireDisposableData();
                }
            }->callGuard();

            return 'ran';
        } catch (SkippedWithMessageException) {
            return 'skipped';
        } finally {
            \putenv($previousUrl === false ? 'POLKURIER_API_URL' : 'POLKURIER_API_URL=' . $previousUrl);
            \putenv(
                $previousMark === false
                    ? 'POLKURIER_API_DISPOSABLE_DATA'
                    : 'POLKURIER_API_DISPOSABLE_DATA=' . $previousMark,
            );
        }
    }
}
