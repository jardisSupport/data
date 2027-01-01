<?php

declare(strict_types=1);

namespace JardisSupport\Data\Handler;

use JardisSupport\Data\Attribute\Column;
use ReflectionClass;

/**
 * Tells whether two values of a decimal column are the same amount in different spelling ("5" and "5.00").
 *
 * Applies only to a property with #[Column] of type decimal or numeric and to two plain decimal strings.
 * Compares text, never floats, so no digit is lost; every other pair of values is not the same.
 */
class IsSameDecimal
{
    public function __construct(
        private readonly ColumnNameToPropertyName $columnNameToPropertyName = new ColumnNameToPropertyName()
    ) {
    }

    /**
     * @param object $entity
     * @param string $columnName
     * @param mixed $value1
     * @param mixed $value2
     * @return bool
     */
    public function __invoke(object $entity, string $columnName, mixed $value1, mixed $value2): bool
    {
        if (!is_string($value1) || !is_string($value2)) {
            return false;
        }

        $amount = $this->normalize($value1);

        return $amount !== null
            && $amount === $this->normalize($value2)
            && $this->isDecimalColumn($entity, $columnName);
    }

    private function normalize(string $value): ?string
    {
        if (preg_match('/^-?\d+(\.\d+)?$/D', $value) !== 1) {
            return null;
        }

        [$integer, $fraction] = explode('.', ltrim($value, '-') . '.');
        $integer = ltrim($integer, '0');
        $fraction = rtrim($fraction, '0');

        if ($integer === '' && $fraction === '') {
            return '0';
        }

        return ($value[0] === '-' ? '-' : '') . $integer . '.' . $fraction;
    }

    private function isDecimalColumn(object $entity, string $columnName): bool
    {
        $reflection = new ReflectionClass($entity);
        $propertyName = ($this->columnNameToPropertyName)($columnName);

        if (!$reflection->hasProperty($propertyName)) {
            return false;
        }

        $columns = $reflection->getProperty($propertyName)->getAttributes(Column::class);

        return $columns !== []
            && in_array(strtolower($columns[0]->newInstance()->type), ['decimal', 'numeric'], true);
    }
}
