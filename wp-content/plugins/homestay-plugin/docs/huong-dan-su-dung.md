# Hướng dẫn sử dụng Homestay Plugin

> Phiên bản plugin 1.2.0 · DB version 1.1.0 · Yêu cầu WordPress 6.0+ và PHP 8.1+
>
> Tài liệu này viết dựa trên code thật trong `wp-content/plugins/homestay-plugin`, không dựa trên kế hoạch. Mỗi mục đều ghi rõ đường dẫn file để bạn kiểm chứng lại.

**Đọc mục [14. Những gì plugin KHÔNG làm](#14-những-gì-plugin-không-làm) trước khi bàn giao cho người vận hành.** Có vài thứ người dùng sẽ mặc định là có nhưng thực tế không có, và biết trước thì đỡ mất thời gian đi tìm.

---

## Mục lục

1. [Plugin gồm ba phần](#1-plugin-gồm-ba-phần)
2. [Cài đặt và kích hoạt](#2-cài-đặt-và-kích-hoạt)
3. [Cấu hình bắt buộc](#3-cấu-hình-bắt-buộc)
4. [Tạo trang đặt phòng cho khách](#4-tạo-trang-đặt-phòng-cho-khách)
5. [Luồng đặt phòng của khách](#5-luồng-đặt-phòng-của-khách)
6. [Màn hình quản trị](#6-màn-hình-quản-trị)
7. [Webhook từ KiotViet](#7-webhook-từ-kiotviet)
8. [Đồng bộ nền và hàng đợi](#8-đồng-bộ-nền-và-hàng-đợi)
9. [REST API cho frontend riêng](#9-rest-api-cho-frontend-riêng)
10. [Khuyến mại](#10-khuyến-mại)
11. [Dành cho lập trình viên](#11-dành-cho-lập-trình-viên)
12. [Vòng đời dữ liệu](#12-vòng-đời-dữ-liệu)
13. [Xử lý sự cố](#13-xử-lý-sự-cố)
14. [Những gì plugin KHÔNG làm](#14-những-gì-plugin-không-làm)
15. [Tình trạng kiểm chứng](#15-tình-trạng-kiểm-chứng)

---

## 1. Plugin gồm ba phần

| Phần | Dùng để làm gì | File chính |
|---|---|---|
| **REST API** | Nguồn dữ liệu cho frontend đặt phòng, chạy độc lập với WordPress | `includes/rest/` |
| **Màn hình quản trị** | Người vận hành xem đặt phòng, đồng bộ, cấu hình | `admin/` |
| **Shortcode demo** | Giao diện đặt phòng mẫu để nghiệm thu API | `public/` |

Điểm cần nắm ngay: **plugin là bản sao chỉ-đọc của KiotViet, cộng thêm khả năng tạo đặt phòng mới.** Nó đọc dữ liệu từ KiotViet về, lưu lại, hiển thị; nó tạo được Order mới. Nó **không** sửa và **không** huỷ được gì trên KiotViet — lý do ở mục 14.

---

## 2. Cài đặt và kích hoạt

1. Copy thư mục `homestay-plugin` vào `wp-content/plugins/`
2. Vào **wp-admin → Plugins**, tìm **Homestay Plugin**, bấm **Kích hoạt**
3. Menu **Homestay** xuất hiện ở thanh bên trái (icon multisite)

Khi kích hoạt, plugin chạy migration tạo 11 bảng trong database, tất cả đều có tiền tố của site (`wp_hotel_orders`, `wp_hotel_order_details`, …). Xem `includes/database/class-hotel-booking-schema.php`.

**Nếu site chạy PHP dưới 8.1**, plugin tự dừng và hiện thông báo đỏ trong admin thay vì gây lỗi trắng trang. Code dùng `readonly` property nên không hạ được yêu cầu này.

**Deploy bằng FTP hoặc `git pull`?** Không sao. Migration còn được kiểm tra lại ở mỗi lần tải trang qua hook `plugins_loaded`, nên bảng vẫn được tạo dù activation hook không chạy (`includes/class-hotel-booking-plugin.php:19`).

---

## 3. Cấu hình bắt buộc

**Homestay → Cấu hình** (`/wp-admin/admin.php?page=hotel-booking-settings`)

| Ô | Bắt buộc | Ý nghĩa |
|---|---|---|
| **PublicApiKey** | Có | Khoá tích hợp KiotViet cấp. Thiếu ô này thì mọi thao tác đồng bộ và đặt phòng đều thất bại |
| **Retailer code** | Có, nếu dùng webhook | Mã cửa hàng, dùng để kiểm chữ ký webhook |
| **Webhook secretKey** | Có, nếu dùng webhook | Khoá bí mật ký webhook |
| **Origin frontend được phép** | Có, nếu frontend khác tên miền | Mỗi dòng một origin: `https://booking.example.com` |
| **Timezone gửi KiotViet** | Không | Bỏ trống = dùng timezone của WordPress |

### Nên đặt khoá trong `wp-config.php` thay vì ô nhập

Khoá lưu trong ô nhập nằm ở bảng `wp_options` dưới dạng chữ thường — ai đọc được database là đọc được khoá. Đặt hằng số trong `wp-config.php` thì khoá không bao giờ vào database:

```php
define( 'HOTEL_BOOKING_PUBLIC_API_KEY', 'khoa-cua-ban' );
define( 'HOTEL_BOOKING_WEBHOOK_SECRET', 'secret-cua-ban' );
define( 'HOTEL_BOOKING_RETAILER_CODE', 'ma-cua-hang' );
```

Hằng số **luôn thắng** ô nhập. Khi có hằng số `HOTEL_BOOKING_PUBLIC_API_KEY`, trang cấu hình sẽ hiện dòng chữ báo ô nhập đang bị bỏ qua (`includes/support/class-hotel-booking-settings.php:17`).

### Về ô CORS — đọc kỹ chỗ này

Mặc định danh sách rỗng, nghĩa là **chặn mọi request từ tên miền khác**. Điều này chỉ ảnh hưởng khi frontend nằm ở tên miền khác WordPress:

- Dùng shortcode demo trên chính site WordPress → không cần điền, cùng origin
- Có frontend riêng (Next.js, React…) ở `booking.example.com` → **bắt buộc** điền, không thì trình duyệt chặn sạch, kể cả bước tạo booking

Lý do phải khai báo tường minh: header `Idempotency-Key` là header tuỳ biến, nên trình duyệt luôn gửi preflight `OPTIONS` trước. Không cho phép origin thì preflight fail và request thật không bao giờ đi (`includes/rest/class-hotel-booking-cors.php`).

Ô này chỉ nhận đúng dạng `scheme://host[:port]`. Dán vào một URL có đường dẫn (`https://a.com/booking`) thì phần đó bị loại bỏ khi lưu.

### Base URL KiotViet là một giả định

`includes/kiotviet/class-hotel-booking-client.php:13` ghi thẳng: base URL `https://api-integration-hotel.kiotviet.vn/public/` là **giả định**, vì tài liệu KiotViet được cung cấp không nêu rõ. Nếu KiotViet cho bạn URL khác, đặt hằng số:

```php
define( 'HOTEL_BOOKING_KIOTVIET_BASE_URL', 'https://url-that.kiotviet.vn/public/' );
```

Không cần sửa code. Đây là chỗ duy nhất cần đổi.

---

## 4. Tạo trang đặt phòng cho khách

**Không có URL sẵn.** Plugin không tự tạo trang nào khi kích hoạt. Bạn phải tạo:

1. **wp-admin → Trang → Thêm trang mới**
2. Đặt tiêu đề, ví dụ "Đặt phòng"
3. Dán vào nội dung: `[homestay_booking_demo]`
4. **Đăng**
5. URL chính là permalink của trang vừa tạo

Nếu trang hiện ra dòng chữ `[homestay_booking_demo]` nguyên văn thay vì giao diện, nghĩa là plugin chưa được kích hoạt.

### Tham số shortcode

| Tham số | Mặc định | Tác dụng |
|---|---|---|
| `branch` | trống | Chọn sẵn chi nhánh theo id, khách không phải chọn |
| `title` | `Đặt phòng` | Tiêu đề hiển thị phía trên khối |

```
[homestay_booking_demo branch="123" title="Đặt phòng Homestay Đà Lạt"]
```

CSS và JavaScript **chỉ nạp trên trang thực sự có shortcode**, không làm nặng phần còn lại của site (`public/class-hotel-booking-shortcode.php:44`).

### Khách không cần đăng nhập

Đây là quyết định đã chốt: người lạ vào thẳng trang là đặt được phòng, không cần tài khoản WordPress. Route tạo booking để `permission_callback => __return_true`.

---

## 5. Luồng đặt phòng của khách

Năm bước, mỗi bước gọi một route REST:

| Bước | Khách làm gì | Route được gọi |
|---|---|---|
| 1 | Chọn chi nhánh, kiểu tính tiền (giờ/ngày/đêm), giờ nhận và trả phòng | `GET /branches` |
| 2 | Chọn hạng phòng và số lượng | `GET /availability` |
| 3 | Chọn thêm đồ ăn, thức uống, dịch vụ | `GET /products` |
| 4 | Nhập họ tên, số điện thoại, xem báo giá | `POST /quote` |
| 5 | Xác nhận | `POST /bookings` |

Xong bước 5, khách nhận **mã đặt phòng**. Mã này cũng là thứ duy nhất tra cứu lại được đơn của mình.

### Hai tình huống lỗi mà khách sẽ gặp — và cách giao diện xử lý

**"Yêu cầu trước chưa rõ kết quả. Bấm gửi lại…"**

Xảy ra khi plugin đã gửi yêu cầu sang KiotViet nhưng mất kết nối trước khi biết kết quả. Khách bấm gửi lại là **an toàn**: giao diện giữ nguyên `Idempotency-Key` cũ, nên hệ thống nhận ra đây là cùng một yêu cầu và không tạo đơn thứ hai.

Đây là điểm dễ làm sai nhất khi ai đó viết lại frontend. Sinh key mới lúc thử lại là cách chắc chắn tạo hai đặt phòng cho cùng một khách.

**"Một số lựa chọn không còn khả dụng. Danh sách đã được cập nhật."**

Có người khác đặt mất phòng trong lúc khách đang điền form. Giao diện tải lại danh sách phòng và bắt chọn lại — cố ý không giữ lựa chọn cũ, vì giá và tình trạng phòng do máy chủ quyết định chứ không phải trình duyệt.

### Món mua thêm chưa vào Order KiotViet

Khách chọn đồ ăn thức uống ở bước 3 thì màn hình xác nhận sẽ hiện:

> *Món mua thêm đã được ghi nhận phía website nhưng chưa nằm trong đặt phòng KiotViet. Lễ tân sẽ xác nhận lại.*

Câu này **không phải lỗi và không được xoá đi**. Tài liệu KiotViet không mô tả field nào để gửi danh sách món kèm theo Order. Plugin lưu món ở bảng riêng của mình và báo trạng thái `pending_contract`. Nói với khách rằng món đã vào đơn KiotViet là nói sai, và lễ tân sẽ là người lãnh hậu quả.

Muốn bỏ câu này thì phải có tài liệu KiotViet mô tả cách gửi món kèm Order trước đã.

---

## 6. Màn hình quản trị

Cả ba trang đều yêu cầu quyền `manage_options` (mặc định chỉ Administrator).

| Trang | URL |
|---|---|
| Đặt phòng | `/wp-admin/admin.php?page=hotel-booking` |
| Vận hành | `/wp-admin/admin.php?page=hotel-booking-operations` |
| Cấu hình | `/wp-admin/admin.php?page=hotel-booking-settings` |

### 6.1 Trang Đặt phòng — danh sách

Bộ lọc có sẵn:

- **Trạng thái**: Đã đặt / Hoàn thành / Đã hủy / Chưa xác nhận
- **Chi nhánh** theo id
- **Khoảng ngày tạo** (từ ngày – đến ngày, tính trọn cả ngày)
- **Tìm kiếm** theo mã đặt phòng hoặc uuid

20 dòng mỗi trang. Phía trên có số đếm theo từng trạng thái.

**Trang này đọc từ bản sao trong database, không gọi KiotViet.** Mở trang quản trị mà phải chờ API bên ngoài thì vừa chậm vừa tốn quota. Muốn dữ liệu mới nhất thì bấm đồng bộ ở trang Vận hành, hoặc bấm nút đọc lại trong từng đơn.

### 6.2 Trang Đặt phòng — chi tiết

Bấm vào mã đặt phòng để mở. Màn hình chi tiết có:

- **Thông tin đơn**: mã, uuid, trạng thái, chi nhánh, kênh bán, thời gian nhận/trả phòng, người lớn/trẻ em, ghi chú
- **Dòng phòng và phụ phí**: phụ phí hiển thị thụt vào dưới dòng phòng cha để thấy rõ cái nào thuộc cái nào
- **Món mua thêm**: phần plugin tự lưu, kèm trạng thái đồng bộ
- **Đối soát**: tạm tính, giảm giá, thu khác, tổng cộng
- **Tệp đính kèm**: chỉ hiện khi có dữ liệu — hiện chưa có cách nạp, xem mục 14
- **Nút "Đọc lại từ KiotViet"**

Nút đọc lại chạy **ngay lập tức**, không đẩy vào hàng đợi — người bấm đang cần biết kết quả, bắt họ tự đoán khi nào xong thì vô nghĩa.

### 6.3 Trang Vận hành

**Nút "Đồng bộ ngay"** làm bốn việc:

1. Đọc lại danh sách kênh bán từ KiotViet
2. Dò lại các yêu cầu đặt phòng chưa rõ kết quả
3. Dọn bộ nhớ đệm hết hạn
4. Xoá bộ nhớ đệm danh mục

Nó **không thay đổi gì trên KiotViet**. Chỉ đọc về.

**Bảng "Trạng thái đồng bộ"** — mỗi nguồn dữ liệu một dòng, kèm thời điểm đồng bộ cuối và lỗi gần nhất. Đây là chỗ đầu tiên cần nhìn khi nghi ngờ dữ liệu cũ.

**Bảng "Đặt phòng chưa xác định kết quả"** — quan trọng nhất trang này.

Đây là những yêu cầu đã gửi sang KiotViet nhưng mất kết nối trước khi nhận phản hồi. Plugin **không biết** đơn đã được tạo hay chưa. Bảng hiện Idempotency-Key, số lần đã dò lại, thời điểm tạo.

> **Quy trình xử lý:** mở KiotViet đối chiếu xem đơn có tồn tại không, **rồi mới** quyết định cho khách đặt lại. Cho đặt lại mà không kiểm tra là cách tạo đơn trùng.

Hệ thống tự dò lại các mục này theo nền, nhưng nếu KiotViet không phản hồi thì chúng vẫn nằm đó chờ người xử lý.

**Bảng "Kênh bán"** — danh sách đọc từ KiotViet: id, tên, hoạt động hay không, mô tả, ngày tạo.

### 6.4 Trang Cấu hình

Ngoài các ô nhập ở mục 3, trang này còn hiện:

- **URL nhận webhook** — copy để dán sang KiotViet
- **Shortcode demo** — copy để dán vào trang
- **Lỗi gần nhất** — kèm thời điểm
- **Thông tin hệ thống** — DB version, đang dùng Action Scheduler hay WP-Cron

Các cảnh báo tự hiện khi cần: chưa khai báo origin CORS, DB version lệch, thiếu Action Scheduler.

---

## 7. Webhook từ KiotViet

Webhook giúp bản sao trong WordPress cập nhật ngay khi đơn thay đổi trên KiotViet, thay vì chờ người bấm đồng bộ.

**URL nhận:** lấy ở trang Cấu hình, dạng `https://site-cua-ban.com/wp-json/hotel-booking/v1/webhook`

**Cần khai báo bên KiotViet:** URL trên, cùng `retailerCode` và `secretKey` khớp với ô đã điền trong plugin.

### Ba sự kiện được xử lý

`ORDER_CREATED`, `ORDER_UPDATED`, `ORDER_CANCELLED`. Sự kiện khác bị từ chối với lỗi 400 (`includes/support/class-hotel-booking-webhook-signature.php:12`).

### Cách plugin kiểm tra

Mỗi webhook phải qua đủ ba cửa:

1. **Chữ ký HMAC-SHA256** trên header `x-signature`, so sánh bằng `hash_equals` để không rò rỉ thông tin qua thời gian xử lý
2. **Thời gian** trên header `x-timestamp` phải nằm trong cửa sổ 5 phút — chặn việc phát lại request cũ
3. **Trùng lặp**: cùng một sự kiện gửi hai lần thì lần sau trả `duplicate: true` và không xử lý lại

Sai chữ ký hay quá hạn đều trả cùng một thông báo `Invalid webhook authentication` — cố ý không nói rõ sai ở đâu, để người dò không biết mình đang tiến gần hơn hay xa hơn.

Handler chỉ xác thực rồi lưu rồi trả 200, mọi việc nặng đẩy sang hàng đợi. KiotViet không phải chờ.

---

## 8. Đồng bộ nền và hàng đợi

Ba loại việc chạy nền:

| Việc | Khi nào |
|---|---|
| Đồng bộ một Order | Nhận webhook, hoặc gọi `hotel_booking_sync_order()` |
| Xử lý webhook đã lưu | Ngay sau khi nhận webhook hợp lệ |
| Dò lại yêu cầu chưa rõ kết quả | Khi tạo booking gặp sự cố kết nối |

### Nên cài Action Scheduler

Plugin dùng **Action Scheduler** nếu có, không thì lùi về **WP-Cron**.

WP-Cron chỉ chạy khi có người truy cập site. Site ít khách thì việc nền có thể treo hàng giờ — webhook đã nhận nhưng bản sao chưa cập nhật. Trang Vận hành sẽ hiện cảnh báo vàng khi không tìm thấy Action Scheduler.

Action Scheduler đi kèm WooCommerce; không dùng WooCommerce thì cài gói riêng.

---

## 9. REST API cho frontend riêng

Namespace: `hotel-booking/v1` · Gốc: `https://site-cua-ban.com/wp-json/hotel-booking/v1/`

Tài liệu đầy đủ kèm ví dụ ở [`rest-api.md`](rest-api.md) và [`openapi.json`](openapi.json). Dưới đây là bảng tra nhanh.

| Route | Method | Quyền | Giới hạn |
|---|---|---|---|
| `/branches` | GET | Công khai | 120 lần / phút |
| `/room-classes` | GET | Công khai | 120 lần / phút |
| `/availability` | GET | Công khai | 120 lần / phút |
| `/products` | GET | Công khai | 120 lần / phút |
| `/quote` | POST | Công khai | 30 lần / phút |
| `/bookings` | POST | Công khai | 10 lần / 5 phút |
| `/bookings/{uuid}` | GET | Công khai | 60 lần / phút |
| `/bookings` | GET | **Cần `manage_options`** | 60 lần / phút |
| `/webhook` | POST | Chữ ký HMAC | — |

### Vì sao danh sách đặt phòng không công khai

`GET /bookings/{uuid}` công khai, nhưng `GET /bookings` thì không. Khác biệt nằm ở chỗ:

- **uuid** là GUID do KiotViet cấp, trả về đúng một lần khi tạo đơn. Không đoán được, nên nó đóng vai trò vé vào cửa cho riêng người đặt.
- **Danh sách** trả về toàn bộ đơn của khách sạn: doanh thu, công suất phòng, và cả kho uuid để tra tiếp từng đơn. Đây là dữ liệu vận hành, không phải dữ liệu khách tự xem.

Site cần hành vi khác thì lọc lại bằng `hotel_booking_can_list_bookings` (mục 11).

### Idempotency-Key — bắt buộc khi tạo booking

`POST /bookings` **bắt buộc** có header `Idempotency-Key`. Thiếu là lỗi 400.

Quy tắc cho frontend, chỉ có một câu: **một lần khách bấm đặt = một key, giữ nguyên key đó qua mọi lần thử lại.**

| Tình huống | Kết quả |
|---|---|
| Cùng key, cùng nội dung, đã thành công | Phát lại kết quả cũ, không tạo đơn mới |
| Cùng key, **khác** nội dung | 409 `IDEMPOTENCY_CONFLICT` |
| Cùng key, đơn đang xử lý | 409 `IDEMPOTENCY_IN_PROGRESS` |
| Cùng key, chưa rõ kết quả | 409 `IDEMPOTENCY_UNRESOLVED` — thử lại sau ~60 giây, **vẫn dùng key cũ** |

### Bảng mã lỗi

| Mã | HTTP | Nghĩa | Frontend nên làm gì |
|---|---|---|---|
| `VALIDATION_ERROR` | 400 | Dữ liệu gửi lên sai | Hiện lỗi, cho sửa |
| `IDEMPOTENCY_KEY_REQUIRED` | 400 | Thiếu header | Lỗi lập trình, phải sửa code |
| `IDEMPOTENCY_CONFLICT` | 409 | Key đã dùng cho nội dung khác | Sinh key mới cho lần đặt mới |
| `IDEMPOTENCY_IN_PROGRESS` | 409 | Đang xử lý | Chờ rồi thử lại cùng key |
| `IDEMPOTENCY_UNRESOLVED` | 409 | Chưa xác định được kết quả | Chờ 60 giây, thử lại **cùng key** |
| `BOOKING_CONFLICT` | 409 | Phòng vừa bị đặt mất | Tải lại danh sách phòng |
| `KIOTVIET_REJECTED` | 422 | KiotViet từ chối | Hiện lỗi, không tự thử lại |
| `KIOTVIET_UNAVAILABLE` | 502 | Không liên lạc được KiotViet | Thử lại **cùng key** sau 60 giây |
| `NOT_FOUND` | 404 | Không có đơn này | — |
| `RATE_LIMITED` | 429 | Gọi quá nhiều | Giãn nhịp |
| `INTERNAL_ERROR` | 500 | Lỗi hệ thống | Báo khách, kiểm tra log |

Phân biệt `KIOTVIET_REJECTED` và `KIOTVIET_UNAVAILABLE` rất quan trọng: cái đầu nghĩa là **chắc chắn chưa tạo đơn** (KiotViet từ chối), cái sau nghĩa là **không biết** (mạng đứt giữa chừng). Chỉ cái sau mới cần dò lại.

### Body gửi lên chỉ chứa lựa chọn

Backend **bỏ qua** mọi giá tiền, tổng tiền, giảm giá, trạng thái và version do frontend gửi. Nó đọc lại giá từ KiotViet trước khi tạo Order.

Không phải để phòng thủ hình thức: giá gửi từ trình duyệt là giá người dùng sửa được. Body chỉ nên chứa `branchId`, `counterType`, thời gian, `roomClasses` (id + quantity + note), `addonItems`, thông tin khách, và `payment` (chỉ `method` + `amount`).

---

## 10. Khuyến mại

**Chưa có giao diện cho phần này.** Rule khuyến mại lưu trong option `hotel_booking_promotion_rules`, chỉ đặt được bằng WP-CLI hoặc code.

```bash
wp option update hotel_booking_promotion_rules --format=json '[
  {
    "ruleCode": "SUMMER10",
    "label": "Giảm 10% mùa hè",
    "percent": 10,
    "appliesTo": "all",
    "expiresAt": "2026-09-30T23:59:59+07:00",
    "active": true
  }
]'
```

| Trường | Bắt buộc | Ghi chú |
|---|---|---|
| `ruleCode` | Có | Mã rule, hiện trong phần giảm giá của đơn |
| `label` | Không | Nhãn hiển thị cho khách |
| `percent` | Chọn một | Phần trăm, 0–100 |
| `amount` | Chọn một | Số tiền cố định. Vượt quá tiền phòng thì cắt bằng tiền phòng |
| `appliesTo` | Không | `"all"` hoặc mảng id hạng phòng |
| `expiresAt` | Không | Quá hạn thì rule tự ngừng áp dụng |
| `active` | Có | Phải là `true`, không thì rule bị bỏ qua |

Có cả `percent` lẫn `amount` thì `percent` thắng. Rule đầu tiên khớp sẽ được dùng, không cộng dồn nhiều rule.

**Khuyến mại luôn do máy chủ quyết định.** Frontend không gửi mã giảm giá lên được — rule chỉ đọc từ option của site. Chưa cấu hình rule nào thì không có khuyến mại nào, plugin cố ý không bịa ra.

---

## 11. Dành cho lập trình viên

### Filter

```php
// Cho một capability khác xem được danh sách đặt phòng qua REST.
add_filter( 'hotel_booking_can_list_bookings', function ( $allowed ) {
    return $allowed || current_user_can( 'edit_shop_orders' );
} );
```

### Hàm tiện dụng

```php
hotel_booking_table( 'hotel_orders' );  // tên bảng đầy đủ kèm prefix
hotel_booking_db_version();             // DB version đang cài
hotel_booking_rest_url( 'branches' );   // URL đầy đủ của một route
hotel_booking_sync_order( $uuid );      // đẩy một Order vào hàng đợi đồng bộ
```

### Quy ước tên field — đừng đổi

Toàn bộ cột mirror từ KiotViet **giữ nguyên tên gốc**, kể cả camelCase và chữ hoa: `customerId`, `checkInTime`, `Description` (đúng, chữ D hoa). Không đổi sang `snake_case`.

Lý do rất thực tế: đối chiếu dữ liệu giữa hai hệ thống mà tên field lệch nhau thì mỗi lần debug đều phải dịch qua lại trong đầu, và đó là lúc lỗi lọt lưới. Script `bin/verify-zero-rename.php` kiểm tra ràng buộc này — số field bị đổi tên phải bằng 0.

Cột do plugin thêm vào (không có trong KiotViet) được đánh dấu `PLUGIN EXTENSION` trong `class-hotel-booking-schema.php`.

### Tiền tệ

Tiền lưu dạng **số nguyên đơn vị nhỏ nhất**, không bao giờ dùng `FLOAT`. Cột DECIMAL(19,4). Xem `includes/support/class-hotel-booking-money.php`.

---

## 12. Vòng đời dữ liệu

| Thao tác | Chuyện gì xảy ra với dữ liệu |
|---|---|
| **Kích hoạt** | Tạo hoặc cập nhật 11 bảng. Không tạo dữ liệu mẫu nào |
| **Vô hiệu hoá** | Dọn hàng đợi và khoá migration. **Toàn bộ dữ liệu còn nguyên** |
| **Gỡ cài đặt** | **Mặc định vẫn giữ nguyên dữ liệu** |

Gỡ plugin không xoá gì cả. Muốn xoá thật thì phải chủ động bật cờ:

```bash
wp option update hotel_booking_delete_data_on_uninstall 1
```

**Không có nút nào trong giao diện bật cờ này** — cố ý, để không ai xoá nhầm dữ liệu đặt phòng thật bằng một cú bấm. Sau khi bật cờ, lần gỡ plugin tiếp theo sẽ xoá 11 bảng và 9 option, không khôi phục được.

Nâng cấp plugin thì migration tự chạy, có khoá chống chạy chồng. Migration **không bao giờ xoá cột** — chỉ thêm mới hoặc nới lỏng ràng buộc.

---

## 13. Xử lý sự cố

### "Chưa cấu hình PublicApiKey nên mọi thao tác đồng bộ sẽ thất bại"

Điền PublicApiKey ở trang Cấu hình, hoặc đặt hằng số trong `wp-config.php`.

### Giao diện demo hiện "Chưa có chi nhánh nào"

Theo thứ tự:

1. PublicApiKey đã điền chưa?
2. Base URL KiotViet có đúng không? Nó đang là **giả định** (mục 3)
3. Xem **Lỗi gần nhất** ở trang Vận hành hoặc Cấu hình
4. Server có ra được Internet không? Nhiều hosting chặn outbound HTTP

### Trang đặt phòng hiện chữ `[homestay_booking_demo]`

Plugin chưa kích hoạt.

### Frontend riêng bị lỗi CORS

Điền origin vào ô **Origin frontend được phép**. Đúng dạng `https://ten-mien.com`, không kèm đường dẫn, không kèm dấu `/` cuối.

### Đặt phòng xong nhưng admin không thấy đơn

Đơn tạo qua REST được lưu ngay. Nếu không thấy:

1. Bỏ hết bộ lọc trên trang danh sách
2. Kiểm tra bảng **Đặt phòng chưa xác định kết quả** ở trang Vận hành
3. Bấm **Đồng bộ ngay**

### Webhook trả 401

Ba nguyên nhân, thông báo lỗi cố ý không phân biệt:

1. `secretKey` trong plugin khác với bên KiotViet
2. `retailerCode` không khớp
3. Đồng hồ server lệch quá 5 phút so với thực tế — kiểm tra NTP

### Dữ liệu cũ, không tự cập nhật

Kiểm tra hàng đợi. Không có Action Scheduler thì WP-Cron chỉ chạy khi có người vào site (mục 8).

### Khách báo bị trừ tiền hai lần / có hai đơn

Kiểm tra frontend có sinh `Idempotency-Key` mới ở mỗi lần bấm thử lại không. Đó là nguyên nhân số một. Giao diện demo trong plugin giữ đúng key cũ — dùng nó làm mẫu tham chiếu.

---

## 14. Những gì plugin KHÔNG làm

Phần này để tránh việc người vận hành đi tìm những nút không tồn tại.

### Không sửa, không huỷ đặt phòng từ wp-admin

Tài liệu KiotViet được cung cấp **không có endpoint cập nhật hay huỷ Order**. Thêm nút vào giao diện rồi để nó báo lỗi mỗi lần bấm thì tệ hơn là không có nút.

**Muốn sửa hay huỷ: thao tác trên KiotViet, rồi bấm "Đọc lại từ KiotViet" trong trang chi tiết.**

### Không quản lý phòng, giá, khách hàng

Toàn bộ danh mục là bản sao từ KiotViet. Sửa ở KiotViet, plugin đọc về.

### Món mua thêm không vào Order KiotViet

Đã giải thích ở mục 5. Lưu ở bảng riêng, trạng thái `pending_contract`, lễ tân xác nhận thủ công.

### Không có giao diện cấu hình khuyến mại

Chỉ đặt được bằng WP-CLI hoặc code (mục 10).

### Không có thanh toán trực tuyến

`payment` chỉ ghi nhận phương thức (`cash` / `card` / `transfer`) và số tiền. Không tích hợp cổng thanh toán nào.

### Không cảnh báo trùng phòng

Có sẵn hàm `find_overlaps()` kiểm tra chồng lấn thời gian, nhưng **chưa nối vào công việc giám sát nào**. Không có cảnh báo tự động khi phát hiện trùng.

### Ba khoảng trống trong tài liệu KiotViet

Chi tiết ở [`missing-kiotviet-docs.md`](missing-kiotviet-docs.md):

1. **API đính kèm file** — bảng `hotel_order_attachments` và phần hiển thị trong trang chi tiết đã sẵn sàng, nhưng chưa có endpoint nào để nạp dữ liệu vào, nên mục này luôn rỗng
2. **Quy tắc `applyCondition` / `priceSteps`** của bảng giá — plugin đang dùng cách tính đơn giản nhất
3. **Field `code` của chi nhánh** — chưa rõ có tồn tại không

Ba mục này cần tài liệu từ KiotViet mới xử lý được, không phải thứ đọc code là ra.

---

## 15. Tình trạng kiểm chứng

Phần này nói thẳng để không ai hiểu nhầm mức độ tin cậy.

### Đã kiểm chứng bằng công cụ

| Kiểm tra | Kết quả |
|---|---|
| Cú pháp JavaScript (`node --check`) | Đạt |
| 36 chuỗi hiển thị khớp hai chiều PHP ↔ JS | Đạt |
| 89 file PHP: cân bằng ngoặc, autoloader, class tham chiếu | Đạt |
| 7 view: cân bằng `if/endif`, `foreach/endforeach` | Đạt |
| Zero-rename: 61 field KiotViet giữ nguyên tên | Rename count = 0 |
| OpenAPI: 30 tham chiếu `$ref` | 0 tham chiếu hỏng |

### Đã chạy thật trên WordPress (2026-08-31)

Chạy trên WP 6.7.2 + PHP 8.2.33 + MariaDB 11.4.4, `WP_DEBUG` bật.

| Hạng mục | Kết quả |
|---|---|
| `php -l` toàn bộ | 113 file, **0 lỗi** |
| Bộ test PHPUnit 10.5 | **109 test / 183 assertion — toàn bộ đạt** |
| Kích hoạt plugin | Tạo đủ 17 bảng, seeder nạp 6 cơ sở / 9 phòng / 30 ca / 12 quy tắc combo |
| 4 màn hình quản trị + sửa phòng + tab combo | HTTP 200, không lỗi PHP nào |
| Lưu phòng qua form quản trị | Ghi DB đúng, giữ nguyên tiếng Việt |
| Shortcode `[homestay_booking_grid]` trên frontend | Render đủ bảng, CSS/JS, payload nhúng |
| 11 route REST | Đăng ký đủ; `GET /grid` trả đúng dữ liệu |
| Đặt phòng qua `POST /site-bookings` | Tạo đơn, tính combo đúng, trả ô lại khi đẩy KiotViet thất bại |
| Chạy cùng WooCommerce | Không xung đột; Action Scheduler khả dụng |

### CHƯA từng chạy

| Hạng mục | Tình trạng |
|---|---|
| Gọi API KiotViet thật | Chưa — cần PublicApiKey thật |
| Webhook từ KiotViet | Chưa |
| Đối soát tự động đơn `unknown` với KiotViet thật | Chưa — logic có unit test, nhưng chưa từng chạy với API thật |
| Thao tác JavaScript trên trình duyệt (chọn ô, panel khách) | Chưa |
| Chạy cùng plugin dashboardd | Chưa |

**Kiểm tra tĩnh không chứng minh plugin chạy đúng**, nhưng phần động ở bảng trên thì có. Phần còn thiếu tập trung ở ranh giới với KiotViet — chỗ duy nhất không mô phỏng được nếu không có khoá thật.

### Việc nên làm trước khi lên production

1. Điền PublicApiKey thật rồi chạy lại luồng đặt phòng — đơn phải về trạng thái `confirmed` thay vì `failed`
2. **Map mã hạng phòng KiotViet cho từng phòng** trong *Cơ sở & Phòng*; chưa map thì bảng đặt phòng trống hoàn toàn
3. Kiểm tra webhook bằng một sự kiện thật từ KiotViet
4. **Xác nhận base URL và timezone KiotViet** đúng như giả định trong mục 3. Từ bản 1.3.0
   đây không còn là việc "cho chắc": bộ đối soát tự động dựa vào cửa sổ thời gian của
   `order/list` để kết luận "đơn chưa được tạo" rồi **trả ô cho khách khác** — timezone
   sai là trả ô oan, tức rủi ro bán trùng
5. Giả lập một lần timeout (ngắt mạng khi đang đặt) và xem đơn `unknown` được đối soát:
   cron 5 phút phải tự chốt `confirmed`/trả ô, nút **Đối soát ngay** trong *Đặt phòng*
   phải chạy được bằng tay
6. Bấm thử luồng chọn ô và đặt phòng trên trình duyệt thật

---

## Tài liệu liên quan

| File | Nội dung |
|---|---|
| [`huong-dan-shortcode-booking-grid.md`](huong-dan-shortcode-booking-grid.md) | Setup và sử dụng bảng lịch đặt phòng `[homestay_booking_grid]` |
| [`booking-grid.md`](booking-grid.md) | Tài liệu kỹ thuật của bảng lịch: filter, hợp đồng dữ liệu |
| [`rest-api.md`](rest-api.md) | Đặc tả đầy đủ 9 route kèm ví dụ |
| [`openapi.json`](openapi.json) | Đặc tả OpenAPI, nạp được vào Postman hoặc Swagger |
| [`db-report.md`](db-report.md) | Sơ đồ 11 bảng và quan hệ |
| [`kiotviet-field-mapping.md`](kiotviet-field-mapping.md) | Đối chiếu 61 field KiotViet ↔ cột database |
| [`missing-kiotviet-docs.md`](missing-kiotviet-docs.md) | Những chỗ tài liệu KiotViet còn thiếu |
| [`phases/`](phases/) | Báo cáo từng phase xây dựng giao diện |
| [`../bin/README.md`](../bin/README.md) | Ba script kiểm tra và giới hạn của chúng |
