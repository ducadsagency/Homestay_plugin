# Đặc tả: Khuyến mãi theo khung giờ liên tiếp và số phòng

**Trạng thái:** Đã duyệt đặc tả · Chờ duyệt kế hoạch  
**Ngày:** 2026-09-13

## Mục tiêu

Cho quản trị viên cấu hình chương trình giảm giá riêng theo từng chi nhánh. Một rule gồm trạng thái bật/tắt, số khung giờ liên tiếp tối thiểu, số phòng tối thiểu đặt cùng lúc và phần trăm giảm giá.

Khách chọn các ô trên lịch. Một booking hợp lệ cho tính khuyến mãi là một hình chữ nhật: mọi phòng được chọn phải có cùng thời điểm bắt đầu, cùng thời điểm kết thúc và các ô nằm kề nhau theo thứ tự lịch. Server xác minh lại lịch, giá và tình trạng phòng từ KiotViet; client không bao giờ quyết định phần trăm hay số tiền giảm.

Ví dụ cấu hình cho một chi nhánh:

| Số khung liên tiếp tối thiểu | Số phòng tối thiểu | Giảm giá |
| ---: | ---: | ---: |
| 2 | 1 | 25% |
| 3 | 1 | 30% |
| 4 | 2 | 35% |

Hai điều kiện số khung giờ và số phòng là **AND**. Nếu nhiều rule cùng khớp, chỉ áp dụng rule có phần trăm cao nhất; không cộng dồn. Giảm giá chỉ áp dụng tiền phòng, không áp dụng dịch vụ thêm hoặc thanh toán.

## Quyết định nghiệp vụ

- Rule thuộc một `branchId`; không có rule toàn hệ thống.
- Dải slot được xem là liền nhau khi các ô đứng kế nhau trong thứ tự schedule của cùng dải phòng; khoảng nghỉ vận hành giữa giờ kết thúc và bắt đầu không làm đứt chuỗi. Dải được phép đi qua nửa đêm nếu ô kế tiếp của schedule nằm ở ngày sau.
- Tất cả phòng trong một lần đặt dùng cùng dải slot. Đây cũng là ràng buộc của payload KiotViet chỉ có một cặp `checkInTime`/`checkOutTime` chung.
- Mỗi rule có mã định danh ổn định do server sinh, `active`, `minimumConsecutiveSlots`, `minimumRooms` và `percent`.
- Khi chưa có rule active khớp cho branch, báo giá và đơn giữ nguyên giá KiotViet.
- Rule legacy trong option `hotel_booking_promotion_rules` vẫn được giữ để đối soát nhưng không được đọc hoặc tự chuyển đổi sang rule mới, vì khác ngữ nghĩa.

## Tech stack và điểm tích hợp

- WordPress plugin PHP, REST API công khai hiện có và JavaScript thuần trong shortcode.
- Availability và báo giá hiện lấy lại dữ liệu từ KiotViet.
- `Hotel_Booking_Quote_Service` là nơi duy nhất chọn rule và tính giá giảm.
- `Hotel_Booking_Order_Builder` gửi đơn giá phòng sau giảm trong `roomClasses[].price`; không thêm field lạ vào payload KiotViet.
- Không thêm thư viện, bảng database hay migration. Rule lưu trong một WordPress option mới, theo map `branchId`.

## Contract dữ liệu

Option đề xuất `hotel_booking_branch_promotion_rules`:

```php
[
    123 => [
        [
            'id' => 'server-generated-id',
            'active' => true,
            'minimumConsecutiveSlots' => 2,
            'minimumRooms' => 1,
            'percent' => 25,
        ],
    ],
]
```

Giá trị lưu phải được server sanitize: `branchId`, số khung và số phòng là số nguyên dương; `percent` là số trong khoảng 1–100. Dòng thiếu hoặc sai kiểu bị bỏ qua khi đọc; không được làm hỏng các rule khác.

