<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pet\Repository;

use App\Pet\Collection\PetCollection;
use App\Pet\Model\Pet;
use App\Pet\Orm\PetMapping;
use App\Pet\Repository\PetRepository;
use Chubbyphp\Api\Collection\CollectionInterface;
use Chubbyphp\Api\Model\ModelInterface;
use Chubbyphp\HttpException\HttpException;
use Chubbyphp\Mock\MockMethod\WithException;
use Chubbyphp\Mock\MockMethod\WithoutReturn;
use Chubbyphp\Mock\MockMethod\WithReturn;
use Chubbyphp\Mock\MockMethod\WithReturnSelf;
use Chubbyphp\Mock\MockObjectBuilder;
use Doctrine\DBAL\Driver\AbstractException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query;
use Doctrine\ORM\Query\Expr;
use Doctrine\ORM\Query\Expr\Comparison;
use Doctrine\ORM\Query\Expr\Func;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;

/**
 * @covers \App\Pet\Repository\PetRepository
 *
 * @internal
 */
final class PetRepositoryTest extends TestCase
{
    public function testResolveCollectionWithWrongCollection(): void
    {
        $builder = new MockObjectBuilder();

        /** @var CollectionInterface $collection */
        $collection = $builder->create(CollectionInterface::class, []);

        $collectionClass = $collection::class;

        $this->expectException(\TypeError::class);
        $this->expectExceptionMessage(
            \sprintf(
                'App\Pet\Repository\PetRepository::resolveCollection() expects parameter 1 to be'
                    .' App\Pet\Collection\PetCollection, %s given',
                $collectionClass
            )
        );

        /** @var EntityManager $entityManager */
        $entityManager = $builder->create(EntityManager::class, []);

        $repository = new PetRepository($entityManager);
        $repository->resolveCollection($collection);
    }

    public function testResolveCollection(): void
    {
        $pet = new Pet();

        $items = [$pet];

        $collection = new PetCollection();
        $collection->setOffset(0);
        $collection->setLimit(20);
        $collection->setFilters(['name' => 'sample']);
        $collection->setSort(['name' => 'asc']);

        $builder = new MockObjectBuilder();

        /** @var Comparison $likeNameFunc */
        $likeNameFunc = $builder->create(Comparison::class, []);

        /** @var Func $countIdFunc */
        $countIdFunc = $builder->create(Func::class, []);

        /** @var Expr $expr */
        $expr = $builder->create(Expr::class, [
            new WithReturn('like', ['p.name', ':name'], $likeNameFunc),
            new WithReturn('count', ['p.id'], $countIdFunc),
        ]);

        /** @var Query $countQuery */
        $countQuery = $builder->create(Query::class, [
            new WithReturn('getSingleScalarResult', [], (string) \count($items)),
        ]);

        /** @var Query $itemsQuery */
        $itemsQuery = $builder->create(Query::class, [
            new WithReturn('getResult', [AbstractQuery::HYDRATE_OBJECT], $items),
        ]);

        /** @var QueryBuilder $queryBuilder */
        $queryBuilder = $builder->create(QueryBuilder::class, [
            new WithReturn('expr', [], $expr),
            new WithReturnSelf('andWhere', [[$likeNameFunc]]),
            new WithReturnSelf('setParameter', ['name', '%sample%', null]),
            new WithReturnSelf('__clone', []),
            new WithReturn('expr', [], $expr),
            new WithReturnSelf('select', [[$countIdFunc]]),
            new WithReturn('getQuery', [], $countQuery),
            new WithReturnSelf('__clone', []),
            new WithReturnSelf('addOrderBy', ['p.name', 'asc']),
            new WithReturnSelf('setFirstResult', [0]),
            new WithReturnSelf('setMaxResults', [20]),
            new WithReturn('getQuery', [], $itemsQuery),
        ]);

        /** @var EntityRepository $repository */
        $repositoryMock = $builder->create(EntityRepository::class, [
            new WithReturn('createQueryBuilder', ['p', null], $queryBuilder),
        ]);

        /** @var EntityManager $entityManager */
        $entityManager = $builder->create(EntityManager::class, [
            new WithReturn('getRepository', [Pet::class], $repositoryMock),
        ]);

        $repository = new PetRepository($entityManager);
        $repository->resolveCollection($collection);

        self::assertSame($items, $collection->getItems());
    }

