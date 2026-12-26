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
    #[DataProvider('listImplementations')]
    public function testExtractingStoredNullConsumesOneEntry(bool $inherited): void
    {
        $list = $inherited ? new class extends PriorityList {} : new PriorityList();
        $list->insert('last', 1)->insert(null, 3)->insert('next', 2);

        self::assertFalse($list->isEmpty());
        self::assertCount(3, $list);
        self::assertNull($list->extract());
        self::assertCount(2, $list);
        self::assertFalse($list->isEmpty());
        self::assertSame(['next', 'last'], $list->orderedValues());
        self::assertSame('next', $list->extract());
        self::assertSame('last', $list->extract());
        self::assertTrue($list->isEmpty());
        self::assertNull($list->extract());
        self::assertCount(0, $list);
    }

    public static function listImplementations(): iterable
    {
        yield 'base' => [false];
        yield 'inherited' => [true];
    }

    public function testPriorityKeysRepeatAndSequentialKeysRestartAfterExtraction(): void
    {
        $list = PriorityList::ofStrings()->insert('first', 3)->insert('second', 3)
            ->insert('third', 3)->insert('last', -1);
        self::assertSame('first', $list->extract());

        $pairs = [];
        foreach ($list as $priority => $value) {
            $pairs[] = [$priority, $value];
        }

        self::assertSame([[3, 'second'], [3, 'third'], [-1, 'last']], $pairs);
        self::assertSame(['second', 'third', 'last'], iterator_to_array($list->getIterator(false)));
        self::assertSame(['last', 'second', 'third'], $list->asc()->orderedValues());
    }

    #[DataProvider('invalidValidators')]
    public function testValidationRequiresBooleanResultsBeforeInsertion(callable $validator): void
    {
        $list = new PriorityList($validator);
        $list->insert('valid');

        foreach (['accepts', 'insert'] as $method) {
            try {
                $list->$method('invalid');
                self::fail("$method accepted a non-boolean validator result.");
            } catch (\TypeError) {
                self::assertSame(['valid'], $list->orderedValues());
            }
        }
    }

    public static function invalidValidators(): iterable
    {
        $invalid = static fn (mixed $value): bool|string => $value === 'valid' ? true : 'false';
        yield 'single' => [$invalid];
        yield 'all' => [ValidatorFactory::all(ValidatorFactory::string(), $invalid)];
        yield 'any' => [ValidatorFactory::any(ValidatorFactory::int(), $invalid)];
    }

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

    public function testExtractionKeepsSequentialKeysAndAnActiveIteratorAcrossReordering(): void
    {
        $list = PriorityList::ofInts();
        foreach (range(0, 11) as $value) {
            $list->insert($value, 1);
        }
        foreach (range(0, 4) as $value) {
            self::assertSame($value, $list->extract());
        }

        self::assertSame(range(5, 11), iterator_to_array($list->getIterator(false)));
        self::assertSame(array_map(
            static fn (int $value): array => ['value' => $value, 'priority' => 1],
            range(5, 11),
        ), $list->toArray());
        self::assertFalse($list->contains(4, strict: true));

        $iterator = $list->getIterator(false);
        $iterator->rewind();
        self::assertSame(5, $list->extract());
        self::assertSame(6, $list->extract());
        self::assertSame(range(7, 11), iterator_to_array($list->getIterator(false)));

        $list->insert(12, 0)->insert(13, 2)->asc();
        self::assertSame([7, 8, 9, 10, 11, 12, 13], array_column($list->toArray(), 'value'));
        self::assertSame([12, 7, 8, 9, 10, 11, 13], $list->orderedValues());
        self::assertSame(range(5, 11), iterator_to_array($iterator));
    }

    public function testExtractingFromACloneHasItsOwnProgress(): void
    {
        $list = PriorityList::ofStrings()
            ->insert('head', 15)
            ->insert('second', 10)
            ->insert('third', 10)
            ->insert('last', 5);
        self::assertSame('head', $list->extract());

        $copy = clone $list;
        self::assertSame('second', $copy->extract());
        self::assertSame(['third', 'last'], $copy->orderedValues());
        self::assertSame(['second', 'third', 'last'], $list->orderedValues());

        $list->clear()->insert('replacement');
        self::assertSame('replacement', $list->extract());
        self::assertTrue($list->isEmpty());
        self::assertSame('after empty', $list->insert('after empty')->extract());
    }

    public function testExtractionReleasesTheRemovedValue(): void
    {
        $item = new stdClass();
        $reference = \WeakReference::create($item);
        $list = (new PriorityList())->insert($item, 10)->insert('next', 5)->insert('last');
        unset($item);

        $list->extract();

        self::assertNull($reference->get());
        self::assertSame(['next', 'last'], $list->orderedValues());
    }

    public function testClearKeepsTheListUsableWhenAnItemDestructorInsertsAndExtracts(): void
    {
        $list = new PriorityList();
        $list->insert('head', 20)->insert(new class (\WeakReference::create($list)) {
            public function __construct(private \WeakReference $owner)
            {
            }

            public function __destruct()
            {
                $list = $this->owner->get();
                if ($list === null) {
                    return;
                }

                $list->insert('first')->insert('second')->insert('third')->insert('fourth');
                $list->extract();
            }
        }, 10)->insert('old')->insert('last old');
        self::assertSame('head', $list->extract());

        $list->clear();

        self::assertSame('second', $list->extract());
        self::assertSame(['third', 'fourth', 'new'], $list->insert('new')->orderedValues());
    }

    public function testExtractionRetainsDenseProtectedStorageForSubclasses(): void
    {
        $list = new class extends PriorityList {
            /** @return list<int> */
            public function storageKeys(): array
            {
                return array_keys($this->items);
            }
        };
        foreach (range(0, 4) as $value) {
            $list->insert($value, 1);
        }

        self::assertSame(0, $list->extract());
        self::assertSame(range(0, 3), $list->storageKeys());
        self::assertSame(range(1, 4), $list->orderedValues());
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