Request đặt phòng giữ `branchId`, thời gian và các room class/quantity; shortcode mới gửi thêm `slotSelection` để server kiểm tra chính xác các ô đã được chọn. Mỗi phần tử nêu `roomClassId` cùng dãy cặp `checkInTime`/`checkOutTime`; server đối chiếu từng cặp với schedule, thứ tự và dải chung trước khi đếm slot. Request cũ không có `slotSelection` vẫn đặt với giá nguyên, nhưng không đủ điều kiện hưởng khuyến mãi. Frontend không gửi hoặc được server tin cậy vào `slotCount`, `percent`, `discount`, `unitPrice` hay `total`.

Quote trả về mức giảm đã xác minh cùng rule được áp dụng để UI giải thích. Đơn giá xác minh trong quote phải là đơn giá đã giảm ở đúng độ chính xác KiotViet; tổng quote phải bằng tổng giá thực sự được gửi trong `roomClasses[].price`, tránh chênh lệch do làm tròn.

## Trải nghiệm quản trị

Trong `Homestay → Cấu hình`, thêm mục **Khuyến mãi theo khung giờ**:

- Chọn chi nhánh để cấu hình độc lập.
- Mỗi dòng có toggle Bật, ô “Từ … khung giờ liên tiếp”, “Từ … phòng”, “Giảm … %” và nút Xóa.
- Nút “Thêm rule” tạo một dòng trống; lưu toàn bộ bảng bằng nonce và quyền `manage_options`.
- Hiển thị mô tả đọc được, ví dụ: “Đặt từ 3 khung giờ liên tiếp và 2 phòng: giảm 30%”.
- Không có rule mặc định và không có thao tác tự động bật lại các khuyến mãi cũ.

## Trải nghiệm khách

- Lịch hỗ trợ chọn nhiều ô trống nhưng chỉ giữ một selection hình chữ nhật hợp lệ: nhiều phòng × một dải slot chung, liền nhau.
- Không cho chọn ô quá khứ, đã đặt, không còn phòng, ô không đứng kề selection hiện tại hoặc phòng có dải thời gian khác nhau.
- Khi selection đổi, frontend gọi quote server; panel chi tiết hiển thị tiền phòng, rule/mức giảm nếu có và tổng cuối.
- Server là nguồn quyết định cuối. Nếu client bị sửa hoặc availability thay đổi, quote/submit trả lỗi hợp lệ thay vì tạo đơn sai giá.

## Cấu trúc dự kiến

```text
admin/…settings…                         UI và lưu rule theo branch
includes/domain/calendar-schedule…       Một nguồn chung để kiểm tra chuỗi slot
includes/domain/promotion-engine…        Đọc rule, chọn rule tốt nhất, tính giá
includes/domain/quote-service…           Xác minh slot/availability và tạo giá sau giảm
includes/domain/order-builder…           Chỉ gửi giá đã xác minh sang KiotViet
includes/rest/…booking…                  Parse/validate selection mới
public/js/booking-demo.js                Selection đa ô và hiển thị quote
tests/unit/…                             Rule, liền kề, quote, payload và settings
docs/promotion-rules-spec.md             Đặc tả này
```

## Phong cách mã

Mọi logic giá và kiểm tra điều kiện nằm ở PHP domain; JavaScript chỉ quản lý tương tác và render dữ liệu do server trả về.

```php
// Chỉ lấy một rule tốt nhất sau khi server đã xác minh branch, dải slot và quantity.
$rule = $this->promotions->best_match($branchId, $slotCount, $roomQuantity);
if ($rule === null) {
    return $verifiedRoomPrice;
}

return $verifiedRoomPrice->apply_percent_discount($rule['percent']);
```

Tên method dùng `snake_case` theo convention plugin, input được khai báo bằng PHPDoc array shape và money đi qua `Hotel_Booking_Money`, không dùng float trực tiếp để tính giá.

## Lệnh kiểm tra

