<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

/**
 * Hợp đồng lưu trữ & thống kê nhật ký truy vấn tìm kiếm (không lưu PII / IP thô).
 */
interface SearchLogRepositoryInterface
{
    /**
     * Ghi nhận 1 lượt truy vấn (text hoặc image).
     * @param array{
     *   id?:string,
     *   query_text?:string,
     *   search_type?:string,
     *   collection_slug?:string,
     *   license_code?:string,
     *   orientation?:string,
     *   result_count?:int,
     *   top_score?:float,
     *   latency_ms?:int,
     *   created_at?:string
     * } $log
     */
    public function record(array $log): void;

    /**
     * Tổng quan KPI trong N ngày gần nhất ($days <= 0: toàn bộ lịch sử).
     * @return array{
     *   total_searches:int,
     *   text_searches:int,
     *   image_searches:int,
     *   with_results_count:int,
     *   zero_results_count:int,
     *   hit_rate_pct:float,
     *   zero_rate_pct:float,
     *   avg_latency_ms:float
     * }
     */
    public function summary(int $days = 30): array;

    /**
     * Top câu truy vấn chữ tìm nhiều nhất trong N ngày gần nhất ($days <= 0: toàn bộ).
     * @return list<array{query_text:string,count:int,avg_results:float,avg_latency_ms:float,last_searched_at:string}>
     */
    public function topQueries(int $limit = 15, int $days = 30): array;

    /**
     * Danh sách truy vấn trả về 0 kết quả giúp quản trị viên bổ sung ảnh còn thiếu.
     * @return list<array{query_text:string,count:int,last_searched_at:string}>
     */
    public function zeroResultQueries(int $limit = 15, int $days = 30): array;

    /**
     * Xu hướng lượt tìm kiếm theo từng ngày liên tiếp (mặc định 14 ngày gần nhất).
     * @return list<array{date:string,label:string,total:int,zero_count:int}>
     */
    public function dailyTrend(int $days = 14): array;

    /**
     * Danh sách nhật ký truy vấn gần nhất (phục vụ xuất CSV & kiểm tra).
     * @return list<array>
     */
    public function recent(int $limit = 100, int $days = 0): array;
}
