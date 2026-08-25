/**
 * Demo đặt phòng phía khách.
 *
 * Chỉ nói chuyện với REST API của WordPress dưới namespace hotel-booking/v1. Không biết
 * gì về KiotViet: không URL, không khoá, không tên field nội bộ. Nếu demo này chạy được
 * thì một frontend độc lập cũng chạy được với đúng bấy nhiêu thông tin.
 *
 * Viết bằng JavaScript thuần, không phụ thuộc thư viện và không cần bước build.
 */
(function () {
    'use strict';

    var config = window.hotelBookingDemo || {};
    var text = config.strings || {};

    /* ---------------------------------------------------------------- tiện ích */

    function money(value) {
        var amount = Number(value) || 0;
        try {
            return new Intl.NumberFormat(config.locale || 'vi-VN', {
                style: 'currency',
                currency: config.currency || 'VND',
                maximumFractionDigits: 0
            }).format(amount);
        } catch (error) {
            return amount.toLocaleString() + ' ' + (config.currency || '');
        }
    }

    /** Sinh Idempotency-Key. Ưu tiên randomUUID, có phương án thay thế cho trình duyệt cũ. */
    function newIdempotencyKey() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return window.crypto.randomUUID();
        }
        if (window.crypto && window.crypto.getRandomValues) {
            var bytes = new Uint8Array(16);
            window.crypto.getRandomValues(bytes);
            return Array.prototype.map.call(bytes, function (b) {
                return ('0' + b.toString(16)).slice(-2);
            }).join('');
        }
        return 'hb-' + Date.now() + '-' + Math.random().toString(16).slice(2);
    }

    /** Chuỗi datetime-local -> ISO-8601 có offset, để backend parse chặt chẽ. */
    function toIso(value) {
        if (!value) {
            return '';
        }
        var date = new Date(value);
        if (isNaN(date.getTime())) {
            return '';
        }
        var offset = -date.getTimezoneOffset();
        var sign = offset >= 0 ? '+' : '-';
        var pad = function (n) { return ('0' + Math.floor(Math.abs(n))).slice(-2); };
        return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate())
            + 'T' + pad(date.getHours()) + ':' + pad(date.getMinutes()) + ':' + pad(date.getSeconds())
            + sign + pad(offset / 60) + ':' + pad(offset % 60);
    }

    function el(tag, className, textContent) {
        var node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (textContent !== undefined && textContent !== null) {
            node.textContent = String(textContent);
        }
        return node;
    }

    /** Luôn dựng DOM bằng textContent, không nối chuỗi HTML — dữ liệu đến từ máy chủ. */
    function clear(node) {
        while (node.firstChild) {
            node.removeChild(node.firstChild);
        }
        return node;
    }

    /* ------------------------------------------------------------------- API */

    function ApiError(message, code, status, conflicts) {
        this.message = message;
        this.code = code || '';
        this.status = status || 0;
        this.conflicts = conflicts || [];
    }
    ApiError.prototype = Object.create(Error.prototype);

    function request(path, options) {
        options = options || {};
        var headers = { 'Accept': 'application/json' };
        if (config.nonce) {
            headers['X-WP-Nonce'] = config.nonce;
        }
        if (options.body) {
            headers['Content-Type'] = 'application/json';
        }
        if (options.idempotencyKey) {
            headers['Idempotency-Key'] = options.idempotencyKey;
        }

        return fetch(config.restUrl + path, {
            method: options.method || 'GET',
            headers: headers,
            credentials: 'same-origin',
            body: options.body ? JSON.stringify(options.body) : undefined
        }).then(function (response) {
            return response.json().catch(function () {
                return null;
            }).then(function (payload) {
                if (!response.ok) {
                    var error = (payload && payload.error) || {};
                    throw new ApiError(
                        error.message || (payload && payload.message) || text.networkError,
                        error.code,
                        response.status,
                        error.conflicts
                    );
                }
                return (payload && payload.data) || {};
            });
        }, function () {
            throw new ApiError(text.networkError, 'NETWORK', 0, []);
        });
    }

    function query(params) {
        var parts = [];
        Object.keys(params).forEach(function (key) {
            var value = params[key];
            if (value === undefined || value === null || value === '') {
                return;
            }
            if (Array.isArray(value)) {
                value.forEach(function (item) {
                    parts.push(encodeURIComponent(key) + '[]=' + encodeURIComponent(item));
                });
                return;
            }
            parts.push(encodeURIComponent(key) + '=' + encodeURIComponent(value));
        });
        return parts.length ? '?' + parts.join('&') : '';
    }

    /* ---------------------------------------------------------------- widget */

    function Widget(root) {
        this.root = root;
        this.alert = root.querySelector('[data-hb-alert]');
        this.summary = root.querySelector('[data-hb-summary]');
        this.panels = {};
        this.steps = {};

        var self = this;
        Array.prototype.forEach.call(root.querySelectorAll('[data-hb-panel]'), function (node) {
            self.panels[node.getAttribute('data-hb-panel')] = node;
        });
        Array.prototype.forEach.call(root.querySelectorAll('[data-step]'), function (node) {
            self.steps[node.getAttribute('data-step')] = node;
        });

        this.state = {
            branchId: Number(root.getAttribute('data-preset-branch')) || 0,
            counterType: 2,
            checkInTime: '',
            checkOutTime: '',
            rooms: [],
            selection: {},
            products: [],
            addons: {},
            quote: null,
            idempotencyKey: '',
            order: null
        };

        this.bindContextStep();
        this.loadBranches();
        this.presetDates();
    }

    Widget.prototype.busy = function (isBusy) {
        this.root.classList.toggle('is-busy', !!isBusy);
    };

    Widget.prototype.notify = function (message, tone) {
        if (!message) {
            this.alert.hidden = true;
            return;
        }
        this.alert.hidden = false;
        this.alert.className = 'hb-demo__alert' + (tone ? ' hb-demo__notice--' + tone : '');
        clear(this.alert).appendChild(document.createTextNode(message));
        this.alert.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    };

    Widget.prototype.go = function (step) {
        var order = ['context', 'rooms', 'extras', 'guest', 'done'];
        var target = order.indexOf(step);
        var self = this;
        order.forEach(function (name, index) {
            if (self.panels[name]) {
                self.panels[name].hidden = index !== target;
            }
            if (self.steps[name]) {
                self.steps[name].classList.toggle('is-current', index === target);
                self.steps[name].classList.toggle('is-done', index < target);
            }
        });
    };

    /** Gợi ý sẵn nhận phòng ngày mai, trả phòng ngày kia — bớt thao tác cho người thử. */
    Widget.prototype.presetDates = function () {
        var checkIn = this.root.querySelector('[data-hb-checkin]');
        var checkOut = this.root.querySelector('[data-hb-checkout]');
        var format = function (date, hour) {
            date.setHours(hour, 0, 0, 0);
            var pad = function (n) { return ('0' + n).slice(-2); };
            return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate())
                + 'T' + pad(date.getHours()) + ':' + pad(date.getMinutes());
        };
        var tomorrow = new Date(Date.now() + 86400000);
        var dayAfter = new Date(Date.now() + 2 * 86400000);
        if (checkIn && !checkIn.value) {
            checkIn.value = format(tomorrow, 14);
        }
        if (checkOut && !checkOut.value) {
            checkOut.value = format(dayAfter, 12);
        }
    };

    Widget.prototype.loadBranches = function () {
        var select = this.root.querySelector('[data-hb-branch]');
        var self = this;
        if (!select) {
            return;
        }
        request('branches').then(function (data) {
            var items = (data.items || []).filter(function (item) {
                return item.isActive !== false;
            });
            clear(select);
            if (!items.length) {
                select.appendChild(el('option', null, text.noBranches));
                select.disabled = true;
                return;
            }
            items.forEach(function (item) {
                var option = el('option', null, item.name || ('#' + item.id));
                option.value = item.id;
                if (self.state.branchId && Number(item.id) === self.state.branchId) {
                    option.selected = true;
                }
                select.appendChild(option);
            });
            self.state.branchId = Number(select.value) || 0;
        }).catch(function (error) {
            clear(select).appendChild(el('option', null, text.noBranches));
            select.disabled = true;
            self.notify(error.message, 'warning');
        });
    };

    Widget.prototype.bindContextStep = function () {
        var self = this;
        var button = this.root.querySelector('[data-hb-search]');
        if (button) {
            button.addEventListener('click', function () {
                self.searchRooms();
            });
        }
    };

    /** Đọc bước 1 vào state, trả về thông báo lỗi nếu dữ liệu chưa hợp lệ. */
    Widget.prototype.readContext = function () {
        var root = this.root;
        var branch = root.querySelector('[data-hb-branch]');
        var counter = root.querySelector('[data-hb-counter]');
        var checkIn = root.querySelector('[data-hb-checkin]');
        var checkOut = root.querySelector('[data-hb-checkout]');

        this.state.branchId = Number(branch && branch.value) || 0;
        this.state.counterType = Number(counter && counter.value) || 2;
        this.state.checkInTime = toIso(checkIn && checkIn.value);
        this.state.checkOutTime = toIso(checkOut && checkOut.value);

        if (!this.state.branchId) {
            return text.noBranches;
        }
        if (!this.state.checkInTime || !this.state.checkOutTime) {
            return text.checkOutAfterCheckIn;
        }
        if (new Date(this.state.checkOutTime) <= new Date(this.state.checkInTime)) {
            return text.checkOutAfterCheckIn;
        }
        return '';
    };

    Widget.prototype.searchRooms = function () {
        var problem = this.readContext();
        if (problem) {
            this.notify(problem, 'warning');
            return;
        }
        var self = this;
        this.notify('');
        this.busy(true);

        request('availability' + query({
            branchId: this.state.branchId,
            counterType: this.state.counterType,
            checkInTime: this.state.checkInTime,
            checkOutTime: this.state.checkOutTime
        })).then(function (data) {
            self.state.rooms = data.items || [];
            self.state.selection = {};
            self.renderRooms();
            self.go('rooms');
        }).catch(function (error) {
            self.notify(error.message, 'warning');
        }).finally(function () {
            self.busy(false);
        });
    };

    Widget.prototype.renderRooms = function () {
        var panel = this.panels.rooms;
        var self = this;
        clear(panel);

        panel.appendChild(el('h3', 'hb-demo__subtitle', text.chooseRooms));

        if (!this.state.rooms.length) {
            panel.appendChild(el('p', 'hb-demo__notice hb-demo__notice--info', text.noRooms));
            panel.appendChild(this.backButton('context'));
            return;
        }

        var list = el('ul', 'hb-demo__rooms');
        this.state.rooms.forEach(function (room) {
            list.appendChild(self.roomCard(room));
        });
        panel.appendChild(list);

        var actions = el('p', 'hb-demo__actions');
        actions.appendChild(this.backButton('context', true));

        var next = el('button', 'hb-demo__button', text.continueLabel || 'Tiếp tục');
        next.type = 'button';
        next.addEventListener('click', function () {
            self.goToExtras();
        });
        actions.appendChild(next);
        panel.appendChild(actions);
    };

    Widget.prototype.roomCard = function (room) {
        var self = this;
        var sellable = room.status === 'available';
        var card = el('li', 'hb-room' + (sellable ? '' : ' hb-room--unavailable'));

        if (room.images && room.images.length) {
            var media = el('div', 'hb-room__media');
            var img = document.createElement('img');
            img.src = room.images[0];
            img.alt = room.name || '';
            img.loading = 'lazy';
            media.appendChild(img);
            card.appendChild(media);
        }

        var body = el('div', 'hb-room__body');
        body.appendChild(el('h4', 'hb-room__name', room.name || ('#' + room.roomClassId)));

        var badgeLabel = text[room.status] || room.status;
        body.appendChild(el('span', 'hb-badge hb-badge--' + room.status, badgeLabel));
        body.appendChild(el('div', 'hb-room__price', money(room.price)));

        if (room.promotion && room.promotion.label) {
            body.appendChild(el('div', 'hb-room__meta', room.promotion.label));
        }

        if (sellable) {
            body.appendChild(el('div', 'hb-room__meta',
                (text.remaining || 'Còn') + ' ' + room.availableQuantity));

            var qty = el('div', 'hb-room__qty');
            var label = el('label', null, text.quantity || 'Số lượng');
            var input = document.createElement('input');
            input.type = 'number';
            input.min = '0';
            input.max = String(room.availableQuantity);
            input.step = '1';
            input.value = '0';
            input.id = 'hb-qty-' + room.roomClassId + '-' + Math.random().toString(16).slice(2, 8);
            label.setAttribute('for', input.id);
            input.addEventListener('change', function () {
                var value = Math.max(0, Math.min(Number(input.value) || 0, room.availableQuantity));
                input.value = String(value);
                if (value > 0) {
                    self.state.selection[room.roomClassId] = value;
                } else {
                    delete self.state.selection[room.roomClassId];
                }
            });
            qty.appendChild(label);
            qty.appendChild(input);
            body.appendChild(qty);
        }

        card.appendChild(body);
        return card;
    };

    Widget.prototype.backButton = function (step, ghost) {
        var self = this;
        var button = el('button', 'hb-demo__button hb-demo__button--ghost', text.back || 'Quay lại');
        button.type = 'button';
        button.addEventListener('click', function () {
            self.notify('');
            self.go(step);
        });
        if (!ghost) {
            var wrapper = el('p', 'hb-demo__actions');
            wrapper.appendChild(button);
            return wrapper;
        }
        return button;
    };

    /* --------------------------------------------------- bước món mua thêm */

    Widget.prototype.goToExtras = function () {
        if (!Object.keys(this.state.selection).length) {
            this.notify(text.selectRoom, 'warning');
            return;
        }
        var self = this;
        this.notify('');
        this.busy(true);

        request('products' + query({
            branchId: this.state.branchId,
            productTypes: [2, 3]
        })).then(function (data) {
            self.state.products = (data.items || []).filter(function (item) {
                return item.available;
            });
        }).catch(function () {
            // Không lấy được danh sách món thì vẫn cho đi tiếp: đây là bước tuỳ chọn.
            self.state.products = [];
        }).finally(function () {
            self.busy(false);
            self.renderExtras();
            self.go('extras');
        });
    };

    Widget.prototype.renderExtras = function () {
        var panel = this.panels.extras;
        var self = this;
        clear(panel);

        panel.appendChild(el('h3', 'hb-demo__subtitle', text.chooseExtras));

        if (!this.state.products.length) {
            panel.appendChild(el('p', 'hb-demo__notice hb-demo__notice--info', text.noProducts));
        } else {
            panel.appendChild(el('p', 'hb-demo__pending', text.addonPending));

            var list = el('ul', 'hb-demo__rooms');
            this.state.products.forEach(function (product) {
                list.appendChild(self.productCard(product));
            });
            panel.appendChild(list);
        }

        var actions = el('p', 'hb-demo__actions');
        actions.appendChild(this.backButton('rooms', true));

        var next = el('button', 'hb-demo__button', text.continueLabel);
        next.type = 'button';
        next.addEventListener('click', function () {
            self.requestQuote();
        });
        actions.appendChild(next);
        panel.appendChild(actions);
    };

    Widget.prototype.productCard = function (product) {
        var self = this;
        var card = el('li', 'hb-room');
        var body = el('div', 'hb-room__body');

        body.appendChild(el('h4', 'hb-room__name', product.name || ('#' + product.productId)));
        body.appendChild(el('div', 'hb-room__price', money(product.price)));
        if (product.unit) {
            body.appendChild(el('div', 'hb-room__meta', product.unit));
        }

        var qty = el('div', 'hb-room__qty');
        var input = document.createElement('input');
        input.type = 'number';
        input.min = '0';
        input.step = '1';
        input.value = '0';
        input.id = 'hb-addon-' + product.productId + '-' + Math.random().toString(16).slice(2, 8);

        var label = el('label', null, text.quantity);
        label.setAttribute('for', input.id);

        input.addEventListener('change', function () {
            var value = Math.max(0, Number(input.value) || 0);
            input.value = String(value);
            if (value > 0) {
                self.state.addons[product.productId] = value;
            } else {
                delete self.state.addons[product.productId];
            }
        });

        qty.appendChild(label);
        qty.appendChild(input);
        body.appendChild(qty);
        card.appendChild(body);
        return card;
    };

    /* -------------------------------------------------------- báo giá + tóm tắt */

    Widget.prototype.selectionPayload = function () {
        var self = this;
        return {
            branchId: this.state.branchId,
            counterType: this.state.counterType,
            checkInTime: this.state.checkInTime,
            checkOutTime: this.state.checkOutTime,
            roomClasses: Object.keys(this.state.selection).map(function (id) {
                return { id: Number(id), quantity: self.state.selection[id] };
            }),
            addonItems: Object.keys(this.state.addons).map(function (id) {
                return { productId: Number(id), quantity: self.state.addons[id] };
            })
        };
    };

    Widget.prototype.requestQuote = function () {
        var self = this;
        this.notify('');
        this.busy(true);

        request('quote', { method: 'POST', body: this.selectionPayload() })
            .then(function (quote) {
                self.state.quote = quote;
                self.renderSummary(quote);
                self.renderGuest();
                self.go('guest');
            })
            .catch(function (error) {
                self.handleConflict(error, text.quoteFailed);
            })
            .finally(function () {
                self.busy(false);
            });
    };

    /**
     * Giá và tình trạng phòng do máy chủ quyết định, nên khi máy chủ báo xung đột thì
     * phải tải lại danh sách phòng chứ không được giữ lựa chọn cũ rồi thử lại.
     */
    Widget.prototype.handleConflict = function (error, fallbackMessage) {
        if (error.code === 'BOOKING_CONFLICT') {
            this.notify(error.message || text.roomsChanged, 'warning');
            this.searchRooms();
            return;
        }
        this.notify(error.message || fallbackMessage, 'warning');
    };

    Widget.prototype.renderSummary = function (quote) {
        var box = this.summary;
        clear(box);
        box.hidden = false;

        box.appendChild(el('h3', 'hb-demo__subtitle', text.summary || 'Tạm tính'));

        var list = el('ul', 'hb-demo__lines');
        (quote.lines || []).forEach(function (line) {
            var item = document.createElement('li');
            var name = (line.name || '') + ' × ' + line.quantity;
            item.appendChild(el('span', null, name));
            item.appendChild(el('strong', null, money(line.lineTotal)));
            list.appendChild(item);
        });
        box.appendChild(list);

        if (Number(quote.promotionDiscount) > 0) {
            var promo = el('div', 'hb-demo__total');
            promo.appendChild(el('span', null, text.discount || 'Giảm giá'));
            promo.appendChild(el('span', null, '-' + money(quote.promotionDiscount)));
            box.appendChild(promo);
        }

        var total = el('div', 'hb-demo__total');
        total.appendChild(el('span', null, text.total || 'Tổng cộng'));
        total.appendChild(el('span', null, money(quote.total)));
        box.appendChild(total);

        if (Number(quote.addonSubtotal) > 0) {
            box.appendChild(el('p', 'hb-demo__pending', text.addonPending));
        }
    };

    /* -------------------------------------------------- bước thông tin khách */

    Widget.prototype.renderGuest = function () {
        var panel = this.panels.guest;
        var self = this;
        clear(panel);

        panel.appendChild(el('h3', 'hb-demo__subtitle', text.guestTitle || 'Thông tin liên hệ'));

        var grid = el('div', 'hb-demo__grid');
        var fields = [
            { key: 'customerName', label: text.customerName || 'Họ tên', type: 'text', required: true },
            { key: 'phone', label: text.phone || 'Số điện thoại', type: 'tel', required: true },
            { key: 'email', label: text.email || 'Email', type: 'email', required: false },
            { key: 'adultQuantity', label: text.adults || 'Người lớn', type: 'number', required: false },
            { key: 'childQuantity', label: text.children || 'Trẻ em', type: 'number', required: false }
        ];

        this.guestInputs = {};
        fields.forEach(function (field) {
            var wrapper = el('p', 'hb-demo__field');
            var input = document.createElement('input');
            input.type = field.type;
            input.id = 'hb-' + field.key + '-' + Math.random().toString(16).slice(2, 8);
            if (field.type === 'number') {
                input.min = '0';
                input.value = field.key === 'adultQuantity' ? '1' : '0';
            }
            if (field.required) {
                input.required = true;
            }
            var label = el('label', null, field.label + (field.required ? ' *' : ''));
            label.setAttribute('for', input.id);
            wrapper.appendChild(label);
            wrapper.appendChild(input);
            grid.appendChild(wrapper);
            self.guestInputs[field.key] = input;
        });
        panel.appendChild(grid);

        var noteWrapper = el('p', 'hb-demo__field');
        var note = document.createElement('textarea');
        note.rows = 3;
        note.id = 'hb-note-' + Math.random().toString(16).slice(2, 8);
        var noteLabel = el('label', null, text.note || 'Ghi chú');
        noteLabel.setAttribute('for', note.id);
        noteWrapper.appendChild(noteLabel);
        noteWrapper.appendChild(note);
        panel.appendChild(noteWrapper);
        this.guestInputs.note = note;

        var actions = el('p', 'hb-demo__actions');
        actions.appendChild(this.backButton('extras', true));

        var submit = el('button', 'hb-demo__button', text.confirm || 'Xác nhận đặt phòng');
        submit.type = 'button';
        submit.addEventListener('click', function () {
            self.submitBooking(submit);
        });
        actions.appendChild(submit);
        panel.appendChild(actions);
    };

    /* ------------------------------------------------------------ tạo booking */

    Widget.prototype.submitBooking = function (button) {
        var self = this;
        var inputs = this.guestInputs || {};
        var name = (inputs.customerName && inputs.customerName.value || '').trim();
        var phone = (inputs.phone && inputs.phone.value || '').trim();

        if (!name || !phone) {
            this.notify(text.nameAndPhoneRequired || 'Vui lòng nhập họ tên và số điện thoại.', 'warning');
            return;
        }

        var payload = this.selectionPayload();
        payload.customerName = name;
        payload.phone = phone;
        payload.email = (inputs.email && inputs.email.value || '').trim();
        payload.adultQuantity = Number(inputs.adultQuantity && inputs.adultQuantity.value) || 0;
        payload.childQuantity = Number(inputs.childQuantity && inputs.childQuantity.value) || 0;
        payload.note = (inputs.note && inputs.note.value || '').trim();

        // Giữ nguyên key giữa các lần thử lại. Đây là điểm mấu chốt chống đặt trùng:
        // sinh key mới khi bấm lại sẽ tạo ra hai đặt phòng.
        if (!this.state.idempotencyKey) {
            this.state.idempotencyKey = newIdempotencyKey();
        }

        this.notify('');
        this.busy(true);
        button.disabled = true;

        request('bookings', {
            method: 'POST',
            body: payload,
            idempotencyKey: this.state.idempotencyKey
        }).then(function (result) {
            self.state.order = result;
            self.renderDone(result);
            self.go('done');
        }).catch(function (error) {
            self.handleBookingError(error);
        }).finally(function () {
            self.busy(false);
            button.disabled = false;
        });
    };

    Widget.prototype.handleBookingError = function (error) {
        // Máy chủ chưa biết đặt phòng đã được tạo hay chưa. Gửi lại ĐÚNG key cũ là cách
        // an toàn duy nhất: nếu đã tạo, máy chủ trả lại kết quả cũ thay vì tạo thêm.
        if (error.code === 'IDEMPOTENCY_UNRESOLVED' || error.code === 'KIOTVIET_UNAVAILABLE') {
            this.notify(text.retrySameKey, 'warning');
            return;
        }
        if (error.code === 'IDEMPOTENCY_IN_PROGRESS') {
            this.notify(text.retrySameKey, 'warning');
            return;
        }
        if (error.code === 'BOOKING_CONFLICT') {
            // Lựa chọn cũ không còn hợp lệ nên key cũ cũng hết ý nghĩa.
            this.state.idempotencyKey = '';
            this.handleConflict(error, text.bookingFailed);
            return;
        }
        if (error.code === 'VALIDATION_ERROR') {
            this.state.idempotencyKey = '';
        }
        this.notify(error.message || text.bookingFailed, 'warning');
    };

    /* ---------------------------------------------------------- trang xác nhận */

    Widget.prototype.renderDone = function (result) {
        var panel = this.panels.done;
        clear(panel);

        var order = result.order || {};
        var pricing = result.pricing || {};

        panel.appendChild(el('h3', 'hb-demo__subtitle', text.doneTitle || 'Đã nhận yêu cầu đặt phòng'));

        var box = el('div', 'hb-demo__summary');
        var rows = [
            [text.bookingCode || 'Mã đặt phòng', order.code || '—'],
            [text.total || 'Tổng cộng', money(pricing.total)],
            [text.paid || 'Đã thanh toán', money(pricing.totalPayment)]
        ];
        var list = el('ul', 'hb-demo__lines');
        rows.forEach(function (row) {
            var item = document.createElement('li');
            item.appendChild(el('span', null, row[0]));
            item.appendChild(el('strong', null, row[1]));
            list.appendChild(item);
        });
        box.appendChild(list);
        panel.appendChild(box);

        // document.md §11 cấm nói addon đã nằm trong đặt phòng KiotViet khi chưa có
        // contract. Chỉ hiện cảnh báo khi khách thực sự có chọn món thêm.
        if (result.addonSyncState && result.addonSyncState !== 'synced'
            && Object.keys(this.state.addons).length) {
            panel.appendChild(el('p', 'hb-demo__pending', text.addonPending));
        }

        var again = el('button', 'hb-demo__button hb-demo__button--ghost', text.bookAgain || 'Đặt phòng khác');
        again.type = 'button';
        var self = this;
        again.addEventListener('click', function () {
            self.reset();
        });
        var actions = el('p', 'hb-demo__actions');
        actions.appendChild(again);
        panel.appendChild(actions);
    };

    Widget.prototype.reset = function () {
        this.state.selection = {};
        this.state.addons = {};
        this.state.quote = null;
        this.state.order = null;
        // Key mới cho một đặt phòng mới — đây là lần duy nhất được phép đổi key.
        this.state.idempotencyKey = '';
        this.summary.hidden = true;
        clear(this.summary);
        this.notify('');
        this.go('context');
    };

    /* ------------------------------------------------------------ khởi động */

    function boot() {
        if (!config.restUrl || typeof window.fetch !== 'function') {
            return;
        }
        Array.prototype.forEach.call(document.querySelectorAll('.hb-demo'), function (root) {
            if (root.getAttribute('data-hb-ready') === '1') {
                return;
            }
            root.setAttribute('data-hb-ready', '1');
            new Widget(root);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
}());
