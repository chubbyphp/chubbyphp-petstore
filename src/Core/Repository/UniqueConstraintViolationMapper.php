<?php

declare(strict_types=1);

namespace App\Core\Repository;

use Chubbyphp\HttpException\HttpException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Mapping\ClassMetadata;

final class UniqueConstraintViolationMapper
{
    // e.g. "DETAIL:  Key (tag)=(tag1) already exists." or "DETAIL:  Key (a, b)=(1, 2) already exists."
    private const string DETAIL_PATTERN = '/^DETAIL:\s+Key \((.+?)\)=\((.*)\) already exists\.$/m';

    /**
     * Maps a unique violation to a 422 naming the affected fields, or to a 409 if the server does not tell which
     * fields are affected (or they do not belong to the given entity).
     *
     * @param ClassMetadata<object> $classMetadata
     */
    public static function map(UniqueConstraintViolationException $e, ClassMetadata $classMetadata): HttpException
    {
        $fieldNameByColumnName = [];
        foreach ($classMetadata->getFieldNames() as $fieldName) {
            $fieldNameByColumnName[$classMetadata->getColumnName($fieldName)] = $fieldName;
        }

        $columns = self::parseDetail($e->getMessage());

        if (null === $columns) {
            return self::createConflict($e);
        }

        $invalidParameters = [];
        foreach ($columns as [$columnName, $value]) {
            if (!isset($fieldNameByColumnName[$columnName])) {
                return self::createConflict($e);
            }

            $invalidParameters[] = [
                'name' => $fieldNameByColumnName[$columnName],
                'reason' => \sprintf('The value %s is already used', json_encode($value, JSON_THROW_ON_ERROR)),
            ];
        }

        return HttpException::createUnprocessableEntity(['invalidParameters' => $invalidParameters], $e);
    }

    /**
     * @return null|list<array{0: string, 1: string}>
     */
    private static function parseDetail(string $message): ?array
    {
        if (1 !== preg_match(self::DETAIL_PATTERN, $message, $matches)) {
            return null;
        }

        $columnNames = explode(', ', $matches[1]);

        if (1 === \count($columnNames)) {
            return [[$columnNames[0], $matches[2]]];
        }

        // a value containing ", " leads to more values than columns, which makes the mapping ambiguous
        $values = explode(', ', $matches[2]);

        if (\count($values) !== \count($columnNames)) {
            return null;
        }

        return array_map(
            static fn (string $columnName, string $value): array => [$columnName, $value],
            $columnNames,
            $values
        );
    }

    private static function createConflict(UniqueConstraintViolationException $e): HttpException
    {
        return HttpException::createConflict(['detail' => 'The model conflicts with an existing one'], $e);
    }
}
