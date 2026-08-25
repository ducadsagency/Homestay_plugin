# Phase giao diện (UI Phase)

> **Bối cảnh thay đổi phạm vi.** `document.md` phần mở đầu và §10 cấm tạo HTML/CSS/JS/
> shortcode trong phase backend. Ngày 2026-08-25 chủ dự án yêu cầu bổ sung giao diện quản
> trị thao tác được và giao diện demo đặt phòng cho khách. Đây là **phase mới nối tiếp**,
> không phải làm trái spec cũ — spec cũ vẫn đúng cho phase backend đã hoàn thành.

## Ràng buộc vẫn giữ nguyên

Hai giới hạn dưới đây đến từ tài liệu KiotViet, không phải lựa chọn thiết kế, nên giao diện
mới **không** được phá:

| Ràng buộc | Nguồn | Hệ quả lên UI |
| --- | --- | --- |
| WordPress không cập nhật/huỷ Order | `document.md §1`, `§11` — tài liệu KiotViet không có endpoint update/cancel | Màn hình admin chỉ **đọc** và **đồng bộ lại**, không có nút sửa/huỷ booking |
| Addon chưa vào Order KiotViet | `document.md §2`, `§11` — `POST /public/order` không có field dòng sản phẩm | Mọi nơi hiển thị addon phải ghi rõ `pending_contract`, không được trình bày như đã nằm trong Order |

Ngoài ra `document.md` Task 7 ghi "không tạo CRUD booking" — giữ nguyên.

## Danh sách phase

| Phase | Nội dung | Báo cáo |
| --- | --- | --- |
| 1 | Khung admin + danh sách đặt phòng có bộ lọc và phân trang | `phase-1-report.md` |
| 2 | Chi tiết đặt phòng + màn hình vận hành (đồng bộ, intent treo, kênh bán) | `phase-2-report.md` |
| 3 | Giao diện demo cho khách: shortcode, assets, toàn bộ luồng từ chọn thời gian tới xác nhận | `phase-3-report.md` |
| 4 | Rà soát tổng thể, kiểm tra tĩnh, tài liệu bàn giao | `phase-4-report.md` |

Mỗi phase có một commit riêng và một báo cáo riêng trong thư mục này.

> **Ghi chú về việc gộp phase.** Kế hoạch ban đầu tách giao diện khách thành hai phase
> (nền + luồng đặt). Khi triển khai thì ranh giới đó cắt ngang một file JavaScript liền
> mạch: phase trước sẽ phải ship những hàm rỗng mà phase sau mới điền. Ship hàm rỗng để
> giữ đúng số phase là tệ hơn gộp lại, nên hai phase được nhập thành phase 3.

## Điều kiện môi trường

Chủ dự án đã quyết định bỏ qua việc dựng môi trường PHP và chạy test (Q6). Vì vậy toàn bộ
giao diện dưới đây **chưa từng được mở trên trình duyệt**. Mỗi báo cáo phase đều ghi rõ
phần nào đã kiểm chứng được và phần nào chưa.
