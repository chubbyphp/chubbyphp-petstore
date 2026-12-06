<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Repository;

use App\Core\Repository\UniqueConstraintViolationMapper;
use App\Pet\Model\Pet;
use App\Pet\Orm\PetMapping;
use Doctrine\DBAL\Driver\AbstractException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\UnderscoreNamingStrategy;
use PHPUnit\Framework\TestCase;

/**
 * @covers \App\Core\Repository\UniqueConstraintViolationMapper
 *
 * @internal
 */
final class UniqueConstraintViolationMapperTest extends TestCase
{
    private const array CONFLICT = [
        'type' => 'https://datatracker.ietf.org/doc/html/rfc2616#section-10.4.10',
        'status' => 409,
        'title' => 'Conflict',
        'detail' => 'The model conflicts with an existing one',
        'instance' => null,
    ];

    public function testSingleColumn(): void
    {
        $e = self::createException('Key (tag)=(tag1, with comma) already exists.');

        $httpException = UniqueConstraintViolationMapper::map($e, self::createClassMetadata());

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

    public function testMultipleColumnsMapsColumnNamesToFieldNames(): void
    {
        $e = self::createException('Key (tag, created_at)=(tag1, 2025-08-30 12:08:45.385) already exists.');

        $httpException = UniqueConstraintViolationMapper::map($e, self::createClassMetadata(true));

        self::assertSame($e, $httpException->getPrevious());
        self::assertSame([
            'type' => 'https://datatracker.ietf.org/doc/html/rfc4918#section-11.2',
            'status' => 422,
            'title' => 'Unprocessable Entity',
            'detail' => null,
            'instance' => null,
            'invalidParameters' => [
                ['name' => 'tag', 'reason' => 'The value "tag1" is already used'],
                ['name' => 'createdAt', 'reason' => 'The value "2025-08-30 12:08:45.385" is already used'],
            ],
        ], $httpException->jsonSerialize());
    }

    public function testMultipleColumnsAmbiguousValues(): void
    {
        $e = self::createException('Key (tag, name)=(tag1, with comma, name1) already exists.');

        $httpException = UniqueConstraintViolationMapper::map($e, self::createClassMetadata());

        self::assertSame($e, $httpException->getPrevious());
        self::assertSame(self::CONFLICT, $httpException->jsonSerialize());
    }

    public function testWithoutDetail(): void
    {
        $e = self::createException(null);

        $httpException = UniqueConstraintViolationMapper::map($e, self::createClassMetadata());

        self::assertSame($e, $httpException->getPrevious());
        self::assertSame(self::CONFLICT, $httpException->jsonSerialize());
    }

    public function testUnparsableDetail(): void
    {
        $e = self::createException('something else');

        $httpException = UniqueConstraintViolationMapper::map($e, self::createClassMetadata());

        self::assertSame(self::CONFLICT, $httpException->jsonSerialize());
    }

    public function testUnknownColumn(): void
    {
        $e = self::createException('Key (tag, unknown)=(tag1, value) already exists.');

        $httpException = UniqueConstraintViolationMapper::map($e, self::createClassMetadata());

        self::assertSame($e, $httpException->getPrevious());
        self::assertSame(self::CONFLICT, $httpException->jsonSerialize());
    }

    private static function createException(?string $detail): UniqueConstraintViolationException
    {
        $message = 'SQLSTATE[23505]: Unique violation: 7 ERROR:  duplicate key value violates unique constraint'
            .' "uniq_e4529b85389b783"'.(null !== $detail ? "\nDETAIL:  ".$detail : '');

        return new UniqueConstraintViolationException(
            new class($message, '23505') extends AbstractException {},
            null
        );
    }

    /**
     * @return ClassMetadata<Pet>
     */
    private static function createClassMetadata(bool $underscore = false): ClassMetadata
    {
        $classMetadata = new ClassMetadata(Pet::class, $underscore ? new UnderscoreNamingStrategy() : null);

        (new PetMapping())->configureMapping($classMetadata);

        return $classMetadata;
    }
}
