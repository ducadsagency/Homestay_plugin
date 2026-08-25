<?php
/**
 * Nền chung cho REST controller.
 *
 * Trách nhiệm: parse/validate/format. KHÔNG chứa business logic, KHÔNG gọi $wpdb trực
 * tiếp, KHÔNG gọi wp_remote_*. Đây là điều kiện để domain layer test được.
 */
defined('ABSPATH') || exit;

abstract class Hotel_Booking_Rest_Controller {
    public const REST_NAMESPACE = 'hotel-booking/v1';

    abstract public function register_routes(): void;

    /** @param array<string,mixed> $data */
    protected function ok(array $data, int $status = 200): WP_REST_Response {
        return new WP_REST_Response(['data' => $data], $status);
    }

    /** @param array<string,mixed> $extra */
    protected function error(string $code, string $message, int $status, array $extra = []): WP_REST_Response {
        return new WP_REST_Response([
            'error' => array_merge(['code' => $code, 'message' => $message], $extra),
            'message' => $message,
        ], $status);
    }

    /**
     * Bọc handler và quy đổi exception thành mã HTTP đúng hợp đồng document.md §5.2.
     *
     * @param callable():WP_REST_Response $handler
     */
    protected function handle(callable $handler): WP_REST_Response {
        try {
            return $handler();
        } catch (Hotel_Booking_Conflict_Exception $conflict) {
            return $this->error(
                'BOOKING_CONFLICT',
                $conflict->getMessage(),
                409,
                ['conflicts' => $conflict->conflicts()]
            );
        } catch (InvalidArgumentException $invalid) {
            return $this->error('VALIDATION_ERROR', $invalid->getMessage(), 400);
        } catch (Hotel_Booking_Api_Exception $api) {
            Hotel_Booking_Logger::error('Lỗi KiotViet: ' . $api->getMessage());
            return $this->error('KIOTVIET_UNAVAILABLE', 'Không thể kết nối KiotViet lúc này.', 502);
        } catch (Throwable $error) {
            // Không đưa chi tiết lỗi nội bộ ra ngoài; log đã được redact secret.
            Hotel_Booking_Logger::error('Lỗi không mong đợi: ' . $error->getMessage());
            return $this->error('INTERNAL_ERROR', 'Đã có lỗi xảy ra.', 500);
        }
    }

    /** Trả về response 429 nếu vượt hạn mức, null nếu còn được đi tiếp. */
    protected function rate_limit(string $action, int $limit, int $window, string $identity = ''): ?WP_REST_Response {
        $bucket = $action . ':' . Hotel_Booking_Rate_Limiter::client_ip() . ($identity === '' ? '' : ':' . $identity);
        if (Hotel_Booking_Rate_Limiter::check($bucket, $limit, $window)) {
            return null;
        }
        return $this->error('RATE_LIMITED', 'Bạn thao tác quá nhanh, vui lòng thử lại sau.', 429);
    }

    /** Schema cho tham số branchId — dùng lại ở nhiều route. */
    protected static function arg_branch_id(bool $required = true): array {
        return [
            'required' => $required,
            'type' => 'integer',
            'sanitize_callback' => 'absint',
            'validate_callback' => static fn($value): bool => is_numeric($value) && (int) $value > 0,
        ];
    }

    /** Schema cho tham số thời gian ISO-8601 nghiêm ngặt. */
    protected static function arg_datetime(bool $required = true): array {
        return [
            'required' => $required,
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'validate_callback' => static fn($value): bool => is_string($value)
                && Hotel_Booking_DateTime::try_parse($value) !== null,
        ];
    }
}
