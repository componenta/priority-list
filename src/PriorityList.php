<?php

declare(strict_types=1);

namespace Componenta\Stdlib;

use Countable;
use Componenta\Arrayable\Arrayable;
use Generator;
use InvalidArgumentException;
use IteratorAggregate;
use Traversable;

/**
 * A sorted collection that maintains items with associated priorities.
 *
 * Items are automatically sorted by priority during iteration. When priorities
 * are equal, items maintain insertion order (FIFO). Supports both ascending and
 * descending sort orders, type validation via callbacks, and provides
 * factory methods for common type-constrained lists.
 *
 * @template T
 * @implements IteratorAggregate<int, T>
 */
class PriorityList implements IteratorAggregate, Countable, Arrayable
{
    /** @var array<int, array{value: T, priority: int, order: int}> */
    protected array $items = [];

    protected bool $isDirty = false;

    protected int $insertionOrder = 0;

    /** @var null|callable(mixed): bool */
    protected $itemValidator = null;

    private int $head = 0;

    /**
     * Create a new priority list.
     *
     * @param null|callable(mixed): bool $itemValidator Optional callback to validate items before insertion
     * @param SortOrder $sortOrder Sort direction (ASC or DESC, defaults to DESC)
     */
    public function __construct(
        ?callable $itemValidator = null,
        private(set) SortOrder $sortOrder = SortOrder::DESC
    ) {
        $this->itemValidator = $itemValidator;
    }

    /**
     * Create a list from an iterable of items.
     *
     * Accepts either plain values (assigned priority 0) or arrays with
     * 'value' and 'priority' keys for explicit priority assignment.
     *
     * @template TValue
     * @param iterable<TValue|array{value: TValue, priority: int}> $items
     * @param null|callable(mixed): bool $itemValidator
     * @return static<TValue>
     */
    public static function fromArray(
        iterable $items,
        ?callable $itemValidator = null,
        SortOrder $sortOrder = SortOrder::DESC
    ): static {
        /** @var static<TValue> $list */
        $list = new static($itemValidator, $sortOrder);

        foreach ($items as $item) {
            if (is_array($item) && array_key_exists('value', $item) && array_key_exists('priority', $item)) {
                /** @var array{value: TValue, priority: int} $entry */
                $entry = $item;
                $list->insert($entry['value'], $entry['priority']);
            } else {
                $list->insert($item);
            }
        }

        return $list;
    }

    /**
     * Create a list that only accepts string values.
     *
     * @return static<string>
     */
    public static function ofStrings(SortOrder $sortOrder = SortOrder::DESC): static
    {
        /** @var static<string> $list */
        $list = new static(ValidatorFactory::string(), $sortOrder);
        return $list;
    }

    /**
     * Create a list that only accepts integer values.
     *
     * @return static<int>
     */
    public static function ofInts(SortOrder $sortOrder = SortOrder::DESC): static
    {
        /** @var static<int> $list */
        $list = new static(ValidatorFactory::int(), $sortOrder);
        return $list;
    }

    /**
     * Create a list that only accepts float values.
     *
     * @return static<float>
     */
    public static function ofFloats(SortOrder $sortOrder = SortOrder::DESC): static
    {
        /** @var static<float> $list */
        $list = new static(ValidatorFactory::float(), $sortOrder);
        return $list;
    }

    /**
     * Create a list that only accepts boolean values.
     *
     * @return static<bool>
     */
    public static function ofBools(SortOrder $sortOrder = SortOrder::DESC): static
    {
        /** @var static<bool> $list */
        $list = new static(ValidatorFactory::bool(), $sortOrder);
        return $list;
    }

    /**
     * Create a list that only accepts array values.
     *
     * @return static<array<array-key, mixed>>
     */
    public static function ofArrays(SortOrder $sortOrder = SortOrder::DESC): static
    {
        /** @var static<array<array-key, mixed>> $list */
        $list = new static(ValidatorFactory::array(), $sortOrder);
        return $list;
    }

    /**
     * Create a list that only accepts object values.
     *
     * @return static<object>
     */
    public static function ofObjects(SortOrder $sortOrder = SortOrder::DESC): static
    {
        /** @var static<object> $list */
        $list = new static(ValidatorFactory::object(), $sortOrder);
        return $list;
    }

    /**
     * Create a list that only accepts callable values.
     *
     * @return static<callable>
     */
    public static function ofCallables(SortOrder $sortOrder = SortOrder::DESC): static
    {
        /** @var static<callable> $list */
        $list = new static(ValidatorFactory::callable(), $sortOrder);
        return $list;
    }

    /**
     * Create a list that only accepts instances of the specified class.
     *
     * @template TClass of object
     * @param class-string<TClass> $className Fully qualified class or interface name
     * @return static<TClass>
     */
    public static function of(string $className, SortOrder $sortOrder = SortOrder::DESC): static
    {
        /** @var static<TClass> $list */
        $list = new static(ValidatorFactory::instanceOf($className), $sortOrder);
        return $list;
    }

    /**
     * Insert a value with the given priority.
     *
     * @param T $value The value to insert
     * @param int $priority Sort priority (higher values come first in DESC order)
     * @throws InvalidArgumentException If validator rejects the value
     */
    public function insert(mixed $value, int $priority = 0): static
    {
        if ($this->itemValidator !== null) {
            $this->validateItem($value);
        }

        if ($this->insertionOrder === PHP_INT_MAX) {
            $this->rebaseInsertionOrder();
        }

        $this->items[] = [
            'value' => $value,
            'priority' => $priority,
            'order' => $this->insertionOrder++,
        ];

        $this->isDirty = true;

        return $this;
    }

