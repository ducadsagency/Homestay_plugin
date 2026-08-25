<?php
/**
 * Lỗi khi làm việc với KiotViet.
 *
 * Message của exception này có thể đi ra ngoài log nên tuyệt đối không được chứa
 * PublicApiKey/secretKey (document.md §1, §11).
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Api_Exception extends RuntimeException {
    public function __construct(
        string $message,
        private readonly int $httpStatus = 0,
        private readonly bool $retryable = false
    ) {
        parent::__construct($message);
    }

    public function http_status(): int {
        return $this->httpStatus;
    }

    /** Lỗi tạm thời (timeout, 429, 5xx) — chỉ retry cho method an toàn. */
    public function is_retryable(): bool {
        return $this->retryable;
    }
}
