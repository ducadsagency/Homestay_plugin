<?php
/**
 * Lớp trừu tượng cho tầng HTTP.
 *
 * Đây là điểm chèn fake trong test: document.md Task 2 yêu cầu "viết transport fake test",
 * điều đó chỉ khả thi khi client KHÔNG gọi thẳng wp_remote_request().
 */
defined('ABSPATH') || exit;

interface Hotel_Booking_Transport {
    /**
     * @param array<string,string> $headers
     * @return array{status:int,body:string}
     * @throws Hotel_Booking_Api_Exception khi không kết nối được.
     */
    public function send(string $url, string $method, array $headers, ?string $body, int $timeout): array;
}
