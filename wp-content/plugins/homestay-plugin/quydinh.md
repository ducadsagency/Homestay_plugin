# Đặc tả: Lịch đặt phòng theo khung giờ & tự check-in 24/7

**Trạng thái:** Bản đặc tả để duyệt trước khi code.  
**Nguồn tham chiếu giao diện:** [Tê Tê Home](https://tetehome.vn/) và hai ảnh mẫu người dùng cung cấp.  
**Đích triển khai:** shortcode `[homestay_booking_demo]` của plugin Homestay; không sao chép nhận diện/thương hiệu Tê Tê Home.

## 1. Mục tiêu

Cho khách tự đặt một phòng theo **chi nhánh, ngày và khung giờ** trên một lịch trực quan. Hệ thống phải cho biết ngay ô nào còn trống, ô nào đã hết/qua giờ, giá từng khung giờ và tổng tiền sau khuyến mãi. Sau khi thanh toán thành công, booking được xác nhận và đi tiếp vào luồng tự check-in nếu cơ sở đã tích hợp thiết bị khóa.

Người dùng chính:

- Khách: xem lịch, chọn giờ, đặt và nhận hướng dẫn check-in.
- Lễ tân/vận hành: theo dõi booking, xử lý ngoại lệ, cấp quyền vào phòng khi luồng tự động thất bại.
- Hệ thống: đọc tồn phòng từ KiotViet, tính giá ở máy chủ, giữ chỗ, tạo booking idempotent và ghi nhật ký.

## 2. Phạm vi

### M1 — Đặt phòng theo lịch (bắt buộc)

1. Chọn chi nhánh.
2. Xem lịch trống dạng ma trận 14 ngày, cuộn ngang/dọc được.
3. Chọn một đơn vị đặt phòng và một hoặc nhiều khung giờ hợp lệ.
4. Xem tóm tắt, báo giá và khuyến mãi do máy chủ tính.
5. Nhập thông tin khách, chấp nhận quy định, tạo booking và thanh toán.
6. Nhận mã đặt phòng/trang tra cứu trạng thái.

### M2 — Tự check-in/check-out (tách pha, chỉ làm khi có tích hợp khóa)

1. Xác minh khách trước giờ nhận phòng (OTP và/hoặc CCCD theo quy định vận hành).
2. Khi booking hợp lệ và trong cửa sổ check-in, gửi liên kết hoặc mã vào phòng có thời hạn.
3. Ghi nhận check-in/check-out, hết hạn quyền vào phòng và chuyển trạng thái dọn phòng.
4. Có nút/escalation cho vận hành; không để khách tự mở cửa vô thời hạn.

Không thuộc phạm vi M1: quản trị giá trực tiếp trên frontend, hủy/hoàn tiền tự động, gọi mở khóa bằng API chưa được xác thực, hay lưu ảnh CCCD nếu chưa có chính sách lưu trữ hợp pháp.

## 3. Giao diện khách

### 3.1 Khối đầu trang

- Tiêu đề: `ĐẶT PHÒNG SIÊU TỐC` và phụ đề `Check-in tự động • Không cần lễ tân` chỉ hiển thị khi M2 đã vận hành thật. Trước đó dùng `Đặt phòng theo khung giờ`.
- Danh sách chip chi nhánh. Chip đang chọn có trạng thái rõ ràng; đổi chi nhánh phải xóa lựa chọn cũ và tải lại lịch.
- Khi đang tải, hiển thị skeleton/spinner; khi không có dữ liệu, hiển thị thông báo có hướng dẫn liên hệ thay vì bảng rỗng.

### 3.2 Lịch trống dạng ma trận

Lịch là vùng cuộn độc lập, không làm trang bị tràn ngang.

| Thành phần | Hành vi yêu cầu |
|---|---|
| Cột đầu | Thứ, ngày `dd/mm`, nhãn `Hôm nay`; sticky khi cuộn ngang. |
| Nhóm cột | Mỗi **đơn vị có thể đặt** (phòng hoặc hạng phòng, tùy dữ liệu KiotViet) là một nhóm cột. |
| Cột con | Một khung giờ có nhãn giờ bắt đầu–kết thúc và giá gốc, ví dụ `10:00–13:00 · 269.000đ`. |
| Hàng | Mỗi ngày trong cửa sổ 14 ngày, bắt đầu từ hôm nay theo `Asia/Ho_Chi_Minh`. Có nút lùi/tiến 14 ngày; không cho đi về quá khứ. |
| Ô lịch | Nút có nhãn hỗ trợ trình đọc màn hình: tên phòng, ngày, giờ, giá và trạng thái. Không dùng màu là tín hiệu duy nhất. |

Trạng thái một ô:

| Mã | Hiển thị | Có thể bấm | Ý nghĩa |
|---|---|---:|---|
| `available` | Trắng/trung tính | Có | Còn trống, giá chuẩn. |
| `discounted` | Xanh dương + nhãn giảm | Có | Còn trống, có ưu đãi tiềm năng. Giá cuối cùng vẫn phải lấy từ báo giá máy chủ. |
| `selected` | Vàng | Có | Khách đang chọn trong phiên hiện tại. |
| `booked` | Đỏ, `Đã đặt` | Không | Đã được xác nhận hoặc đang bị giữ chỗ. |
| `past` | Đỏ/xám, `Đã qua giờ` | Không | Khung giờ đã bắt đầu/kết thúc. |
| `unavailable` | Xám, lý do nếu có | Không | Khóa bảo trì, ngừng bán hoặc không còn năng lực. |

Quy tắc chọn:

- Một giỏ chỉ thuộc **một chi nhánh, một đơn vị phòng và một ngày dịch vụ**. Chọn ô thuộc phòng/ngày khác phải yêu cầu thay thế lựa chọn hiện tại.
- Được chọn nhiều khung giờ chỉ khi chúng liền nhau, không chồng lấn, cùng phòng và cùng ngày dịch vụ. Với khung giờ qua đêm, ngày dịch vụ là ngày check-in; backend phải trả `checkOutTime` thực, không tự cộng thời gian ở UI.
- Bấm lại ô `selected` để bỏ chọn. Lịch và panel chi tiết cập nhật tức thời.
- Khi lịch được làm mới hoặc backend báo xung đột, bỏ các ô không còn hợp lệ và hiển thị lý do cụ thể.

### 3.3 Panel “Chi tiết đặt phòng” cố định bên phải

Panel desktop nằm cạnh lịch; mobile chuyển thành bottom sheet hoặc vùng ngay dưới lịch.

Luôn hiển thị:

- Phòng/hạng phòng, chi nhánh, ngày, các khung giờ đã chọn.
- Giá gốc từng khung giờ, giảm giá, phụ phí (nếu có), tổng tạm tính và tiền tệ VND.
- Nút `Xác nhận đặt phòng`; disabled cho tới khi có lựa chọn hợp lệ và báo giá hiện hành.
- Chú giải trạng thái ô lịch.
- Khối khuyến mãi chỉ mang tính gợi ý: ví dụ “đặt 2–3 khung giờ có thể giảm 10–20%”, “4 khung giờ có combo”. Không hard-code phần trăm hoặc giá trong frontend; chỉ hiển thị chương trình mà backend trả về.

Sau khi bấm xác nhận, mở bước thông tin khách:

- Họ tên, số điện thoại, email (email tùy chính sách), số khách, ghi chú.
- Checkbox chấp nhận quy định và liên kết đến nội quy/hủy/hoàn tiền.
- Không tạo booking nếu thiếu tên, điện thoại, lựa chọn hợp lệ hoặc chưa chấp nhận quy định.

## 4. Luồng nghiệp vụ

```text
Chọn chi nhánh
  → tải catalog + ma trận lịch
  → chọn ô/khung giờ
  → POST báo giá ở server
  → hiển thị tổng tiền và ưu đãi thật
  → nhập thông tin khách + đồng ý quy định
  → POST tạo booking với Idempotency-Key
  → server đọc lại availability và giữ chỗ/ghi booking
  → thanh toán
  → webhook thanh toán đã xác thực
  → booking CONFIRMED
  → (M2) mở cửa sổ check-in và gửi mã/link vào phòng
```

### Trạng thái booking

`DRAFT` → `PENDING_PAYMENT` → `CONFIRMED` → `CHECKED_IN` → `CHECKED_OUT`.

Nhánh lỗi: `PAYMENT_EXPIRED`, `CANCELLED`, `NO_SHOW`, `CONFLICT`, `MANUAL_REVIEW`.

- `PENDING_PAYMENT` chỉ giữ chỗ trong thời gian cấu hình (khuyến nghị 10 phút); hết hạn phải nhả tồn.
- `CONFIRMED` chỉ được tạo sau khi máy chủ xác nhận giá, tồn và kết quả thanh toán. Redirect “thanh toán thành công” ở trình duyệt không phải bằng chứng.
- Khi có hai khách chọn cùng một ô, booking gửi sau nhận HTTP `409` với danh sách ô xung đột; frontend tải lại lịch và yêu cầu chọn lại.

## 5. Hợp đồng dữ liệu và API

Plugin hiện đã có các route catalog (`/branches`, `/room-classes`, `/availability`), báo giá (`POST /quote`) và tạo booking (`POST /bookings`) dưới namespace `hotel-booking/v1`. Có thể tái sử dụng chúng cho báo giá/tạo booking; riêng lịch ma trận nên thêm một route tổng hợp để không bắn hàng trăm request từ trình duyệt.

### 5.1 Route mới đề xuất: `GET /hotel-booking/v1/availability-grid`

Query:

```text
branchId=3498&from=2026-09-14&days=14&counterType=2
```

Response công khai tối thiểu:

```json
{
  "timezone": "Asia/Ho_Chi_Minh",
  "generatedAt": "2026-09-10T14:00:00+07:00",
  "branch": { "id": 3498, "name": "Chi nhánh A" },
  "units": [
    {
      "id": 12,
      "name": "Phòng BL No.2",
      "slots": [
        {
          "serviceDate": "2026-09-14",
          "slotId": "12:2026-09-14:1000-1300",
          "checkInTime": "2026-09-14T10:00:00+07:00",
          "checkOutTime": "2026-09-14T13:00:00+07:00",
          "displayTime": "10:00–13:00",
          "baseAmount": 269000,
          "currency": "VND",
          "status": "available",
          "promotionHints": ["multi_slot"]
        }
      ]
    }
  ]
}
```

Yêu cầu route:

- `days` giới hạn 1–31; có rate limit và cache ngắn theo chi nhánh/ngày/counter type.
- Không trả payload KiotViet thô, khóa API, số điện thoại khách hay chi tiết booking của người khác.
- Giá `baseAmount` chỉ để hiển thị; giá thanh toán được chốt lại bằng `POST /quote`.
- Backend đánh dấu `past` theo thời gian server và timezone đã trả về, không tin đồng hồ client.

### 5.2 Báo giá: `POST /hotel-booking/v1/quote`

Payload dùng các ID/thời điểm đã chọn, thông tin phòng/khách chỉ ở dạng ID hợp lệ. Response phải có `quoteId` hoặc `expiresAt`, danh sách dòng tiền, `discountAmount`, `totalAmount`, các khuyến mãi đã áp dụng và xung đột nếu có.

### 5.3 Tạo booking: `POST /hotel-booking/v1/bookings`

- Header bắt buộc: `Idempotency-Key` UUID do client tạo một lần cho mỗi lần submit.
- Backend kiểm tra lại availability, quote chưa hết hạn, thông tin khách và quy định trước khi ghi.
- Response trả `bookingCode`, `uuid`, `status`, tổng tiền và URL/metadata thanh toán công khai cần thiết; không trả secret.
- Cùng idempotency key phải trả cùng kết quả, không tạo trùng booking.

### 5.4 M2: hợp đồng check-in

Chỉ bổ sung sau khi nhà cung cấp khóa/smart lock xác nhận API chính thức.

- `POST /bookings/{uuid}/check-in/verify`: xác thực OTP/CCCD theo chính sách.
- `GET /bookings/{uuid}/access`: trả mã/link có hạn dùng **sau** khi xác thực booking và trong cửa sổ check-in.
- Webhook từ nhà cung cấp khóa phải ký HMAC, có chống replay, lưu audit event nhưng không log PIN/mã mở cửa ở dạng rõ.
- Phải có giới hạn số lần thử, thu hồi mã sau checkout/cancel và đường xử lý thủ công 24/7.

## 6. Quy tắc giá và khuyến mãi

- Tất cả số tiền là số nguyên VND; không dùng float.
- UI có thể cộng giá gốc để preview, nhưng `discountAmount` và `totalAmount` luôn do server tính lại từ dữ liệu hiện thời.
- Mỗi ưu đãi trả về: `id`, `label`, `discountAmount`, `applied`, `reason` (nếu không áp dụng). Nhờ vậy UI giải thích được vì sao khách không được giảm.
- Quy tắc gợi ý 2–3 khung giờ và combo 4 khung giờ phải là cấu hình/promotion engine, không rải điều kiện trong JavaScript.
- Không cộng chồng ưu đãi trừ khi backend quy định rõ ưu tiên/có thể stack.

## 7. Mô hình dữ liệu tối thiểu

| Thực thể | Field quan trọng |
|---|---|
| Branch | `id`, `name`, `timezone`, `active` |
| BookableUnit | `id`, `branchId`, `name`, `counterType`, `active` |
| AvailabilitySlot | `slotId`, `unitId`, `checkInTime`, `checkOutTime`, `baseAmount`, `status`, `version` |
| Quote | `id`, danh sách slot, `baseAmount`, `discountAmount`, `totalAmount`, `expiresAt` |
| Booking | `uuid`, `bookingCode`, `customer`, slot snapshot, `status`, `paymentStatus`, `idempotencyKey` |
| AccessCredential (M2) | `bookingUuid`, `provider`, `validFrom`, `validUntil`, `revokedAt`; tuyệt đối không lưu mã mở cửa plaintext |
| AuditEvent | actor, action, timestamp, correlation/idempotency key, kết quả đã được che dữ liệu nhạy cảm |

## 8. Bảo mật, riêng tư và độ tin cậy

### Luôn làm

- Chỉ server được gọi KiotViet/payment/khóa cửa; frontend chỉ gọi REST WordPress công khai đã allow-list.
- Validate/sanitize toàn bộ input; phân quyền riêng route vận hành; rate limit quote/booking/OTP.
- Khóa tồn ở backend và kiểm tra lại ngay trước khi tạo booking.
- Kiểm tra chữ ký webhook, timestamp và idempotency để chống replay/trùng giao dịch.
- Che số điện thoại, CCCD, token và mã mở cửa trong log/UI vận hành.
- Có lỗi mạng, loading, hết hạn quote, 409 xung đột và trạng thái retry rõ ràng cho khách.

### Phải hỏi trước

- Migration/schema mới, nhà cung cấp thanh toán hoặc smart lock, cách lưu CCCD, cơ chế hoàn tiền, thay đổi chính sách hủy, và quy tắc giảm giá thật.

### Không làm

- Không tin giá/trạng thái ô/giảm giá từ client.
- Không để route công khai đọc booking của khách khác hoặc kích hoạt mở cửa.
- Không đưa PublicApiKey, webhook secret, token thanh toán/PIN khóa vào HTML, JavaScript hay log.
- Không tự suy đoán giao thức hoặc mã mở khóa khi chưa có tài liệu chính thức của nhà cung cấp.

## 9. Kiểm thử và tiêu chí nghiệm thu

Lệnh kiểm tra plugin hiện có:

```powershell
cd nangtho/wp-content/plugins/homestay-plugin
composer test
composer run lint
composer run verify:zero-rename
```

Test bắt buộc:

1. Unit: dựng ma trận lịch từ slot, trạng thái quá giờ, chọn/bỏ/chuyển phòng, slot qua đêm, tính khuyến mãi và tiền VND nguyên.
2. API: validate `days`, branch/unit không hợp lệ, quote hết hạn, request trùng idempotency key, booking xung đột 409, rate limit.
3. Integration: backend đọc lại tồn và chỉ tạo một booking khi hai request tranh cùng slot.
4. E2E browser: desktop/mobile, cuộn lịch, keyboard, screen reader label, loading/error/empty state, thanh toán redirect + webhook xác nhận.
5. M2: mã vào phòng chỉ hoạt động đúng cửa sổ, bị thu hồi sau checkout/cancel, webhook giả/chữ ký sai bị từ chối.

Nghiệm thu M1 khi:

- Khách nhìn được lịch 14 ngày theo chi nhánh, không thấy slot đã qua giờ có thể bấm.
- Chọn slot cập nhật panel và báo giá đúng từ server.
- Không thể tạo hai booking cho cùng slot; khách nhận thông báo chọn lại rõ ràng.
- Giá, khuyến mãi, trạng thái thanh toán và mã booking nhất quán sau refresh/retry.
- Không có lỗi console, endpoint sai trạng thái, hoặc dữ liệu nhạy cảm trên response công khai.

Nghiệm thu M2 chỉ khi đã test với thiết bị thật: check-in cấp quyền đúng thời điểm, check-out/cancel thu hồi quyền, và vận hành có thể can thiệp khi khóa/API lỗi.

## 10. Thứ tự triển khai đề xuất

1. Chốt đơn vị đặt là **phòng thực** hay **hạng phòng**, lịch khung giờ và quy tắc chọn nhiều slot.
2. Tạo `availability-grid` + test/cachi![alt text](image.png)ng; giữ `quote` và `bookings` làm nguồn chân lý.
3. Thay phần chọn phòng hiện tại trong `public/js/booking-demo.js` bằng calendar grid và panel chi tiết; giữ bước thông tin khách/booking.
4. Hoàn thiện xung đột, giữ chỗ, thanh toán webhook và trang tra cứu.
5. Sau khi M1 ổn định mới tích hợp eKYC/OTP/smart lock cho M2.

## 11. Quyết định cần chốt trước khi code

1. Calendar đặt **phòng thực** hay đặt **hạng phòng** rồi hệ thống mới gán phòng?
2. Khung giờ chuẩn của từng chi nhánh là gì; có khung qua đêm không; một booking có được chọn slot không liền nhau không?
3. Chính sách giữ chỗ, hủy, hoàn tiền và no-show là gì?
4. Thanh toán dùng cổng nào; phải thanh toán đủ hay có đặt cọc?
5. Check-in cần OTP, CCCD, cả hai hay duyệt thủ công; dữ liệu định danh được lưu bao lâu?
6. Hãng khóa nào được dùng, API/webhook/sandbox của hãng có sẵn không?

## 12. Lịch khung giờ và combo đã chốt

`Liên tiếp` nghĩa là các slot kề nhau trong lịch của cùng một phòng/ngày dịch vụ; không bắt buộc thời điểm kết thúc của slot trước phải sát thời điểm bắt đầu của slot sau. Backend phải chọn các slot theo thứ tự lịch này, không suy đoán từ thời lượng.

### Quy tắc chung

- 2 slot kề nhau: giảm 25%.
- 3 slot kề nhau: giảm 30%.
- 4 slot kề nhau: giảm 40%.
- Bảng ngoại lệ bên dưới luôn ưu tiên hơn quy tắc chung.
- Mọi amount lưu/truyền dưới dạng số nguyên VND; server tính quote cuối, client chỉ hiển thị.

| Cơ sở · phòng | Slot theo thứ tự lịch (`giờ · giá`) | Combo đã xác nhận |
|---|---|---|
| HOME 2 · Xanh | 09:00–12:00 · 240.000; 13:00–16:00 · 240.000; 17:00–20:00 · 240.000; 21:00–08:00 (+1) · 400.000 | 2: 360.000; 3: 504.000; 4: 672.000 |
| HOME 2 · Hồng | 10:00–14:00 · 290.000; 15:00–17:00 · 200.000; 18:00–20:00 · 200.000; 21:00–09:00 (+1) · 400.000 | 2: 367.500; 3: 483.000; 4: 654.000 |
| HOME 2 · Cam | 08:00–12:00 · 290.000; 13:00–17:00 · 290.000; 18:00–21:00 · 240.000; 22:00–07:00 (+1) · 350.000 | 2: 435.000; 3: 574.000; 4: 678.600 (giảm 42%) |
| HOME 1 · Mây | 09:00–15:00 · 370.000; 16:00–19:00 · 270.000; 20:00–08:00 (+1) · 420.000 | 2: 480.000; 3: 689.000 (giảm 35%) |
| HOME 3 · Blackpink | 09:00–12:00 · 270.000; 13:00–19:00 · 370.000; 20:00–08:00 (+1) · 420.000 | 2: 480.000; 3: 689.000 (giảm 35%) |
| HOME 4 · Blue | 08:00–16:00 · 520.000; 17:00–20:00 · 320.000; 21:00–07:00 (+1) · 520.000 | 2: 630.000; 3: 720.800 (giảm 47%) |
| HOME 5 · Ruby | 12:00–20:00 · 520.000; 22:00–10:00 (+1) · 520.000 | 2: 728.000 (giảm 30%) |
| Bến Tre · Olive | 08:00–12:00 · 299.000; 13:00–17:00 · 299.000; 18:00–21:00 · 249.000; 22:00–07:00 (+1) · 449.000 | 2: 448.500; 3: 508.200 (giảm 40%); 4: 609.120 (giảm 53%) |
| Bến Tre · Red | 09:00–17:00 · 399.000; 18:00–21:00 · 249.000; 22:00–08:00 (+1) · 499.000 | 2: 518.400 (giảm 20%); 3: 607.910 (giảm 47%) |

### Mapping bắt buộc trước khi triển khai

Mỗi hàng cấu hình phải được gắn với cặp bất biến `branchId` + `roomClassId` lấy từ catalog KiotViet. Không dùng tên `HOME`/tên phòng làm khóa nghiệp vụ; tên chỉ để hiển thị. Hiện môi trường local chưa truy cập được Apache/REST catalog, nên cần bật lại dịch vụ hoặc cung cấp bảng mapping ID trước khi route được code.