    private function rebaseInsertionOrder(): void
    {
        $orders = array_map(static fn (array $item): int => $item['order'], $this->items);
        asort($orders, SORT_REGULAR);
        $this->insertionOrder = 0;
        foreach (array_keys($orders) as $index) {
            $this->items[$index]['order'] = $this->insertionOrder++;
        }
    }

    /**
     * Check whether the list contains a value.
     *
     * @param T $value The value to search for
     * @param bool $strict Use strict comparison (===) when true
     */
    public function contains(mixed $value, bool $strict = false): bool
    {
        return array_any(
            $this->items,
            static fn($item) => $strict ? $item['value'] === $value : $item['value'] == $value
        );
    }

    /**
     * Remove and return the first item according to current sort order.
     *
     * @return T|null The extracted value, or null if list is empty
     */
    public function extract(): mixed
    {
        if ($this->isEmpty()) {
            return null;
        }

        $this->ensureSorted();

        if (static::class !== self::class) {
            // Subclasses retain the dense indexes of the protected storage.
            return array_shift($this->items)['value'] ?? null;
        }

        $value = $this->items[$this->head]['value'];
        unset($this->items[$this->head]);
        ++$this->head;

        // Compact when removed entries are at least half of the indexed range.
        if ($this->head >= count($this->items)) {
            $this->items = array_values($this->items);
            $this->head = 0;
        }

        return $value;
    }

    /**
     * Execute a callback for each item in priority order.
     *
     * @param callable(T, int): void $callback Receives value and priority as arguments
     */
    public function each(callable $callback): static
    {
        $this->ensureSorted();

        foreach ($this->items as $item) {
            $callback($item['value'], $item['priority']);
        }

        return $this;
    }

    /**
     * Set the sort direction.
     *
     * @param SortOrder $sortOrder ASC for lowest priority first, DESC for highest first
     */
    public function order(SortOrder $sortOrder): static
    {
        if ($this->sortOrder !== $sortOrder) {
            $this->sortOrder = $sortOrder;
            $this->isDirty = true;
        }

        return $this;
    }

    /**
     * Set ascending sort order (lowest priority first).
     */
    public function asc(): static
    {
        return $this->order(SortOrder::ASC);
    }

    /**
     * Set descending sort order (highest priority first).
     */
    public function desc(): static
    {
        return $this->order(SortOrder::DESC);
    }

    /**
     * Get an iterator over the values in priority order.
     *
     * @param bool $priorityAsKey When true, yields priority as key; otherwise sequential index
     * @return Generator<int, T>
     */
    public function getIterator(bool $priorityAsKey = true): Traversable
    {
        $this->ensureSorted();

        $offset = $priorityAsKey ? 0 : $this->head;
        foreach ($this->items as $index => $item) {
            $key = $priorityAsKey ? $item['priority'] : $index;
            yield ($offset === 0 ? $key : $key - $offset) => $item['value'];
        }
    }

    /**
     * Return every value in priority order, retaining duplicates and FIFO ties.
     *
     * @return list<T>
     */
    public function orderedValues(): array
    {
        $this->ensureSorted();

        return array_column($this->items, 'value');
    }

    /**
     * Get all items as an array with their priorities.
     *
     * @return array<int, array{value: T, priority: int}>
     */
    public function toArray(): array
    {
        $entries = array_map(
            static fn(array $item) => ['value' => $item['value'], 'priority' => $item['priority']],
            $this->items
        );

        return $this->head === 0 ? $entries : array_values($entries);
    }

    /**
     * Get the number of items in the list.
     */
    public function count(): int
    {
        return count($this->items);
    }

    /**
     * Check whether the list contains no items.
     */
    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    /**
     * Remove all items from the list.
     */
    public function clear(): static
    {
        $this->head = 0;
        $this->isDirty = false;
        $this->insertionOrder = 0;

        // Releasing stored values can run destructors that call back into the list.
        $this->items = [];

        return $this;
    }

    /**
     * Sort items by priority, then by insertion order (FIFO) for equal priorities.
     */
    protected function ensureSorted(): void
    {
        if (!$this->isDirty) {
            return;
        }

        $direction = $this->sortOrder === SortOrder::ASC ? SORT_ASC : SORT_DESC;
        $priorities = array_column($this->items, 'priority');
        $insertionOrder = array_column($this->items, 'order');
        // Original positions preserve traversal order when both keys tie.
        $positions = array_keys($priorities);

        array_multisort(
            $priorities,
            $direction,
            SORT_REGULAR,
            $insertionOrder,
            SORT_ASC,
            SORT_REGULAR,
            $positions,
            SORT_ASC,
            SORT_REGULAR,
            $this->items,
        );

        $this->head = 0;
        $this->isDirty = false;
    }

    /**
     * Check whether a value can be inserted into the list.
     *
     * Returns true if no validator is set or if the validator accepts the value.
     *
     * @param T $value The value to check
     */
    public function accepts(mixed $value): bool
    {
        return $this->itemValidator === null ? true : ($this->itemValidator)($value);
    }

    /**
     * Validate a value against the configured validator.
     *
     * @throws InvalidArgumentException If validator returns false
     */
    protected function validateItem(mixed $value): void
    {
        /** @var callable(mixed): bool $validator */
        $validator = $this->itemValidator;
        if (!$validator($value)) {
            throw new InvalidArgumentException(
                sprintf('Value of type %s rejected by validator', get_debug_type($value))
            );
        }
    }
}
