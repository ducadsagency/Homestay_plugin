/**
 * Panel nhập thông tin khách, hiện ngay dưới bảng lịch.
 *
 * Trước đây nút "Đặt phòng" chỉ phát CustomEvent rồi chuyển hướng ctaUrl, nghĩa là bảng
 * không tự đặt được phòng. Panel này khép kín luồng đó mà vẫn giữ nguyên CustomEvent để
 * theme nào muốn tự làm luồng riêng vẫn chặn được.
 */
(function (ns) {
    'use strict';

    var text = ns.text || {};

    function field(form, name, label, type, required) {
        var wrap = document.createElement('label');
        wrap.className = 'hb-grid-guest__field';

        var caption = document.createElement('span');
        caption.className = 'hb-grid-guest__label';
        caption.textContent = label;
        wrap.appendChild(caption);

        var input = document.createElement('input');
        input.type = type;
        input.name = name;
        input.className = 'hb-grid-guest__input';
        if (required) {
            input.required = true;
        }
        if (type === 'number') {
            input.min = name === 'adultQuantity' ? '1' : '0';
            input.value = name === 'adultQuantity' ? '1' : '0';
        }
        wrap.appendChild(input);
        form.appendChild(wrap);
        return input;
    }

    /**
     * Sinh Idempotency-Key ngẫu nhiên cho MỘT LƯỢT ĐẶT.
     *
     * Cố ý KHÔNG ghép khoá từ nội dung đơn (roomId/date/slotIds/phone). Khoá kiểu nội
     * dung đứng yên mãi mãi: khi KiotViet từ chối đơn, ô được trả lại nhưng bản ghi
     * booking 'failed' cùng idempotencyKey đó vẫn còn trong database. Khách bấm đặt lại
     * đúng tổ hợp (phòng, ngày, ca, số điện thoại) sẽ suy ra đúng khoá cũ, máy chủ tìm
     * thấy đúng đơn hỏng và trả lại y nguyên nó (present($existing)) thay vì cho thử một
     * lượt mới — khách vĩnh viễn không đặt lại được tổ hợp đó dù ô đang trống.
     *
     * Ngữ nghĩa đúng của idempotency: khoá định danh LƯỢT THỬ, không định danh nội dung.
     * Hàm này được gọi lại mỗi khi panel mở (open() bên dưới) nên mỗi lượt đặt có một
     * khoá mới; mọi lần bấm gửi lại trong CÙNG một lượt (mất phản hồi mạng rồi bấm lại)
     * vẫn dùng chung khoá đó nên không tạo đơn thứ hai.
     *
     * Chỉ dùng chữ, số và dấu gạch ngang: máy chủ lọc bỏ mọi ký tự ngoài
     * [A-Za-z0-9_.:-] và cắt còn 64 ký tự (xem idempotency_key() ở REST controller).
     */
    function newIdempotencyKey() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return window.crypto.randomUUID();
        }
        // Đường lui cho trình duyệt cũ không có crypto.randomUUID: vẫn đủ ngẫu nhiên cho
        // mục đích chống bấm-đúp, chỉ gồm ký tự nằm trong bộ máy chủ chấp nhận.
        return 'hb-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2);
    }

    ns.createGuestPanel = function (options) {
        var panel = document.createElement('section');
        panel.className = 'hb-grid-guest';
        panel.hidden = true;

        var title = document.createElement('h3');
        title.className = 'hb-grid-guest__title';
        title.textContent = text.guestTitle || '';
        panel.appendChild(title);

        var form = document.createElement('form');
        form.className = 'hb-grid-guest__form';
        form.noValidate = true;
        panel.appendChild(form);

        var inputs = {
            customerName: field(form, 'customerName', text.guestName || '', 'text', true),
            phone: field(form, 'phone', text.guestPhone || '', 'tel', true),
            email: field(form, 'email', text.guestEmail || '', 'email', false),
            adultQuantity: field(form, 'adultQuantity', text.guestAdults || '', 'number', true),
            childQuantity: field(form, 'childQuantity', text.guestChildren || '', 'number', false)
        };

        var noteWrap = document.createElement('label');
        noteWrap.className = 'hb-grid-guest__field hb-grid-guest__field--wide';
        var noteCaption = document.createElement('span');
        noteCaption.className = 'hb-grid-guest__label';
        noteCaption.textContent = text.guestNote || '';
        noteWrap.appendChild(noteCaption);
        var note = document.createElement('textarea');
        note.name = 'note';
        note.rows = 2;
        note.className = 'hb-grid-guest__input';
        noteWrap.appendChild(note);
        form.appendChild(noteWrap);

        // Dùng chung cho lỗi validate ("vui lòng nhập...") LẪN thông báo đơn 'failed' —
        // cả hai đều là "có chuyện gì đó sai, khách cần biết ngay", nên cùng role="alert"
        // và cùng kiểu hiển thị (xem .hb-grid-guest__error trong booking-grid.css).
        var error = document.createElement('p');
        error.className = 'hb-grid-guest__error';
        error.setAttribute('role', 'alert');
        error.hidden = true;
        panel.appendChild(error);

        var actions = document.createElement('div');
        actions.className = 'hb-grid-guest__actions';
        var submit = document.createElement('button');
        submit.type = 'submit';
        submit.className = 'hb-grid-guest__submit';
        submit.textContent = text.guestSubmit || '';
        actions.appendChild(submit);
        var cancel = document.createElement('button');
        cancel.type = 'button';
        cancel.className = 'hb-grid-guest__cancel';
        cancel.textContent = text.guestCancel || '';
        actions.appendChild(cancel);
        form.appendChild(actions);

        options.root.appendChild(panel);

        // Khoá của LƯỢT ĐẶT hiện tại. Rỗng cho tới lần open() đầu tiên; open() sinh lại
        // mỗi lần được gọi (xem newIdempotencyKey() ở trên).
        var idempotencyKey = '';

        function values() {
            return {
                customerName: inputs.customerName.value.trim(),
                phone: inputs.phone.value.trim(),
                email: inputs.email.value.trim(),
                adultQuantity: Number(inputs.adultQuantity.value) || 0,
                childQuantity: Number(inputs.childQuantity.value) || 0,
                note: note.value.trim(),
                idempotencyKey: idempotencyKey
            };
        }

        function setError(message) {
            error.textContent = message || '';
            error.hidden = !message;
        }

        function setBusy(busy) {
            submit.disabled = !!busy;
            panel.classList.toggle('is-busy', !!busy);
        }

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            var data = values();
            if (!data.customerName || !data.phone) {
                setError(text.guestRequired || '');
                return;
            }
            setError('');
            options.onSubmit(data);
        });

        cancel.addEventListener('click', function () {
            panel.hidden = true;
        });

        return {
            open: function () {
                // Mở panel = bắt đầu một lượt đặt mới -> khoá mới. Xem docblock
                // newIdempotencyKey() ở trên để biết vì sao khoá không được đứng yên.
                idempotencyKey = newIdempotencyKey();
                setError('');
                panel.hidden = false;
                inputs.customerName.focus();
            },
            close: function () {
                panel.hidden = true;
            },
            setBusy: setBusy,
            setError: setError
        };
    };
})(window.HotelBookingGrid = window.HotelBookingGrid || {});
