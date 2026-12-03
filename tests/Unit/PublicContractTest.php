<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Test\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Polkurier\Webservice\Test\Support\SourceClasses;

/**
 * What the SDK promises is marked, and the mark is what promises it.
 *
 * A release may change anything that is not part of the public contract, so the line between the
 * two decides what a version number means. `@api` on the type is that line: a type carries it and
 * is promised, or it does not and is free to change. Publishing a type is one edit, in the type,
 * where the reader and the IDE see it.
 *
 * A namespace whose every type is contract still says so on each type, which is what
 * PUBLIC_NAMESPACES checks: a file put there and left untagged fails here, rather than staying
 * out of the contract unnoticed.
 *
 * @see docs/architecture.md
 */
#[CoversNothing]
final class PublicContractTest extends TestCase
{
    /**
     * Namespaces where a type has no say: everything declared under one is promised, so every
     * type there carries the tag. Relative to the SDK's root namespace.
     *
     * @var list<string>
     */
    private const array PUBLIC_NAMESPACES = [
        'Api',
        'Builder',
        'Dto',
        'Entity',
        'Enum',
        'Exception',
        'Testing',
        'Webhook',
    ];

    /**
     * Where the shape of the contract is written down.
     */
    private const string SURFACE = __DIR__ . '/../Support/contract-surface.txt';

    /**
     * @return array<string, array{class-string, bool, string}> the type, whether it declares
     *         itself contract, and its name without the SDK's root namespace
     */
    public static function sourceTypes(): array
    {
        $types = [];
        foreach (SourceClasses::under() as $name => $class) {
            $types[$name] = [$class, self::declaresItselfContract($class), $name];
        }
        self::assertNotEmpty($types);

        return $types;
    }

    /**
     * Whether the type says it is part of the contract.
     *
     * The tag is read the way a reader and an IDE read it: from the type's own docblock, the one
     * PHP reports, not whatever block happens to sit above it in the file.
     *
     * @param class-string $class
     *
     * @return bool false for a name nothing declares, which is reported as its own failure
     */
    private static function declaresItselfContract(string $class): bool
    {
        if (
            !\class_exists($class) && !\interface_exists($class)
            && !\trait_exists($class) && !\enum_exists($class)
        ) {
            return false;
        }

        $docBlock = (new \ReflectionClass($class))->getDocComment();

        return \is_string($docBlock) && \preg_match('~^\s*\* @api\s*$~m', $docBlock) === 1;
    }

    /**
     * A type under one of those namespaces is promised whatever it says, so it has to say it. The
     * other direction is not checked and has nothing to check against: outside them a type is
     * contract because it carries the tag, and for no other reason.
     *
     * @param class-string $class
     * @param bool $public
     * @param string $name
     *
     * @return void
     */
    #[DataProvider('sourceTypes')]
    public function testEveryTypeInAContractNamespaceIsMarked(string $class, bool $public, string $name): void
    {
        self::assertTrue(
            \class_exists($class) || \interface_exists($class) || \trait_exists($class) || \enum_exists($class),
            $class . ' does not match the file it is declared in',
        );

        if (!\in_array(\explode('\\', $name)[0], self::PUBLIC_NAMESPACES, true)) {
            return;
        }

        self::assertTrue(
            $public,
            $class . ' is in a namespace the contract covers and its docblock has no @api tag',
        );
    }

    /**
     * A named argument is how an integrator calls a constructor with many optional parameters,
     * and some frameworks pass every argument by name, so a renamed parameter breaks callers at
     * runtime and no static analysis sees it. A method that disappears, a narrowed parameter
     * type, a dropped default, a changed return type, a renamed constant and a class that stops
     * implementing an interface break them just as quietly. Everything a caller can write against
     * is therefore recorded, and a change to any of it has to be made here as well.
     *
     * What PHP itself defines on an enum is left out: `cases()`, `from()`, `tryFrom()`, `$name`
     * and `$value` change when PHP changes, not when this SDK does.
     *
     * Run with POLKURIER_CONTRACT_BASELINE=1 to write the file after a deliberate change.
     *
     * @return void
     */
    public function testTheContractKeepsItsShape(): void
    {
        $lines = [];
        foreach (self::sourceTypes() as [$class, $public]) {
            if (!$public) {
                continue;
            }
            $lines = [...$lines, ...self::shapeOf(new \ReflectionClass($class))];
        }
        \sort($lines, \SORT_STRING);
        $current = \implode("\n", $lines) . "\n";

        if (\getenv('POLKURIER_CONTRACT_BASELINE') !== false) {
            \file_put_contents(self::SURFACE, $current);
            self::markTestSkipped('The recorded contract was rewritten.');
        }

        self::assertFileExists(self::SURFACE);
        self::assertSame(
            \file_get_contents(self::SURFACE),
            $current,
            'The public contract changed: a class, a constant, a property, a method, a parameter,'
            . ' a type or a default. If that is intended, run the suite once with'
            . ' POLKURIER_CONTRACT_BASELINE=1 and commit the file.',
        );
    }