```powershell
E:\Xampp\php\php.exe -l includes/domain/class-hotel-booking-promotion-engine.php
E:\Xampp\php\php.exe -l includes/domain/class-hotel-booking-quote-service.php
E:\Xampp\php\php.exe -l includes/domain/class-hotel-booking-order-builder.php
node --check public/js/booking-demo.js
E:\Xampp\php\php.exe tests/unit/PromotionEngineTest.php
python bin/check-structure.py
python bin/check-strings.py
```

Nếu môi trường sau này có PHPUnit, chạy thêm `vendor/bin/phpunit -c phpunit.xml`; hiện plugin chưa có `vendor/bin/phpunit`, nên không được tự cài dependency chỉ để chạy test.

## Chiến lược kiểm thử

Viết test trước cho từng lát dọc:

1. Đọc/sanitize rule theo branch, bật/tắt, chọn một mức % cao nhất và không stack.
2. Xác minh chuỗi slot theo schedule: ô kề nhau, ô bị bỏ qua, khác thời gian giữa các phòng và trường hợp qua nửa đêm.
3. Quote: đúng điều kiện thì giảm tiền phòng; không đúng thì giá nguyên; addon không giảm; client gửi `%` hoặc giá giả không ảnh hưởng kết quả.
4. Order payload: `roomClasses[].price` đúng giá đã giảm, mọi room class dùng một check-in/check-out, không có field KiotViet không được công bố.
5. Settings: capability, nonce, sanitize, thêm/xóa rule và cô lập rule giữa các branch.
6. Browser/manual trên WordPress khi có session hợp lệ: click/keyboard selection, responsive, thông báo lỗi và đối chiếu quote với đơn test được người dùng cho phép.

## Ranh giới

- **Luôn làm:** kiểm tra quyền/nonce ở admin; server xác minh lại rule, slot, availability và giá; viết test RED trước code; lint PHP/JS; giữ lịch sử discount cũ.
- **Hỏi trước:** thay đổi schema/migration, thêm dependency, thay đổi contract KiotViet, chạy POST tạo Order thật hoặc bật feature trên production.
- **Không bao giờ:** tin giá/giảm giá từ client; cộng dồn rule; áp dụng cho addon; commit secret; xóa rule legacy/history; gửi field không nằm trong contract Order KiotViet.

## Tiêu chí hoàn thành

1. Admin cấu hình được rule active/inactive riêng cho từng chi nhánh và không có rule mặc định ngầm.
2. UI chỉ cho tạo selection một dải slot liên tiếp, chung thời điểm cho mọi phòng.
3. Server từ chối `slotSelection` có ô không kề nhau theo schedule hoặc không cùng dải, kể cả khi request bị tự sửa; request cũ thiếu selection vẫn giữ giá nguyên.
4. Rule cao nhất thỏa cả số slot và số phòng được áp dụng đúng một lần lên toàn bộ tiền phòng.
5. Quote, tổng hiển thị và `roomClasses[].price` gửi KiotViet nhất quán sau làm tròn.
6. Không khớp rule thì giữ nguyên hành vi giá hiện tại; dữ liệu khuyến mãi cũ vẫn còn để đối soát.
7. Toàn bộ unit/static check nêu trên pass; E2E tạo đơn thật chỉ chạy khi có dữ liệu test và chấp thuận riêng.

## Câu hỏi đã chốt

- Có cho phép nhiều room class trong một booking không? **Có**, miễn tất cả cùng một khoảng thời gian liên tục.
- Có cộng dồn rule không? **Không**, chọn % cao nhất.
- KiotViet có nhận giá phòng đã giảm không? **Có**, theo xác nhận nghiệp vụ, qua `roomClasses[].price`.

## Quy ước đã chốt

- Chuỗi hợp lệ là các ô kề nhau theo schedule, không đòi timestamp chạm nhau; chuỗi có thể qua nửa đêm nếu lịch đặt ô kế tiếp ở ngày sau.
- “Số phòng” là tổng `quantity` của mọi room class trong selection, không phải số loại phòng.
- Giảm cùng một % cho toàn bộ tiền phòng của booking, không giới hạn theo từng loại phòng.
