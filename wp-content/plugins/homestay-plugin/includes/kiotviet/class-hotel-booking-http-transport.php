<?php
/**
 * Transport thật, bọc wp_remote_request().
 *
 * Không log body và không đưa chi tiết WP_Error ra ngoài vì header Authorization/
 * PublicApiKey có thể nằm trong đó.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Http_Transport implements Hotel_Booking_Transport {
    public function send(string $url, string $method, array $headers, ?string $body, int $timeout): array {
        $args = [
            'method' => $method,
            'timeout' => $timeout,
            'headers' => $headers,
            'redirection' => 0,
        ];
        if ($body !== null) {
            $args['body'] = $body;
        }
        $response = wp_remote_request($url, $args);
        if (is_wp_error($response)) {
            Hotel_Booking_Logger::debug('Lỗi kết nối KiotViet: ' . $response->get_error_code());
            throw new Hotel_Booking_Api_Exception('Không thể kết nối KiotViet.', 0, true);
        }
        return [
            'status' => (int) wp_remote_retrieve_response_code($response),
            'body' => (string) wp_remote_retrieve_body($response),
        ];
    }
}
