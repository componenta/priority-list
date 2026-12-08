# Componenta Priority List

Priority-ordered collection с optional value validation.

Используйте его для списков промежуточных обработчиков, цепочек резолверов, слушателей событий, точек расширения и любых упорядоченных реестров, где одинаковые приоритеты должны сохранять порядок вставки.

## Установка

```bash
composer require componenta/priority-list
```

## Связанные пакеты

Priority List требует PHP 8.4 или новее и `componenta/arrayable` 1.x.

| Пакет | Зачем может использоваться рядом |
|---|---|
| `componenta/event` | Приоритеты слушателей событий используют ту же модель упорядочивания. |
| `componenta/pipeline` | Упорядоченные списки промежуточных обработчиков можно собирать через список приоритетов до создания конвейера. |
| `componenta/di` | Цепочки резолверов и провайдеров можно регистрировать с приоритетами. |

## Использование

```php
use Componenta\Stdlib\PriorityList;

$list = PriorityList::ofStrings()
    ->insert('low', 10)
    ->insert('high', 100);

$list->extract(); // "high"
```

Default order — descending priority. Equal priorities сохраняют insertion order.

```php
$list->asc();  // lowest priority first
$list->desc(); // highest priority first
```

`fromArray()` распознаёт массивы с ключами `value` и `priority` как записи списка. Чтобы сохранить такой массив целиком как значение, используйте `insert()`. `extract()` возвращает `null` для пустого списка и для сохранённого значения `null`. Если список принимает `null` и эти случаи нужно различать, перед извлечением вызовите `isEmpty()`.

`contains()` по умолчанию использует нестрогое сравнение PHP. Передайте `strict: true`, если важны тип значения и идентичность объекта.

## Валидация

Фабричные методы ограничивают допустимые значения:

- `ofStrings()`
- `ofInts()`
- `ofFloats()`
- `ofBools()`
- `ofArrays()`
- `ofObjects()`
- `ofCallables()`
- `of(SomeClass::class)`

Пользовательские валидаторы можно передать в конструктор. Отклонённые значения выбрасывают `InvalidArgumentException` при `insert()`.

## Iteration

`PriorityList` реализует:

- `IteratorAggregate`
- `Countable`
- `Componenta\Arrayable\Arrayable`

Список сортируется лениво после вставки или смены направления. Обход, извлечение, `each()` и `orderedValues()` используют заданный порядок приоритетов.

`orderedValues()` возвращает отдельный последовательный массив всех значений в порядке приоритетов, включая дубликаты. Объекты сохраняют свою идентичность.

`getIterator()` по умолчанию выдаёт приоритеты как ключи. Для одинаковых приоритетов ключи повторяются. `iterator_to_array($list, false)` сохраняет все значения в последовательном массиве.

`toArray()` возвращает значения и приоритеты в текущем порядке хранения. Для экспорта записей в порядке приоритетов сначала вызовите `orderedValues()` или начните упорядоченный обход списка.

## Mutability

Collection мутабельна. Методы `insert`, `asc`, `desc`, `order` и `clear` меняют текущий list и возвращают его для fluent usage.
