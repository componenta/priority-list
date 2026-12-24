# Componenta Priority List

Priority-ordered collection with optional value validation.

Use it for middleware lists, resolver chains, event listeners, plugin hooks, and any ordered registry where equal priorities must keep insertion order.

## Installation

```bash
composer require componenta/priority-list
```

## Related Packages

Priority List depends on PHP 8.4 or later and `componenta/arrayable` 1.x.

| Package | Why it may be used nearby |
|---|---|
| `componenta/event` | Event listener priority uses the same ordering model. |
| `componenta/pipeline` | Middleware lists can be ordered before pipeline construction. |
| `componenta/di` | Resolver/provider chains can be registered with priorities. |

## Usage

```php
use Componenta\Stdlib\PriorityList;

$list = PriorityList::ofStrings()
    ->insert('low', 10)
    ->insert('high', 100);

$list->extract(); // "high"
```

The default order is descending priority. Equal priorities keep insertion order.

```php
$list->asc();  // lowest priority first
$list->desc(); // highest priority first
```

`fromArray()` interprets arrays with `value` and `priority` keys as entries. Use `insert()` to store such an array as the value itself. `extract()` can return `null` for a stored value or an empty list. Use `isEmpty()` before extraction if the list accepts `null` and you need to distinguish those cases.

`contains()` uses PHP's loose comparison by default. Pass `strict: true` for type- and identity-sensitive matching.

## Validation

Factory methods restrict accepted values:

- `ofStrings()`
- `ofInts()`
- `ofFloats()`
- `ofBools()`
- `ofArrays()`
- `ofObjects()`
- `ofCallables()`
- `of(SomeClass::class)`

Pass a custom validator to the constructor. A `false` result makes `insert()` throw `InvalidArgumentException`. Each validator must return a boolean, including those evaluated by `ValidatorFactory::all()` and `ValidatorFactory::any()`. Both `accepts()` and `insert()` throw `TypeError` on any other result. A failed validation leaves the entry out of the list.

Subclasses that use the inherited factories must keep a constructor compatible with `PriorityList`. The factories pass the validator and sort direction to the subclass.

## Iteration

`PriorityList` implements:

- `IteratorAggregate`
- `Countable`
- `Componenta\Arrayable\Arrayable`

The list sorts lazily after insertion or a change of direction. Iteration, extraction, `each()`, and `orderedValues()` use the configured priority order.

`orderedValues()` returns an independent sequential array containing every value in priority order, including duplicates. Stored objects retain their identity.

`getIterator()` yields priority keys by default. Equal priorities can repeat a key during iteration. Use `iterator_to_array($list, false)` to keep every value in a sequential array.

`toArray()` returns the value and priority of each item in the current storage order. To export sorted entries, call `orderedValues()` or start an ordered traversal first.

Consecutive `extract()` calls on sorted data take amortized constant time per item on a direct `PriorityList` instance. PHP may copy storage shared with an active iterator or a clone when the list is mutated. An insertion or change of direction can trigger a sort before the next extraction.

## Mutability

The collection is mutable. Methods such as `insert`, `asc`, `desc`, `order`, and `clear` mutate the current list and return it for fluent usage.