    /**
     * Every line one type contributes: what it is, then its constants, properties and methods.
     *
     * A subclass sees the `protected` members too, so those are promised as well. A `final` class
     * has none to promise: `protected` there is `private` spelled longer, and recording it says so.
     *
     * @param \ReflectionClass<object> $reflection
     *
     * @return list<string>
     */
    private static function shapeOf(\ReflectionClass $reflection): array
    {
        $name = $reflection->getName();
        $lines = [\sprintf('%s: %s', $name, self::kindOf($reflection))];
        $visibleConstants = \ReflectionClassConstant::IS_PUBLIC | \ReflectionClassConstant::IS_PROTECTED;
        $visibleProperties = \ReflectionProperty::IS_PUBLIC | \ReflectionProperty::IS_PROTECTED;
        $visibleMethods = \ReflectionMethod::IS_PUBLIC | \ReflectionMethod::IS_PROTECTED;

        foreach ($reflection->getReflectionConstants($visibleConstants) as $constant) {
            if ($constant->getDeclaringClass()->getName() !== $name) {
                continue;
            }
            $value = $constant->getValue();
            // A case of this very enum is its own name on the left already, so only its backed
            // value says anything.
            $rendered = $value instanceof \UnitEnum && $value::class === $name
                ? self::render($value instanceof \BackedEnum ? $value->value : $value->name)
                : self::render($value);
            $lines[] = \sprintf(
                '%s::%s%s = %s',
                $name,
                $constant->isProtected() ? 'protected ' : '',
                $constant->getName(),
                $rendered,
            );
        }

        foreach ($reflection->getProperties($visibleProperties) as $property) {
            if ($property->getDeclaringClass()->getName() !== $name
                || ($reflection->isEnum() && \in_array($property->getName(), ['name', 'value'], true))
            ) {
                continue;
            }
            $lines[] = \sprintf(
                '%s::$%s: %s%s%s',
                $name,
                $property->getName(),
                $property->isProtected() ? 'protected ' : '',
                $property->isReadOnly() ? 'readonly ' : '',
                self::typeOf($property->getType(), $reflection),
            );
        }

        foreach ($reflection->getMethods($visibleMethods) as $method) {
            if ($method->getDeclaringClass()->getName() !== $name
                || ($reflection->isEnum() && \in_array($method->getName(), ['cases', 'from', 'tryFrom'], true))
            ) {
                continue;
            }
            $parameters = \array_map(
                static fn(\ReflectionParameter $parameter): string => self::parameter($parameter, $reflection),
                $method->getParameters(),
            );
            $lines[] = \sprintf(
                '%s::%s%s%s(%s)%s',
                $name,
                $method->isProtected() ? 'protected ' : '',
                $method->isStatic() ? 'static ' : '',
                $method->getName(),
                \implode(', ', $parameters),
                $method->isConstructor() ? '' : ': ' . self::typeOf($method->getReturnType(), $reflection),
            );
        }

        return $lines;
    }

    /**
     * What the type is, and what it promises to be a kind of.
     *
     * @param \ReflectionClass<object> $reflection
     *
     * @return string
     */
    private static function kindOf(\ReflectionClass $reflection): string
    {
        $words = [];
        if ($reflection->isFinal() && !$reflection->isEnum()) {
            $words[] = 'final';
        }
        if ($reflection->isReadOnly()) {
            $words[] = 'readonly';
        }
        if ($reflection->isAbstract() && !$reflection->isInterface()) {
            $words[] = 'abstract';
        }
        $words[] = match (true) {
            $reflection->isInterface() => 'interface',
            $reflection->isEnum() => 'enum',
            $reflection->isTrait() => 'trait',
            default => 'class',
        };

        $parent = $reflection->getParentClass();
        if ($parent !== false) {
            $words[] = 'extends ' . $parent->getName();
        }
        $interfaces = $reflection->getInterfaceNames();
        \sort($interfaces, \SORT_STRING);
        if ($interfaces !== []) {
            $words[] = 'implements ' . \implode(', ', $interfaces);
        }

        return \implode(' ', $words);
    }

    /**
     * One parameter, as a caller must be able to keep writing it.
     *
     * @param \ReflectionParameter $parameter
     * @param \ReflectionClass<object> $declaring
     *
     * @return string
     */
    private static function parameter(\ReflectionParameter $parameter, \ReflectionClass $declaring): string
    {
        $default = '';
        if ($parameter->isDefaultValueAvailable()) {
            $default = ' = ' . ($parameter->isDefaultValueConstant()
                ? (string)$parameter->getDefaultValueConstantName()
                : self::render($parameter->getDefaultValue()));
        }

        return \sprintf(
            '%s%s: %s%s',
            $parameter->isVariadic() ? '...' : '',
            $parameter->getName(),
            self::typeOf($parameter->getType(), $declaring),
            $default,
        );
    }

    /**
     * A type as a caller reads it, with `self` and `parent` written out.
     *
     * PHP 8.5 reflects those two as the class they stand for and earlier versions as the word
     * itself, so the recorded shape would otherwise say which PHP wrote it.
     *
     * @param \ReflectionType|null $type
     * @param \ReflectionClass<object> $declaring
     *
     * @return string
     */
    private static function typeOf(?\ReflectionType $type, \ReflectionClass $declaring): string
    {
        if ($type === null) {
            return 'mixed';
        }

        $written = ['self' => $declaring->getName()];
        $parent = $declaring->getParentClass();
        if ($parent !== false) {
            $written['parent'] = $parent->getName();
        }

        return (string)\preg_replace_callback(
            '/\b(?:' . \implode('|', \array_keys($written)) . ')\b/',
            static fn(array $word): string => $written[$word[0]],
            (string)$type,
        );
    }

    /**
     * A value, as one line.
     *
     * @param mixed $value
     *
     * @return string
     */
    private static function render(mixed $value): string
    {
        return match (true) {
            $value === null => 'null',
            \is_string($value) => "'" . $value . "'",
            \is_bool($value) => $value ? 'true' : 'false',
            \is_array($value) => (string)\json_encode($value),
            $value instanceof \BackedEnum => $value::class . '::' . $value->name,
            \is_object($value) => $value::class,
            default => (string)$value,
        };
    }
}
