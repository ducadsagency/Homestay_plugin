# Script kiểm tra

## `verify-zero-rename.php`

Deliverable bắt buộc theo `db.md §28`: fail nếu có field KiotViet bị đổi tên trong schema.
Cần PHP CLI.

```
php bin/verify-zero-rename.php
```

## Ba script Python

Đây là **phương án tạm** cho tới khi có PHP CLI trên máy, **không thay thế** `php -l` và
PHPUnit. Chúng bắt được lỗi cấu trúc và lỗi liên kết, nhưng không chạy được code nên không
phát hiện lỗi logic.

Chạy từ thư mục gốc của plugin:

```
python bin/check-structure.py    # ngoặc, quy ước tên file cho autoloader, class tham chiếu
python bin/check-templates.py    # cân bằng if/endif, foreach/endforeach trong view
python bin/check-strings.py      # chuỗi hiển thị khớp hai chiều giữa PHP và JavaScript
node --check public/js/booking-demo.js
```

### Chúng đã bắt được gì

| Lỗi | Script |
| --- | --- |
| Tiêu đề bước chọn phòng dùng nhầm chuỗi thông báo lỗi, khiến khách vừa vào đã tưởng bị lỗi | `check-strings.py` |
| Cờ phân biệt hoa thường trong `verify-zero-rename.php` báo nhầm `Description` đúng chuẩn thành `description` bị đổi tên | Bản chạy thử tương đương |

### Chúng KHÔNG bắt được gì

- Lỗi cú pháp PHP thật sự (thiếu dấu chấm phẩy, sai kiểu tham số...).
- Lỗi logic, lỗi truy vấn SQL, lỗi khi gọi KiotViet.
- Bất cứ điều gì chỉ lộ ra khi mở trang trên trình duyệt.

Có PHP CLI rồi thì chạy `composer verify` và bỏ qua nhóm script này.
