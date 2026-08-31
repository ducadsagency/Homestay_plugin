<?php
/**
 * Cùng một Idempotency-Key nhưng nội dung yêu cầu khác lần trước.
 *
 * Tách riêng khỏi Hotel_Booking_Conflict_Exception vì hai thứ này khác hẳn nhau dù cùng
 * trả HTTP 409: bên kia là "ô vừa bị người khác đặt mất" — khách chỉ cần chọn ô khác;
 * còn đây là "khoá này đã dùng cho một đơn khác" — chọn ô khác không giải quyết được gì,
 * phải đổi khoá. Gộp chung mã lỗi sẽ khiến giao diện hiện lời khuyên sai.
 *
 * Vì sao phải chặn thay vì cứ trả đơn cũ: khoá idempotency không tự nó chứng minh người
 * gửi là ai. Nếu chỉ tra khoá rồi trả thẳng bản ghi tìm được thì một yêu cầu có nội dung
 * khác vẫn nhận về mã đơn, trạng thái và số tiền của đơn cũ. Luồng booking KiotViet trong
 * chính plugin này đã chặn đúng như vậy từ trước — xem Hotel_Booking_Intent_Repository
 * ::request_hash() và test tests/unit/IdempotencyHashTest.php.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Idempotency_Conflict_Exception extends RuntimeException {
}
