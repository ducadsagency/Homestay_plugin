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
                book(root, store, data);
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
     * Giao diện này cố ý KHÔNG tự tạo booking: nó phát một sự kiện DOM để luồng thanh
     * toán (trang khác, popup, hoặc mã của theme) nhận lấy. Nhờ vậy đổi luồng đặt phòng
     * không phải sửa bảng lịch.
     */
    function book(root, store, data) {
        var schema = store.getSchema();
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

        var proceed = root.dispatchEvent(event);
        if (proceed && schema.summary && schema.summary.ctaUrl) {
            window.location.href = schema.summary.ctaUrl;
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
