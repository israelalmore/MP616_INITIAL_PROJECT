<?php

namespace App\Repository;

use App\Entity\Nurse;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Nurse>
 */
class NurseRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Nurse::class);
    }

    /**
     * @return list<Nurse>
     */
    public function findAll(): array
    {
        return $this->createQueryBuilder('n')
            ->orderBy('n.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array{items: list<Nurse>, hasNext: bool}
     */
    public function findPage(int $page, int $limit): array
    {
        $nurses = $this->createQueryBuilder('n')
            ->orderBy('n.id', 'ASC')
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit + 1)
            ->getQuery()
            ->getResult();

        $hasNext = \count($nurses) > $limit;
        if ($hasNext) {
            array_pop($nurses);
        }

        return [
            'items' => $nurses,
            'hasNext' => $hasNext,
        ];
    }

    public function findByUsername(string $username): ?Nurse
    {
        return $this->createQueryBuilder('n')
            ->andWhere('LOWER(n.username) = LOWER(:username)')
            ->setParameter('username', $username)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function save(Nurse $nurse): void
    {
        $entityManager = $this->getEntityManager();
        $entityManager->persist($nurse);
        $entityManager->flush();
    }

    public function validateCredentials(string $username, string $password): bool
    {
        return $this->findByCredentials($username, $password) !== null;
    }

    public function findByCredentials(string $username, string $password): ?Nurse
    {
        $nurse = $this->findByUsername($username);
        $storedPassword = $nurse?->getPassword();

        if (
            $nurse === null
            || $nurse->getUsername() !== $username
            || $storedPassword === null
            || !hash_equals($storedPassword, $password)
        ) {
            return null;
        }

        return $nurse;
    }
}