    public function testFindById(): void
    {
        $pet = new Pet();

        $builder = new MockObjectBuilder();

        /** @var EntityManager $entityManager */
        $entityManager = $builder->create(EntityManager::class, [
            new WithReturn('find', [Pet::class, '019c201f-6a83-7696-9899-50fbf7b2278d', LockMode::NONE, null], $pet),
        ]);

        $repository = new PetRepository($entityManager);

        self::assertSame($pet, $repository->findById('019c201f-6a83-7696-9899-50fbf7b2278d'));
    }

    public function testPersistWithWrongModel(): void
    {
        $builder = new MockObjectBuilder();

        /** @var ModelInterface $model */
        $model = $builder->create(ModelInterface::class, []);

        $modelClass = $model::class;

        $this->expectException(\TypeError::class);
        $this->expectExceptionMessage(
            \sprintf(
                'App\Pet\Repository\PetRepository::persist() expects parameter 1 to be App\Pet\Model\Pet, %s given',
                $modelClass
            )
        );

        /** @var EntityManager $entityManager */
        $entityManager = $builder->create(EntityManager::class, []);

        $repository = new PetRepository($entityManager);
        $repository->persist($model);
    }

    #[DoesNotPerformAssertions]
    public function testPersist(): void
    {
        $pet = new Pet();

        $builder = new MockObjectBuilder();

        /** @var EntityManager $entityManager */
        $entityManager = $builder->create(EntityManager::class, [
            new WithoutReturn('persist', [$pet]),
        ]);

        $repository = new PetRepository($entityManager);
        $repository->persist($pet);
    }

    public function testRemoveWithWrongModel(): void
    {
        $builder = new MockObjectBuilder();

        /** @var ModelInterface $model */
        $model = $builder->create(ModelInterface::class, []);

        $modelClass = $model::class;

        $this->expectException(\TypeError::class);
        $this->expectExceptionMessage(
            \sprintf(
                'App\Pet\Repository\PetRepository::remove() expects parameter 1 to be App\Pet\Model\Pet, %s given',
                $modelClass
            )
        );

        /** @var EntityManager $entityManager */
        $entityManager = $builder->create(EntityManager::class, []);

        $repository = new PetRepository($entityManager);
        $repository->remove($model);
    }

    #[DoesNotPerformAssertions]
    public function testRemove(): void
    {
        $pet = new Pet();

        $builder = new MockObjectBuilder();

        /** @var EntityManager $entityManager */
        $entityManager = $builder->create(EntityManager::class, [
            new WithoutReturn('remove', [$pet]),
        ]);

        $repository = new PetRepository($entityManager);
        $repository->remove($pet);
    }

    #[DoesNotPerformAssertions]
    public function testFlush(): void
    {
        $builder = new MockObjectBuilder();

        /** @var EntityManager $entityManager */
        $entityManager = $builder->create(EntityManager::class, [
            new WithoutReturn('flush', []),
        ]);

        $repository = new PetRepository($entityManager);
        $repository->flush();
    }

    public function testFlushWithUniqueConstraintViolation(): void
    {
        $uniqueConstraintViolationException = new UniqueConstraintViolationException(
            new class("SQLSTATE[23505]: Unique violation: 7 ERROR:  duplicate key value violates unique constraint\nDETAIL:  Key (tag)=(tag1) already exists.", '23505') extends AbstractException {},
            null
        );

        $classMetadata = new ClassMetadata(Pet::class);
        (new PetMapping())->configureMapping($classMetadata);

        $builder = new MockObjectBuilder();

        /** @var EntityManager $entityManager */
        $entityManager = $builder->create(EntityManager::class, [
            new WithException('flush', [], $uniqueConstraintViolationException),
            new WithReturn('getClassMetadata', [Pet::class], $classMetadata),
        ]);

        $repository = new PetRepository($entityManager);

        try {
            $repository->flush();

            self::fail('Expected exception');
        } catch (HttpException $e) {
            self::assertSame(422, $e->getStatus());
            self::assertSame($uniqueConstraintViolationException, $e->getPrevious());
            self::assertSame(
                [['name' => 'tag', 'reason' => 'The value "tag1" is already used']],
                $e->jsonSerialize()['invalidParameters']
            );
        }
    }

    public function testFlushWithOtherException(): void
    {
        $exception = new \RuntimeException('other');

        $builder = new MockObjectBuilder();

        /** @var EntityManager $entityManager */
        $entityManager = $builder->create(EntityManager::class, [
            new WithException('flush', [], $exception),
        ]);

        $repository = new PetRepository($entityManager);

        try {
            $repository->flush();

            self::fail('Expected exception');
        } catch (\RuntimeException $e) {
            self::assertSame($exception, $e);
        }
    }
}
