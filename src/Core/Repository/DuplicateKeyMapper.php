<?php

declare(strict_types=1);

namespace App\Core\Repository;

use Chubbyphp\HttpException\HttpException;
use Doctrine\ODM\MongoDB\Mapping\ClassMetadata;
use MongoDB\Driver\Exception\ServerException;

final class DuplicateKeyMapper
{
    private const int DUPLICATE_KEY_CODE = 11000;

    private const string DUPLICATE_KEY_MESSAGE = 'E11000 duplicate key error';

    // e.g. 'E11000 duplicate key error collection: petstore.pet index: tag_1 dup key: { tag: "tag1" }'
    private const string DUP_KEY_PATTERN = '/ dup key: \{ (.+) \}$/s';

    private const string KEY_VALUE_SEPARATOR_PATTERN = '/, (?=[^\s:,]+: )/';

    private const string KEY_VALUE_PATTERN = '/^([^\s:,]+): (.+)$/s';

    /**
     * A write error (BulkWriteException) carries the code only within the write errors of the write result, which is
     * why the message gets checked as well.
     */
    public static function isDuplicateKey(ServerException $e): bool
    {
        return self::DUPLICATE_KEY_CODE === $e->getCode() || str_contains($e->getMessage(), self::DUPLICATE_KEY_MESSAGE);
    }

    /**
     * Maps a duplicate key error (unique index) to a 422 naming the affected fields, or to a 409 if the server does not
     * tell which fields are affected (or they do not belong to the given document).
     *
     * The values are reported the way the server renders them within the message (strings are double quoted).
     *
     * @param ClassMetadata<object> $classMetadata
     */
    public static function map(ServerException $e, ClassMetadata $classMetadata): HttpException
    {
        $fieldNameByDbFieldName = [];
        foreach ($classMetadata->fieldMappings as $fieldMapping) {
            $fieldNameByDbFieldName[$fieldMapping['name']] = $fieldMapping['fieldName'];
        }

        $keyValues = self::parseDupKey($e->getMessage());

        if (null === $keyValues) {
            return self::createConflict($e);
        }

        $invalidParameters = [];
        foreach ($keyValues as [$dbFieldName, $value]) {
            if (!isset($fieldNameByDbFieldName[$dbFieldName])) {
                return self::createConflict($e);
            }

            $invalidParameters[] = [
                'name' => $fieldNameByDbFieldName[$dbFieldName],
                'reason' => \sprintf('The value %s is already used', $value),
            ];
        }

        return HttpException::createUnprocessableEntity(['invalidParameters' => $invalidParameters], $e);
    }

    /**
     * @return null|list<array{0: string, 1: string}>
     */
    private static function parseDupKey(string $message): ?array
    {
        if (1 !== preg_match(self::DUP_KEY_PATTERN, $message, $matches)) {
            return null;
        }

        /** @var list<string> $rawKeyValues */
        $rawKeyValues = preg_split(self::KEY_VALUE_SEPARATOR_PATTERN, $matches[1]);

        $keyValues = [];
        foreach ($rawKeyValues as $rawKeyValue) {
            // servers before 4.2 do not tell the key names: "dup key: { : "tag1" }"
            if (1 !== preg_match(self::KEY_VALUE_PATTERN, $rawKeyValue, $keyValueMatches)) {
                return null;
            }

            [, $key, $value] = $keyValueMatches;

            // a string value containing ", <key>: " gets split apart, which makes the mapping ambiguous
            if (str_starts_with($value, '"') && !json_validate($value)) {
                return null;
            }

            $keyValues[] = [$key, $value];
        }

        return $keyValues;
    }

    private static function createConflict(ServerException $e): HttpException
    {
        return HttpException::createConflict(['detail' => 'The model conflicts with an existing one'], $e);
    }
}
