<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Repository;

use App\Core\Repository\DuplicateKeyMapper;
use App\Pet\Model\Pet;
use App\Pet\Odm\PetMapping;
use Doctrine\ODM\MongoDB\Mapping\ClassMetadata;
use MongoDB\Driver\Exception\BulkWriteException;
use MongoDB\Driver\Exception\CommandException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @covers \App\Core\Repository\DuplicateKeyMapper
 *
 * @internal
 */
final class DuplicateKeyMapperTest extends TestCase
{
    private const string MESSAGE_PREFIX = 'E11000 duplicate key error collection: petstore.pet index: tag_1 dup key: ';

    private const array CONFLICT = [
        'type' => 'https://datatracker.ietf.org/doc/html/rfc2616#section-10.4.10',
        'status' => 409,
        'title' => 'Conflict',
        'detail' => 'The model conflicts with an existing one',
        'instance' => null,
    ];

    public function testIsDuplicateKeyByMessage(): void
    {
        self::assertTrue(DuplicateKeyMapper::isDuplicateKey(new BulkWriteException(self::MESSAGE_PREFIX.'{ tag: "tag1" }')));
    }

    public function testIsDuplicateKeyByMessageWithPrefix(): void
    {
        self::assertTrue(DuplicateKeyMapper::isDuplicateKey(new CommandException(
            'Plan executor error during findAndModify :: caused by :: '.self::MESSAGE_PREFIX.'{ tag: "tag1" }'
        )));
    }

    public function testIsDuplicateKeyByCode(): void
    {
        self::assertTrue(DuplicateKeyMapper::isDuplicateKey(new CommandException('duplicate', 11000)));
    }

    public function testIsNotDuplicateKey(): void
    {
        self::assertFalse(DuplicateKeyMapper::isDuplicateKey(new BulkWriteException('other', 1)));
    }

    public function testSingleField(): void
    {
        $e = new BulkWriteException(self::MESSAGE_PREFIX.'{ tag: "tag1, with comma" }');

        $httpException = DuplicateKeyMapper::map($e, self::createClassMetadata());

        self::assertSame($e, $httpException->getPrevious());
        self::assertSame([
            'type' => 'https://datatracker.ietf.org/doc/html/rfc4918#section-11.2',
            'status' => 422,
            'title' => 'Unprocessable Entity',
            'detail' => null,
            'instance' => null,
            'invalidParameters' => [
                ['name' => 'tag', 'reason' => 'The value "tag1, with comma" is already used'],
            ],
        ], $httpException->jsonSerialize());
    }

    public function testMultipleFieldsMapsDbFieldNamesToFieldNames(): void
    {
        $e = new BulkWriteException(
            'E11000 duplicate key error collection: petstore.pet index: _id_1_tag_1_name_1_createdAt_1 dup key: '
                .'{ _id: "0197f5d2-8f6c-7e8a-8f3e-1a2b3c4d5e6f", tag: "tag1, with comma", name: 1,'
                .' createdAt: new Date(1756555725385) }'
        );

        $httpException = DuplicateKeyMapper::map($e, self::createClassMetadata());

        self::assertSame($e, $httpException->getPrevious());
        self::assertSame([
            'type' => 'https://datatracker.ietf.org/doc/html/rfc4918#section-11.2',
            'status' => 422,
            'title' => 'Unprocessable Entity',
            'detail' => null,
            'instance' => null,
            'invalidParameters' => [
                ['name' => 'id', 'reason' => 'The value "0197f5d2-8f6c-7e8a-8f3e-1a2b3c4d5e6f" is already used'],
                ['name' => 'tag', 'reason' => 'The value "tag1, with comma" is already used'],
                ['name' => 'name', 'reason' => 'The value 1 is already used'],
                ['name' => 'createdAt', 'reason' => 'The value new Date(1756555725385) is already used'],
            ],
        ], $httpException->jsonSerialize());
    }

    #[DataProvider('provideConflictCases')]
    public function testConflict(string $message): void
    {
        $e = new BulkWriteException($message);

        $httpException = DuplicateKeyMapper::map($e, self::createClassMetadata());

        self::assertSame($e, $httpException->getPrevious());
        self::assertSame(self::CONFLICT, $httpException->jsonSerialize());
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function provideConflictCases(): iterable
    {
        yield 'without dup key' => ['E11000 duplicate key error'];

        yield 'unparsable dup key' => ['E11000 duplicate key error collection: petstore.pet dup key: tag1'];

        yield 'without key names (servers before 4.2)' => [self::MESSAGE_PREFIX.'{ : "tag1" }'];

        yield 'ambiguous values' => [self::MESSAGE_PREFIX.'{ tag: "tag1, name: name1" }'];

        yield 'ambiguous values with escaped quotes' => [self::MESSAGE_PREFIX.'{ tag: "tag1\", name: \"name1" }'];

        yield 'unknown field' => [self::MESSAGE_PREFIX.'{ tag: "tag1", unknown: "value" }'];
    }

    /**
     * @return ClassMetadata<Pet>
     */
    private static function createClassMetadata(): ClassMetadata
    {
        $classMetadata = new ClassMetadata(Pet::class);

        (new PetMapping())->configureMapping($classMetadata);

        return $classMetadata;
    }
}
