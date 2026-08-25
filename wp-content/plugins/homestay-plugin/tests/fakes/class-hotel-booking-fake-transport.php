<?php
/**
 * Transport giả cho test (document.md Task 2).
 *
 * Cho phép ép sẵn response 200/4xx/5xx hoặc lỗi kết nối, đồng thời ghi lại request để
 * assert rằng PublicApiKey được gửi đúng và KHÔNG lọt vào message lỗi.
 */
declare(strict_types=1);

final class Hotel_Booking_Fake_Transport implements Hotel_Booking_Transport {
    /** @var array<int,array<string,mixed>> */
    public array $requests = [];

    /** @var array<int,array{status:int,body:string}|Throwable> */
    private array $queue = [];

    /** @param array<string,mixed> $body */
    public function queue_json(int $status, array $body): void {
        $this->queue[] = ['status' => $status, 'body' => (string) json_encode($body)];
    }

    public function queue_raw(int $status, string $body): void {
        $this->queue[] = ['status' => $status, 'body' => $body];
    }

    public function queue_failure(Throwable $error): void {
        $this->queue[] = $error;
    }

    public function send(string $url, string $method, array $headers, ?string $body, int $timeout): array {
        $this->requests[] = [
            'url' => $url,
            'method' => $method,
            'headers' => $headers,
            'body' => $body,
        ];
        $next = array_shift($this->queue);
        if ($next === null) {
            throw new Hotel_Booking_Api_Exception('FakeTransport: hết response đã nạp sẵn.');
        }
        if ($next instanceof Throwable) {
            throw $next;
        }
        return $next;
    }

    public function last_request(): ?array {
        return $this->requests === [] ? null : $this->requests[count($this->requests) - 1];
    }

    public function request_count(): int {
        return count($this->requests);
    }
}
