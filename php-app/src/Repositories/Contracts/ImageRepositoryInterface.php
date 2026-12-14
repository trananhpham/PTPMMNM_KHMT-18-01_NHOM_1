<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

interface ImageRepositoryInterface
{
    /**
     * @param array{collection_id?:string,status?:string,license_code?:string,index_status?:string} $filters
     * @return list<array>
     */
    public function list(array $filters = [], bool $excludeDeleted = true): array;
    /**
     * @param array{collection_id?:string,status?:string,license_code?:string,index_status?:string} $filters
     * @return array{items:list<array>,total:int,page:int,per_page:int,total_pages:int}
     */
    public function listPaginated(
        array $filters = [],
        int $page = 1,
        int $perPage = 24,
        string $sort = 'newest',
        bool $excludeDeleted = true
    ): array;
    public function findById(string $id): ?array;
    public function findBySha256(string $sha256): ?array;
    /**
     * @param list<string> $ids
     * @return array<string, array>
     */
    public function findByIds(array $ids, bool $onlyPublished = false): array;
    /** @return list<string> */
    public function listPublishedIds(?string $collectionId = null, ?string $licenseCode = null): array;
    public function create(array $image): array;
    public function update(string $id, array $fields): bool;
    public function delete(string $id): bool;
}
