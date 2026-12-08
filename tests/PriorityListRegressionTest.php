<?php

declare(strict_types=1);

namespace Componenta\Stdlib\Tests;

use Componenta\Stdlib\PriorityList;
use Componenta\Stdlib\ValidatorFactory;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

final class PriorityListRegressionTest extends TestCase
{
    public function testInsertionOrderSurvivesReachingTheNativeIntegerLimit(): void
    {
        $list = new class extends PriorityList {
            public function approachNativeLimit(): void
            {
                $this->insertionOrder = PHP_INT_MAX - 2;
            }
        };
        $list->approachNativeLimit();
        $list->insert('first', PHP_INT_MAX)->insert('low', PHP_INT_MIN)->asc();
        self::assertSame(['low', 'first'], iterator_to_array($list->getIterator(), false));

        $list->insert('second', PHP_INT_MAX);

        self::assertSame([
            ['value' => 'low', 'priority' => PHP_INT_MIN],
            ['value' => 'first', 'priority' => PHP_INT_MAX],
            ['value' => 'second', 'priority' => PHP_INT_MAX],
        ], $list->toArray());
        self::assertSame(['first', 'second', 'low'], iterator_to_array($list->desc(), false));
    }

    public function testExportKeepsStorageOrderUntilTheListIsSorted(): void
    {
        $list = PriorityList::fromArray([
            ['value' => 'first', 'priority' => 1],
            ['value' => 'second', 'priority' => 2],
        ]);
        self::assertSame(['first', 'second'], array_column($list->toArray(), 'value'));
        self::assertSame(['second', 'first'], iterator_to_array($list, false));
        self::assertSame(['second', 'first'], array_column($list->asc()->toArray(), 'value'));
        self::assertSame(['first', 'second'], iterator_to_array($list, false));
        self::assertSame(['first', 'second'], array_column($list->toArray(), 'value'));
        self::assertSame(['first', 'second'], iterator_to_array($list, false));
    }

    public function testOrderedValuesReturnsAllValuesInPriorityOrder(): void
    {
        $shared = new stdClass();
        $payload = ['value' => 'item', 'priority' => 'custom'];
        $list = (new PriorityList())
            ->insert('low', PHP_INT_MIN)
            ->insert($shared, PHP_INT_MAX)
            ->insert(null, PHP_INT_MAX)
            ->insert($payload, PHP_INT_MAX)
            ->insert($shared, PHP_INT_MAX);

        self::assertSame([$shared, null, $payload, $shared, 'low'], $list->orderedValues());
        self::assertSame(['low', $shared, null, $payload, $shared], $list->asc()->orderedValues());
    }

    public function testOrderedValuesReflectsChangesAndReturnsAnIndependentArray(): void
    {
        $list = PriorityList::ofStrings()->insert('first', 10)->insert('second', 20);
        $values = $list->orderedValues();
        self::assertSame(['second', 'first'], $values);

        $values[0] = 'outside';
        $list->insert('third', 30);
        self::assertSame(['third', 'second', 'first'], $list->orderedValues());

        self::assertSame('third', $list->extract());
        self::assertSame(['second', 'first'], $list->orderedValues());
        self::assertSame([], $list->clear()->orderedValues());
    }

    public function testSortingKeepsExactIntegerOrderAndRetainsTheOrderOfCompleteTies(): void
    {
        $list = new class extends PriorityList {
            public function seedStoredEntries(): void
            {
                $this->items = [
                    5 => ['value' => 'z-first', 'priority' => PHP_INT_MAX, 'order' => PHP_INT_MAX],
                    21 => ['value' => 'earlier', 'priority' => PHP_INT_MAX, 'order' => PHP_INT_MAX - 1],
                    6 => ['value' => 'a-second', 'priority' => PHP_INT_MAX, 'order' => PHP_INT_MAX],
                    4 => ['value' => 'near-max', 'priority' => PHP_INT_MAX - 1, 'order' => 0],
                    2 => ['value' => 'near-min', 'priority' => PHP_INT_MIN + 1, 'order' => 0],
                    8 => ['value' => 'min', 'priority' => PHP_INT_MIN, 'order' => 1],
                ];
                $this->isDirty = true;
            }
        };
        $list->seedStoredEntries();

        self::assertSame(['earlier', 'z-first', 'a-second', 'near-max', 'near-min', 'min'], $list->orderedValues());
        self::assertSame(['min', 'near-min', 'near-max', 'earlier', 'z-first', 'a-second'], iterator_to_array($list->asc()->getIterator(false)));
    }

    public function testAnActiveIteratorKeepsItsViewAfterTheListChanges(): void
    {
        $list = PriorityList::ofStrings()->insert('first', 20)->insert('second', 10);
        $iterator = $list->getIterator();
        $list->insert('new first', 30);
        $iterator->rewind();
        $list->clear()->insert('replacement', 40);

        self::assertSame(['new first', 'first', 'second'], iterator_to_array($iterator, false));
        self::assertSame(['replacement'], iterator_to_array($list, false));
    }

    #[DataProvider('typedLists')]
    public function testTypedListsValidateTheirValues(string $factory, mixed $value, mixed $rejected): void
    {
        $list = PriorityList::$factory();
        self::assertTrue($list->accepts($value));
        self::assertFalse($list->accepts($rejected));
        $list->insert($value);
        self::assertSame($value, $list->extract());
    }

    public static function typedLists(): iterable
    {
        yield 'float' => ['ofFloats', 1.0, 1];
        yield 'bool' => ['ofBools', false, 0];
        yield 'array' => ['ofArrays', ['value'], new stdClass()];
        yield 'object' => ['ofObjects', new stdClass(), []];
        yield 'callable' => ['ofCallables', static fn (): string => 'ok', new stdClass()];
    }

    public function testCombinedValidatorsUseShortCircuitAndPreserveNativeTypeChecks(): void
    {
        $unexpected = static fn (): never => throw new LogicException('The next validator must be skipped.');

        self::assertTrue((ValidatorFactory::all())(null));
        self::assertFalse((ValidatorFactory::any())(null));
        self::assertFalse((ValidatorFactory::all(ValidatorFactory::numeric(), $unexpected))('text'));
        self::assertTrue((ValidatorFactory::any(ValidatorFactory::iterable(), $unexpected))([]));
        self::assertTrue((ValidatorFactory::all(ValidatorFactory::numeric(), ValidatorFactory::scalar()))('42'));
        self::assertFalse((ValidatorFactory::any(ValidatorFactory::numeric(), ValidatorFactory::scalar()))([]));
    }
}
