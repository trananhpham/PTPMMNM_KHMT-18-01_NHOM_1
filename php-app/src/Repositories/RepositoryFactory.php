<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Config\AppConfig;
use App\Repositories\Contracts\CollectionRepositoryInterface;
use App\Repositories\Contracts\EmbeddingRepositoryInterface;
use App\Repositories\Contracts\EvalQueryRepositoryInterface;
use App\Repositories\Contracts\ImageRepositoryInterface;
use App\Repositories\Contracts\SearchLogRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Repositories\Mongo\MongoBridgeClient;
use App\Repositories\Mongo\MongoCollectionRepository;
use App\Repositories\Mongo\MongoEmbeddingRepository;
use App\Repositories\Mongo\MongoEvalQueryRepository;
use App\Repositories\Mongo\MongoImageRepository;
use App\Repositories\Mongo\MongoSearchLogRepository;
use App\Repositories\Mongo\MongoUserRepository;
use App\Repositories\Sql\PdoConnection;
use App\Repositories\Sql\SqlCollectionRepository;
use App\Repositories\Sql\SqlEmbeddingRepository;
use App\Repositories\Sql\SqlEvalQueryRepository;
use App\Repositories\Sql\SqlImageRepository;
use App\Repositories\Sql\SqlSearchLogRepository;
use App\Repositories\Sql\SqlUserRepository;

/**
 * Factory khởi tạo toàn bộ Repository theo DB_DRIVER (.env).
 * Chỉ cần đổi DB_DRIVER=mongodb -> pgsql/mysql mà không sửa bất kỳ Controller/View nào.
 */
final class RepositoryFactory
{
    public UserRepositoryInterface $users;
    public CollectionRepositoryInterface $collections;
    public ImageRepositoryInterface $images;
    public EmbeddingRepositoryInterface $embeddings;
    public EvalQueryRepositoryInterface $evalQueries;
    public SearchLogRepositoryInterface $searchLogs;

    public function __construct()
    {
        $driver = AppConfig::dbDriver();
        if ($driver === 'mongodb') {
            $client = new MongoBridgeClient();
            $this->users = new MongoUserRepository($client);
            $this->collections = new MongoCollectionRepository($client);
            $this->images = new MongoImageRepository($client);
            $this->embeddings = new MongoEmbeddingRepository($client);
            $this->evalQueries = new MongoEvalQueryRepository($client);
            $this->searchLogs = new MongoSearchLogRepository($client);
            return;
        }

        $pdo = PdoConnection::get();
        $this->users = new SqlUserRepository($pdo);
        $this->collections = new SqlCollectionRepository($pdo);
        $this->images = new SqlImageRepository($pdo);
        $this->embeddings = new SqlEmbeddingRepository($pdo);
        $this->evalQueries = new SqlEvalQueryRepository($pdo);
        $this->searchLogs = new SqlSearchLogRepository($pdo);
    }
}
