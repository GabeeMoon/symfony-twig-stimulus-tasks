<?php
namespace App\Repository;

use App\Entity\Task;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Task> */
class TaskRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry) { parent::__construct($registry, Task::class); }

    /** @return Task[] Open tasks first, then newest first. */
    public function search(?string $query, string $status): array
    {
        $qb = $this->createQueryBuilder('t')
            ->orderBy('t.done', 'ASC')->addOrderBy('t.id', 'DESC');
        if ('open' === $status) { $qb->andWhere('t.done = false'); }
        if ('done' === $status) { $qb->andWhere('t.done = true'); }
        if (null !== $query && '' !== trim($query)) {
            $qb->andWhere('LOWER(t.title) LIKE :q OR LOWER(t.project) LIKE :q')
               ->setParameter('q', '%'.strtolower(trim($query)).'%');
        }
        return $qb->getQuery()->getResult();
    }

    /** @return array{total:int, open:int, done:int} */
    public function counts(): array
    {
        $row = $this->createQueryBuilder('t')
            ->select('COUNT(t.id) AS total',
                     'SUM(CASE WHEN t.done = false THEN 1 ELSE 0 END) AS openCount',
                     'SUM(CASE WHEN t.done = true THEN 1 ELSE 0 END) AS doneCount')
            ->getQuery()->getSingleResult();
        return ['total' => (int) $row['total'], 'open' => (int) $row['openCount'], 'done' => (int) $row['doneCount']];
    }
}
