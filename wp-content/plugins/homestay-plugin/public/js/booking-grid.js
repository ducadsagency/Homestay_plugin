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
     *
     * SỬA N: mã đơn KHÔNG còn được nội suy vào chuỗi này. data.message luôn có (máy chủ
     * luôn trả), nên nhánh nội suy {code} phía dưới thực chất là mã chết — mã đơn không
     * bao giờ hiện ra dù ba chuỗi cục bộ (bookingSuccess/bookingPending/bookingFailed)
     * đều viết kèm {code}. Mã đơn giờ hiện RIÊNG bằng bookingCodeLabel() ngay dưới đây,
     * độc lập với việc data.message có mặt hay không.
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

    /**
     * Nhãn "Mã đơn: ..." hiện TÁCH RIÊNG khỏi bookingResultText(), khi data.code có giá trị.
     *
     * Vì sao tách riêng thay vì nội suy vào câu: mã đơn là một MẨU DỮ LIỆU khách cần
     * đọc/chép lại cho lễ tân, không phải một mệnh đề trong lời văn. Nội suy vào giữa
     * câu (cách cũ, ba chuỗi bookingSuccess/bookingPending/bookingFailed) chết ngay khi
     * data.message có mặt — tức luôn luôn. Tách thành phần tử riêng thì mã đơn hiện
     * được bất kể data.message của máy chủ nói gì.
     *
     * Áp dụng cho MỌI trạng thái có data.code, không riêng 'failed' — 'confirmed' trước
     * đây cũng mất mã đơn vì cùng lý do.
     */
    function bookingCodeLabel(data) {
        var code = data && data.code;
        if (!code) {
            return '';
        }
        return ns.util.format(text.bookingCodeLabel || '', { code: code });
    }

    function mount(root) {
        if (root.dataset.hbMounted === '1') {
            return;
        }
        root.dataset.hbMounted = '1';

        var store = ns.createStore(readSchema(root));
        var alertBox = root.querySelector('[data-hb-alert]');
        // SỬA P: vùng kết quả đặt phòng hiện được với mắt thường — xem docblock trong
        // booking-grid.php ngay tại [data-hb-result] để biết vì sao KHÔNG dùng lại
        // alertBox (bị reload() xoá trắng) cho việc này.
        var resultBox = root.querySelector('[data-hb-result]');
        var lastSchema = store.getSchema();

        /*
         * Vùng chỉ đọc-thành-lời. Chọn hay bỏ chọn một ô chỉ đổi màu và đổi tổng tiền ở
         * chỗ khác trên trang, nên nếu không đọc ra thì người dùng trình đọc màn hình
         * bấm xong không biết đã xảy ra chuyện gì.
         *
         * SỬA P: KHÔNG còn dùng cho thông điệp kết quả đặt phòng (confirmed/pending/
         * unknown) — chuyện đó nay đi qua showBookingResult()/resultBox ở trên, phần tử
         * đó tự có role="status" nên trình đọc màn hình vẫn đọc được; đọc thêm ở đây nữa
         * sẽ khiến khách nghe hai lần. `announce()` vẫn giữ nguyên vai trò cho các việc
         * khác: số ô đang chọn, lý do một ô/dải bị từ chối.
         */
        var live = ns.util.el('p', 'hb-grid__sr');
        live.setAttribute('role', 'status');
        live.setAttribute('aria-live', 'polite');
        root.appendChild(live);

        function announce(message) {
            live.textContent = message || '';
        }

        /**
         * SỬA P: ghi thông điệp + mã đơn của kết quả đặt phòng (confirmed/pending/
         * unknown) vào resultBox — phần tử KHÔNG do store quản lý nên reload() sau khi
         * đặt phòng thành công không xoá nó, khác với alertBox.
         *
         * 'failed' KHÔNG đi qua hàm này: panel khách vẫn giữ mở và hiện lỗi + mã đơn
         * ngay trong panel như trước (guest.setError(), xem submitBooking() bên dưới) —
         * hiện thêm ở đây nữa là trùng lặp cùng một thông điệp ở hai chỗ cách xa nhau
         * trên trang trong khi khách chỉ đang nhìn vào panel.
         */
        /**
         * Tong mau theo trang thai.
         *
         * 'conflict' khong phai trang thai don cua may chu (server chi tra confirmed /
         * pending / failed / unknown) — no la ket qua HTTP 409: o vua bi nguoi khac dat
         * mat truoc khi don nay kip ghi. Dung chung o ket qua vi voi khach thi day cung
         * la "chuyen vua xay ra voi luot dat cua toi", va no can tong do rieng chu khong
         * phai mau canh bao vang nhu pending/unknown — day la viec da xong va khong the
         * cuu van, khong phai viec dang cho.
         */
        function toneFor(status) {
            if (status === 'confirmed') {
                return 'ok';
            }
            if (status === 'conflict') {
                return 'err';
            }
            return 'warn';
        }

        function showBookingResult(status, message, codeLabel) {
            if (!resultBox) {
                return;
            }
            ns.util.clear(resultBox);
            var hasContent = !!(message || codeLabel);
            // Ghi đè toàn bộ className mỗi lần gọi: đơn giản hơn toggle từng lớp, và
            // đảm bảo tông màu cũ (vd. --ok của lượt trước) không sót lại khi trạng thái
            // đổi hoặc khi dọn trắng.
            resultBox.className = 'hb-grid__result' + (hasContent ? ' hb-grid__result--' + toneFor(status) : '');
            if (message) {
                resultBox.appendChild(ns.util.el('p', 'hb-grid__result-message', message));
            }
            if (codeLabel) {
                // Đoạn riêng cho mã đơn: khách cần đọc/chép nó qua điện thoại cho lễ
                // tân, không phải một mệnh đề trong câu (xem CSS .hb-grid__result-code
                // để biết vì sao nó được làm nổi bật thay vì dùng chung đoạn văn).
                resultBox.appendChild(ns.util.el('p', 'hb-grid__result-code', codeLabel));
            }
            resultBox.hidden = !hasContent;
        }

        /** Dọn kết quả cũ khi khách bắt đầu một lựa chọn mới, tránh để lại thông tin đơn
         * cũ gây hiểu lầm là đơn vừa gửi ứng với ô vừa chọn. */
        function clearBookingResult() {
            showBookingResult('', '', '');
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
            // SỬA P: khách vừa bắt đầu thao tác chọn ô mới — kết quả đặt phòng của lượt
            // trước (nếu còn hiện trên resultBox) không còn ứng với lựa chọn hiện tại,
            // dọn đi để tránh hiểu lầm đơn vừa gửi là của ô vừa chọn.
            clearBookingResult();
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
            // SỬA P: cùng lý do như onToggle() — bắt đầu một lựa chọn mới thì dọn kết
            // quả đặt phòng cũ.
            clearBookingResult();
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
         *
         * SỬA O: khi kết cục CUỐI CÙNG là 'failed', panel được giữ MỞ (khách không mất
         * dữ liệu đã gõ) nên open() không tự chạy lại để sinh khoá mới — phải gọi
         * guest.renewIdempotencyKey() thủ công đúng ở nhánh đó. Xem chi tiết ở nhánh
         * data.status === 'failed' bên dưới.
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

                /* 409 giờ có HAI nghĩa. BOOKING_CONFLICT là "ô vừa bị người khác đặt
                 * mất" — đóng panel, xoá lựa chọn, tải lại bảng là đúng. Mọi mã 409 khác
                 * (hiện có IDEMPOTENCY_CONFLICT) thì làm vậy là SAI: ô vẫn còn trống, xoá
                 * lựa chọn của khách chẳng giải quyết gì, và câu "ô vừa bị đặt mất" là lời
                 * giải thích sai sự thật. Những mã đó đi tiếp xuống nhánh lỗi chung để
                 * khách đọc đúng thông điệp máy chủ gửi về. */
                var errorCode = (result.json && result.json.error && result.json.error.code) || '';
                if (result.status === 409 && errorCode !== 'IDEMPOTENCY_CONFLICT') {
                    /*
                     * SUA P (bo sung, Luot G): 409 truoc day chi di qua announce() —
                     * vung .hb-grid__sr bi an bang width:1px/height:1px/overflow:hidden,
                     * nen khach sang mat thay panel dong va lua chon bien mat ma khong
                     * doc duoc mot chu nao giai thich vi sao. Dung dung loai lo hong ma
                     * SUA P vua va cho ba trang thai kia, con sot lai dung nhanh nay.
                     *
                     * KHONG goi announce() nua: resultBox da co role="status" nen trinh
                     * doc man hinh van nghe duoc: giu ca hai la doc hai lan.
                     *
                     * KHONG renew Idempotency-Key: panel dong o day, nen lan bam "Dat
                     * phong" ke tiep du sao cung di qua open() va tu sinh khoa moi.
                     */
                    guest.close();
                    showBookingResult('conflict', text.bookingConflict || '', '');
                    store.clearSelection();
                    reload(root, store, store.getBranchId());
                    return;
                }
                if (result.status >= 400) {
                    /* IDEMPOTENCY_CONFLICT BẮT BUỘC phải đổi khoá, khác hẳn 400.
                     *
                     * Nó nghĩa là khoá của lượt này ĐÃ tiêu thụ cho một đơn có nội dung
                     * khác — thường là: gửi lần đầu thành công nhưng mất phản hồi mạng,
                     * khách sửa lại số điện thoại rồi bấm gửi lần nữa. Giữ nguyên khoá thì
                     * mọi lần bấm sau đều va đúng xung đột ấy và khách KẸT VĨNH VIỄN trong
                     * panel, không còn đường nào đi tiếp. Đổi khoá cho họ một lượt thử mới.
                     *
                     * 400 thì ngược lại: validate hỏng nên CHƯA bản ghi nào được tạo, khoá
                     * chưa bị tiêu thụ. Giữ nguyên khoá vừa an toàn vừa đúng ngữ nghĩa —
                     * đây không phải lượt thử mới, chỉ là sửa lại một yêu cầu chưa từng
                     * được xử lý. */
                    if (errorCode === 'IDEMPOTENCY_CONFLICT') {
                        guest.renewIdempotencyKey();
                    }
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
                    guest.setError(message, bookingCodeLabel(data));

                    /*
                     * SỬA O: lượt thử vừa rồi đã kết thúc DỨT KHOÁT ở 'failed' —
                     * KiotViet đã từ chối đơn, ô đã được trả lại cho người khác, khách
                     * không có đơn nào. Panel vẫn mở (không mất dữ liệu đã gõ), nên bấm
                     * "Đặt phòng" lần sau là một LƯỢT THỬ MỚI và phải mang khoá
                     * Idempotency-Key mới — nếu không, máy chủ tìm thấy đúng bản ghi
                     * 'failed' cũ và trả lại y nguyên nó (đúng ngữ nghĩa idempotent),
                     * khách bấm bao nhiêu lần cũng thấy lại đúng lỗi đó cho tới khi
                     * đóng rồi mở lại panel.
                     *
                     * CHỈ renew ở đây. TUYỆT ĐỐI KHÔNG renew ở nhánh 400 phía trên
                     * (chưa bản ghi nào được tạo, khoá chưa bị tiêu thụ, dùng lại an
                     * toàn), ở .catch() lỗi mạng phía dưới (không biết máy chủ đã nhận
                     * yêu cầu hay chưa — đổi khoá rồi gửi lại có thể tạo đơn thứ hai),
                     * hay ở nhánh unknown/confirmed/pending ngay dưới đây (đơn CÓ THỂ
                     * đã tồn tại ở KiotViet, cùng lý do; hơn nữa panel đóng ở nhánh đó
                     * nên open() lần sau đã tự sinh khoá mới rồi). Xem thêm docblock
                     * renewIdempotencyKey() trong booking-grid-guest.js.
                     */
                    guest.renewIdempotencyKey();
                    return;
                }

                // confirmed / pending / unknown, và mọi giá trị lạ chưa từng biết tới (coi
                // như "chưa xong" — đúng mặc định an toàn 202 của status_for() phía máy
                // chủ) đều đã có đơn ghi nhận: đóng panel, hiện kết quả + mã đơn lên
                // resultBox (SỬA P — sống sót qua reload() ngay dưới, khác alertBox) rồi
                // tải lại để ô chuyển màu đã đặt.
                //
                // KHÔNG renew Idempotency-Key ở đây (kể cả 'unknown'): đơn CÓ THỂ đã tồn
                // tại ở KiotViet, đổi khoá rồi lỡ gửi lại sẽ tạo đơn thứ hai. Với nhánh
                // này panel đã đóng nên lần bấm "Đặt phòng" kế tiếp dù sao cũng đi qua
                // open() và tự sinh khoá mới — không cần renew thủ công.
                guest.close();
                store.clearSelection();
                showBookingResult(data.status, message, bookingCodeLabel(data));
                reload(root, store, store.getBranchId());
            }).catch(function () {
                guest.setBusy(false);
                // SỬA O: KHÔNG renew Idempotency-Key ở đây — lỗi mạng/timeout nghĩa là
                // KHÔNG BIẾT máy chủ đã nhận yêu cầu hay chưa. Đổi khoá rồi để khách
                // bấm gửi lại sẽ mở một lượt thử mới trong khi lượt cũ có thể đã tạo
                // đơn thật — dùng lại khoá cũ mới là thứ cứu khách khỏi đơn trùng.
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
