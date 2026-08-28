/**
 * Lắp ráp bảng lịch đặt phòng.
 *
 * Nhiệm vụ: tìm mọi khối [data-hb-grid] trên trang, đọc payload nhúng sẵn, tạo store,
 * gắn component và nối các sự kiện. Không chứa logic hiển thị (nằm ở components) cũng
 * không chứa logic tính tiền (nằm ở store).
 *
 * Đổi chi nhánh hoặc đổi khoảng ngày thì gọi REST /grid; frontend chỉ biết REST API của
 * WordPress, không biết gì về KiotViet.
 */
(function (ns) {
    'use strict';

    var config = ns.config || {};
    var text = ns.text || {};
    var components = ns.components;

    function readSchema(root) {
        var holder = root.querySelector('[data-hb-grid-schema]');
        if (!holder) {
            return {};
        }
        try {
            return JSON.parse(holder.textContent || '{}');
        } catch (error) {
            return {};
        }
    }

    function request(params) {
        var url = (config.restUrl || '') + 'grid';
        var query = Object.keys(params)
            .filter(function (key) {
                return params[key] !== '' && params[key] !== null && params[key] !== undefined;
            })
            .map(function (key) {
                return encodeURIComponent(key) + '=' + encodeURIComponent(params[key]);
            })
            .join('&');

        return fetch(url + (query ? '?' + query : ''), {
            headers: { Accept: 'application/json', 'X-WP-Nonce': config.nonce || '' },
            credentials: 'same-origin'
        }).then(function (response) {
            return response.json().then(function (body) {
                if (!response.ok) {
                    // Đánh dấu lỗi do máy chủ trả về. Chỉ những lỗi này mới có thông
                    // điệp viết cho khách; lỗi tầng mạng ném ra TypeError kèm chuỗi
                    // tiếng Anh của trình duyệt, không được phép hiện lên giao diện.
                    var failure = new Error((body && body.message) || text.networkError || '');
                    failure.fromServer = true;
                    throw failure;
                }
                return (body && body.data) || {};
            });
        });
    }

    /**
     * Văn bản đọc cho khách sau khi gửi đơn.
     *
     * Ưu tiên data.message của máy chủ: nó đã viết đúng theo TỪNG trạng thái và đã dịch
     * sẵn phía PHP (present() / on_order_created() / on_api_error() / on_unknown() của
     * Hotel_Booking_Site_Booking_Service) — chuỗi cứng bên dưới chỉ là đường lui phòng khi
     * phản hồi thiếu message, không phải nguồn sự thật.
     */
    function bookingResultText(data) {
        if (data && data.message) {
            return String(data.message);
        }
        var status = data && data.status;
        var fallback = text.bookingPending;
        if (status === 'confirmed') {
            fallback = text.bookingSuccess;
        } else if (status === 'failed') {
            fallback = text.bookingFailed;
        }
        return ns.util.format(fallback || '', { code: (data && data.code) || '' });
    }

    function mount(root) {
        if (root.dataset.hbMounted === '1') {
            return;
        }
        root.dataset.hbMounted = '1';

        var store = ns.createStore(readSchema(root));
        var alertBox = root.querySelector('[data-hb-alert]');
        var lastSchema = store.getSchema();

        /*
         * Vùng chỉ đọc-thành-lời. Chọn hay bỏ chọn một ô chỉ đổi màu và đổi tổng tiền ở
         * chỗ khác trên trang, nên nếu không đọc ra thì người dùng trình đọc màn hình
         * bấm xong không biết đã xảy ra chuyện gì.
         */
        var live = ns.util.el('p', 'hb-grid__sr');
        live.setAttribute('role', 'status');
        live.setAttribute('aria-live', 'polite');
        root.appendChild(live);

        function announce(message) {
            live.textContent = message || '';
        }

        /** Số ô đang chọn, đọc bằng đúng chuỗi mà khối tổng tiền đang dùng. */
        function announceCount() {
            announce(ns.util.format(text.selectedCount, { count: store.getSelection().length }));
        }

        function rejectionText() {
            var reason = store.lastRejection();
            if (reason === 'adjacentOnly') {
                return text.adjacentOnly || '';
            }
            if (reason === 'edgeOnly') {
                return text.edgeOnly || '';
            }
            if (reason === 'scopeReset') {
                return text.selectionReset || '';
            }
            if (reason === 'singleSelectOnly') {
                return text.singleSelectOnly || '';
            }
            return text.cellNotSelectable || '';
        }

        function onToggle(key) {
            // toggle trả về false khi ô không đặt được — nói ra lý do, đừng im lặng.
            if (store.toggle(key)) {
                if (store.lastRejection() === 'scopeReset') {
                    announce(text.selectionReset || '');
                    return;
                }
                announceCount();
                return;
            }
            announce(rejectionText());
        }

        function onSelectMany(keys) {
            // Khác với toggle: selectMany có thể vừa trả true vừa mang lý do (dải bị cắt
            // bớt, hoặc đổi sang phòng/ngày khác) — phải đọc lý do bất kể true hay false,
            // không chỉ khi bị từ chối hoàn toàn.
            var changed = store.selectMany(keys);
            if (store.lastRejection()) {
                announce(rejectionText());
                return;
            }
            if (changed) {
                announceCount();
            }
        }

        var guest = ns.createGuestPanel({
            root: root,
            onSubmit: function (values) {
                submitBooking(values);
            }
        });

        /** Gói lựa chọn hiện tại thành payload gửi REST — không gửi price/total/discount:
         * máy chủ tự tính lại từ roomId/date/slotIds, giống hệt nguyên tắc của route
         * /quote. Gửi giá từ client là mở đường cho khách sửa giá qua devtools. */
        function selectionPayload() {
            var keys = store.getSelection();
            if (!keys.length) {
                return null;
            }
            var first = keys[0].split('|');
            return {
                roomId: Number(first[0]),
                date: first[2],
                slotIds: keys.map(function (key) {
                    return Number(key.split('|')[1]);
                })
            };
        }

        /**
         * Gửi đơn lên REST /site-bookings.
         *
         * Idempotency-Key lấy từ values.idempotencyKey — panel sinh khoá này khi mở
         * (booking-grid-guest.js), KHÔNG ghép từ nội dung đơn ở đây. Xem docblock
         * newIdempotencyKey() bên đó để biết vì sao khoá nội dung khoá chặt khách vĩnh
         * viễn sau một đơn 'failed'.
         */
        function submitBooking(values) {
            var payload = selectionPayload();
            if (!payload) {
                return;
            }
            guest.setBusy(true);
            fetch((config.restUrl || '') + 'site-bookings', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': config.nonce || '',
                    'Idempotency-Key': values.idempotencyKey || ''
                },
                body: JSON.stringify({
                    roomId: payload.roomId,
                    date: payload.date,
                    slotIds: payload.slotIds,
                    customerName: values.customerName,
                    phone: values.phone,
                    email: values.email,
                    adultQuantity: values.adultQuantity,
                    childQuantity: values.childQuantity,
                    note: values.note
                })
            }).then(function (response) {
                return response.json().then(function (json) {
                    return { status: response.status, json: json };
                });
            }).then(function (result) {
                guest.setBusy(false);

                if (result.status === 409) {
                    guest.close();
                    announce(text.bookingConflict || '');
                    store.clearSelection();
                    reload(root, store, store.getBranchId());
                    return;
                }
                if (result.status >= 400) {
                    guest.setError((result.json && result.json.message) || text.networkError || '');
                    return;
                }

                var data = (result.json && result.json.data) || {};
                var message = bookingResultText(data);

                /*
                 * Phân nhánh theo data.status — KHÔNG theo mã HTTP. Máy chủ ánh xạ cả bốn
                 * trạng thái: confirmed -> 201, pending/unknown -> 202, NHƯNG failed -> 200
                 * (đơn đã xử lý xong, không phải lỗi tầng HTTP nên không kích hoạt retry tự
                 * động của client). Vì vậy result.status >= 400 ở trên không bao giờ bắt
                 * được failed — phải đọc data.status.
                 *
                 * failed nghĩa là KiotViet đã từ chối đơn: đơn đã chốt hỏng, ô đã được trả
                 * lại cho người khác, khách không có đơn nào. Nếu gộp chung với pending/
                 * unknown thì khách sẽ đọc "đơn đang chờ xác nhận, lễ tân sẽ gọi lại" và
                 * ngồi đợi một cuộc gọi không bao giờ đến, trong khi ô đã mất — nên failed
                 * phải hiện như một THẤT BẠI ngay trong panel (dùng lại role="alert" của
                 * lỗi validate), không đóng panel êm như các trạng thái còn lại.
                 */
                if (data.status === 'failed') {
                    guest.setError(message);
                    return;
                }

                // confirmed / pending / unknown, và mọi giá trị lạ chưa từng biết tới (coi
                // như "chưa xong" — đúng mặc định an toàn 202 của status_for() phía máy
                // chủ) đều đã có đơn ghi nhận: đóng panel, đọc to bằng vùng thông báo chung
                // của bảng rồi tải lại để ô chuyển màu đã đặt.
                guest.close();
                store.clearSelection();
                announce(message);
                reload(root, store, store.getBranchId());
            }).catch(function () {
                guest.setBusy(false);
                guest.setError(text.networkError || '');
            });
        }

        var grid = components.BookingGrid(root.querySelector('[data-hb-board]'), store, onToggle, onSelectMany);
        var tabs = components.BranchTabs(root.querySelector('[data-hb-branches]'), store, function (branchId) {
            store.setBranchId(branchId);
            reload(root, store, branchId);
        });
        var legend = components.BookingLegend(root.querySelector('[data-hb-legend]'), store);
        var summary = components.BookingSummary(root.querySelector('[data-hb-summary]'), store, {
            onClear: function () {
                store.clearSelection();
            },
            onBook: function (data) {
                book(root, store, guest, data);
            }
        });
        var promotions = components.PromotionBanner(root.querySelector('[data-hb-promotions]'), store);

        function renderAll() {
            tabs.render();
            legend.render();
            grid.render();
            summary.render();
            promotions.render();
        }

        store.subscribe(function () {
            var current = store.getSchema();
            var state = store.getState();

            if (alertBox) {
                alertBox.textContent = state.error;
                alertBox.hidden = !state.error;
            }
            root.classList.toggle('is-loading', state.loading);

            if (current !== lastSchema) {
                lastSchema = current;
                renderAll();
                return;
            }
            // Chỉ đổi lựa chọn: sửa đúng các ô liên quan rồi tính lại tiền.
            tabs.render();
            grid.syncSelection();
            summary.render();
        });

        renderAll();
    }

    /**
     * Tải lại bảng cho một chi nhánh.
     *
     * Mỗi lần gọi nhận một số thứ tự. Bấm chi nhánh liên tục thì phản hồi có thể về
     * không đúng thứ tự gửi đi; không đối chiếu số thứ tự thì phản hồi cũ ghi đè phản
     * hồi mới, và người dùng thấy tab sáng ở chi nhánh này còn bảng là của chi nhánh kia.
     */
    function reload(root, store, branchId) {
        if (!config.restUrl) {
            return;
        }
        var ticket = (root.hbRequestId = (root.hbRequestId || 0) + 1);

        store.setLoading(true);
        store.setError('');

        request({
            branchId: branchId,
            from: root.dataset.from || '',
            days: root.dataset.days || '',
            // Cờ xem thử đọc từ data-attribute của CHÍNH root này, không phải từ config
            // toàn trang: config chỉ nạp một lần cho cả trang, còn một trang có thể có
            // nhiều bảng lịch (một bảng thật, một bảng xem thử). Đọc từ config sẽ khiến
            // bảng render sau cùng đè cờ xem thử lên mọi bảng khác trên cùng trang.
            preview: root.dataset.preview || '',
            previewRooms: root.dataset.previewRooms || '',
            previewSlots: root.dataset.previewSlots || '',
            previewSeed: root.dataset.previewSeed || ''
        }).then(function (schema) {
            if (ticket !== root.hbRequestId) {
                return;
            }
            store.setSchema(schema);
        }).catch(function (error) {
            if (ticket !== root.hbRequestId) {
                return;
            }
            store.setError(error && error.fromServer
                ? error.message
                : (text.networkError || ''));
        }).then(function () {
            // Chỉ request mới nhất được tắt trạng thái đang tải; nếu không, một phản hồi
            // cũ về sớm sẽ báo "xong" trong khi request thật vẫn đang chạy.
            if (ticket === root.hbRequestId) {
                store.setLoading(false);
            }
        });
    }

    /**
     * Bàn giao lựa chọn cho bước tiếp theo.
     *
     * Sự kiện DOM vẫn phát trước tiên — cancelable: true — để theme nào muốn tự làm luồng
     * riêng (trang khác, popup) vẫn chặn được bằng preventDefault(), y hệt trước đây. Nếu
     * không bị chặn, tự mở panel nhập thông tin khách ngay tại đây thay vì điều hướng sang
     * ctaUrl: trước đây nút "Đặt phòng" chỉ phát sự kiện rồi chuyển trang, nghĩa là chính
     * bảng lịch không tự đặt được phòng — panel này khép kín luồng đó.
     */
    function book(root, store, guest, data) {
        var detail = {
            branchId: store.getBranchId(),
            selection: data.lines.map(function (line) {
                return {
                    key: line.key,
                    roomId: line.cell.roomId,
                    slotId: line.cell.slotId,
                    date: line.cell.date,
                    price: line.price
                };
            }),
            totals: {
                currency: data.currency,
                subtotal: data.subtotal,
                discount: data.discountTotal,
                fees: data.feeTotal,
                total: data.total
            }
        };

        var event;
        try {
            event = new CustomEvent('hotel-booking-grid:book', {
                detail: detail,
                bubbles: true,
                cancelable: true
            });
        } catch (error) {
            event = document.createEvent('CustomEvent');
            event.initCustomEvent('hotel-booking-grid:book', true, true, detail);
        }

        if (root.dispatchEvent(event)) {
            guest.open();
        }
    }

    function boot() {
        var roots = document.querySelectorAll('[data-hb-grid]');
        Array.prototype.forEach.call(roots, mount);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})(window.HotelBookingGrid);
