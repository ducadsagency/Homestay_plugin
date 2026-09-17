(function () {
    'use strict';
    var config = window.hotelBookingDemo || {};
    var strings = config.strings || {};

    function el(tag, className, value) {
        var node = document.createElement(tag);
        if (className) { node.className = className; }
        if (value !== undefined) { node.textContent = String(value); }
        return node;
    }
    function clear(node) { while (node.firstChild) { node.removeChild(node.firstChild); } return node; }
    function money(value) { return new Intl.NumberFormat(config.locale || 'vi-VN', { style: 'currency', currency: 'VND', maximumFractionDigits: 0 }).format(Number(value) || 0); }
    function dateLabel(value) { return new Intl.DateTimeFormat(config.locale || 'vi-VN', { weekday: 'short', day: '2-digit', month: '2-digit' }).format(new Date(value + 'T00:00:00')); }
    var CALENDAR_PAGE_DAYS = 2;
    function localCalendarDay() {
        var now = new Date();
        return now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
    }
    function shiftCalendarDay(value, days) {
        var parts = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
        if (!parts) { return ''; }
        var day = new Date(Number(parts[1]), Number(parts[2]) - 1, Number(parts[3]), 12);
        day.setDate(day.getDate() + Number(days));
        return day.getFullYear() + '-' + String(day.getMonth() + 1).padStart(2, '0') + '-' + String(day.getDate()).padStart(2, '0');
    }
    var calendarPager = { days: CALENDAR_PAGE_DAYS, shift: shiftCalendarDay };
    function idempotencyKey() { return window.crypto && crypto.randomUUID ? crypto.randomUUID() : 'hb-' + Date.now() + '-' + Math.random().toString(16).slice(2); }
    function query(params) { return '?' + Object.keys(params).filter(function (key) { return params[key] !== '' && params[key] !== null; }).map(function (key) { return encodeURIComponent(key) + '=' + encodeURIComponent(params[key]); }).join('&'); }
    function request(path, options) {
        options = options || {};
        var headers = { Accept: 'application/json' };
        if (options.body) { headers['Content-Type'] = 'application/json'; }
        if (options.key) { headers['Idempotency-Key'] = options.key; }
        if (config.nonce) { headers['X-WP-Nonce'] = config.nonce; }
        return fetch(config.restUrl + path, { method: options.method || 'GET', headers: headers, credentials: 'same-origin', body: options.body ? JSON.stringify(options.body) : undefined })
            .then(function (response) { return response.json().then(function (payload) { if (!response.ok) { throw new Error((payload.error || {}).message || strings.networkError || 'Không thể tải dữ liệu.'); } return payload.data || {}; }); });
    }
    function sameSlot(left, right) { return left && right && left.checkInTime === right.checkInTime && left.checkOutTime === right.checkOutTime; }
    function slotIndex(slots, target) { return slots.findIndex(function (item) { return sameSlot(item, target); }); }
    function selectedRoom(selected, roomClassId) { return selected && selected.rooms.find(function (item) { return item.roomClassId === roomClassId; }); }
    function selectionFor(grid, room, slots) { return { branchName: grid.branch.name, rooms: [{ roomClassId: room.roomClassId, roomName: room.name, slots: slots.slice() }] }; }
    function matchingRange(room, slots) {
        var matched = slots.map(function (selected) { return room.slots.find(function (candidate) { return sameSlot(candidate, selected); }); });
        return matched.length === slots.length && matched.every(function (candidate) { return candidate && candidate.status === 'available'; }) ? matched : null;
    }
    function extendSelection(selected, grid, room, slot) {
        var own = selectedRoom(selected, room.roomClassId);
        if (!own) {
            var matching = matchingRange(room, selected.rooms[0].slots);
            if (!matching) { return selected; }
            return { branchName: selected.branchName, rooms: selected.rooms.concat([{ roomClassId: room.roomClassId, roomName: room.name, slots: matching }]) };
        }
        var clickedIndex = slotIndex(room.slots, slot);
        var firstIndex = slotIndex(room.slots, own.slots[0]);
        var lastIndex = slotIndex(room.slots, own.slots[own.slots.length - 1]);
        if (own.slots.some(function (item) { return sameSlot(item, slot); })) {
            var remaining = selected.rooms.filter(function (item) { return item.roomClassId !== room.roomClassId; });
            return remaining.length ? { branchName: selected.branchName, rooms: remaining } : null;
        }
        var direction = clickedIndex === firstIndex - 1 ? -1 : clickedIndex === lastIndex + 1 ? 1 : 0;
        if (!direction) { return selectionFor(grid, room, [slot]); }
        var expanded = [];
        for (var index = 0; index < selected.rooms.length; index++) {
            var current = selected.rooms[index];
            var currentRoom = grid.rooms.find(function (candidate) { return candidate.roomClassId === current.roomClassId; });
            var currentFirst = currentRoom && slotIndex(currentRoom.slots, current.slots[0]);
            var currentLast = currentRoom && slotIndex(currentRoom.slots, current.slots[current.slots.length - 1]);
            var candidateIndex = currentRoom && slotIndex(currentRoom.slots, slot);
            if (!currentRoom || candidateIndex !== (direction < 0 ? currentFirst - 1 : currentLast + 1) || currentRoom.slots[candidateIndex].status !== 'available') { return selected; }
            expanded.push({ roomClassId: current.roomClassId, roomName: current.roomName, slots: direction < 0 ? [currentRoom.slots[candidateIndex]].concat(current.slots) : current.slots.concat([currentRoom.slots[candidateIndex]]) });
        }
        return { branchName: selected.branchName, rooms: expanded };
    }
    function chooseSelection(selected, grid, room, slot) {
        if (!slot || slot.status !== 'available') { return selected; }
        return selected ? extendSelection(selected, grid, room, slot) : selectionFor(grid, room, [slot]);
    }
    function selectionPayload(selected, branchId) {
        var range = selected.rooms[0].slots;
        return {
            branchId: branchId,
            counterType: 1,
            checkInTime: range[0].checkInTime,
            checkOutTime: range[range.length - 1].checkOutTime,
            roomClasses: selected.rooms.map(function (room) { return { id: room.roomClassId, quantity: 1 }; }),
            addonItems: [],
            slotSelection: selected.rooms.map(function (room) { return { roomClassId: room.roomClassId, slots: room.slots.map(function (slot) { return { checkInTime: slot.checkInTime, checkOutTime: slot.checkOutTime }; }) }; })
        };
    }
    var bookingSelection = { choose: chooseSelection, payload: selectionPayload, pager: calendarPager, contains: function (selected, roomClassId, slot) { var room = selectedRoom(selected, roomClassId); return !!room && room.slots.some(function (item) { return sameSlot(item, slot); }); } };
    if (typeof module !== 'undefined' && module.exports) { module.exports = bookingSelection; }

    function Calendar(root) {
        this.root = root;
        this.app = root.querySelector('[data-hb-app]');
        this.alert = root.querySelector('[data-hb-alert]');
        this.state = { branchId: Number(root.getAttribute('data-preset-branch')) || 0, branches: [], grid: null, selected: null, quote: null, guest: false, busy: false, pageStart: localCalendarDay() };
        this.loadBranches();
    }
    Calendar.prototype.notice = function (message) {
        this.alert.hidden = !message;
        this.alert.textContent = message || '';
    };
    Calendar.prototype.loadBranches = function () {
        var self = this;
        request('branches').then(function (data) {
            self.state.branches = (data.items || []).filter(function (branch) { return branch.isActive !== false; });
            if (!self.state.branchId && self.state.branches[0]) { self.state.branchId = Number(self.state.branches[0].id); }
            self.loadGrid();
        }).catch(function (error) { self.notice(error.message); });
    };
    Calendar.prototype.loadGrid = function () {
        var self = this;
        if (!this.state.branchId || this.state.busy) { this.render(); return; }
        this.state.selected = null; this.state.quote = null; this.state.guest = false;
        this.state.busy = true; this.render();
        request('availability-grid' + query({ branchId: this.state.branchId, from: this.state.pageStart, days: calendarPager.days })).then(function (grid) {
            self.state.grid = grid; self.state.selected = null; self.state.quote = null; self.state.guest = false; self.notice('');
        }).catch(function (error) { self.state.grid = null; self.notice(error.message); }).finally(function () { self.state.busy = false; self.render(); });
    };
    Calendar.prototype.movePage = function (direction) {
        if (this.state.busy) { return; }
        var nextStart = calendarPager.shift(this.state.pageStart, Number(direction) * calendarPager.days);
        if (!nextStart || (Number(direction) < 0 && nextStart < localCalendarDay())) { return; }
        this.state.pageStart = nextStart;
        this.loadGrid();
    };
    Calendar.prototype.select = function (room, slot) {
        if (slot.status !== 'available') { return; }
        var selected = this.state.selected;
        this.state.selected = bookingSelection.choose(selected, this.state.grid, room, slot);
        if (selected && this.state.selected === selected) { this.notice('Các phòng đã chọn phải cùng dải ô trống liền kề.'); }
        this.state.quote = null; this.state.guest = false; this.render();
    };
    Calendar.prototype.payload = function () {
        return bookingSelection.payload(this.state.selected, this.state.branchId);
    };
    Calendar.prototype.openGuest = function () {
        var self = this;
        this.state.busy = true; this.render();
        request('quote', { method: 'POST', body: this.payload() }).then(function (quote) { self.state.quote = quote; self.state.guest = true; self.notice(''); }).catch(function (error) { self.notice(error.message); }).finally(function () { self.state.busy = false; self.render(); });
    };
    Calendar.prototype.createBooking = function (form) {
        var self = this, data = this.payload();
        data.customerName = form.elements.customerName.value.trim(); data.phone = form.elements.phone.value.trim(); data.email = form.elements.email.value.trim();
        if (!data.customerName || !data.phone) { this.notice(strings.nameAndPhoneRequired || 'Vui lòng nhập họ tên và số điện thoại.'); return; }
        this.state.busy = true; this.render();
        request('bookings', { method: 'POST', body: data, key: idempotencyKey() }).then(function (result) {
            self.state.guest = false; self.notice((strings.doneTitle || 'Đã nhận yêu cầu đặt phòng') + ': ' + (((result.order || {}).code) || '—'));
        }).catch(function (error) { self.notice(error.message); }).finally(function () { self.state.busy = false; self.render(); });
    };
    Calendar.prototype.render = function () {
        var self = this, app = clear(this.app);
        var chips = el('div', 'hb-calendar__branches');
        this.state.branches.forEach(function (branch) { var button = el('button', 'hb-calendar__branch' + (Number(branch.id) === self.state.branchId ? ' is-active' : ''), branch.name); button.type = 'button'; button.disabled = self.state.busy; button.addEventListener('click', function () { if (!self.state.busy && self.state.branchId !== Number(branch.id)) { self.state.branchId = Number(branch.id); self.loadGrid(); } }); chips.appendChild(button); });
        app.appendChild(chips);
        if (!this.state.grid) { app.appendChild(el('p', 'hb-calendar__empty', this.state.busy ? 'Đang tải lịch trống…' : 'Chưa có lịch khung giờ cho chi nhánh này.')); return; }
        var layout = el('div', 'hb-calendar__layout'); layout.appendChild(this.renderTable()); layout.appendChild(this.renderDetails()); app.appendChild(layout);
    };
    Calendar.prototype.renderTable = function () {
        var self = this, calendar = el('section', 'hb-calendar__calendar'), shell = el('div', 'hb-calendar__table-shell'), table = el('table', 'hb-calendar__table'), grid = this.state.grid;
        var datesForPager = []; grid.rooms.forEach(function (room) { room.slots.forEach(function (slot) { if (datesForPager.indexOf(slot.serviceDate) < 0) { datesForPager.push(slot.serviceDate); } }); }); datesForPager.sort();
        var pager = el('nav', 'hb-calendar__pager'); pager.setAttribute('aria-label', 'Điều hướng ngày đặt phòng');
        var previous = el('button', 'hb-calendar__branch hb-calendar__pager-button', '← Ngày trước'); previous.type = 'button'; previous.disabled = self.state.busy || self.state.pageStart <= localCalendarDay(); previous.addEventListener('click', function () { self.movePage(-1); }); pager.appendChild(previous);
        pager.appendChild(el('strong', 'hb-calendar__pager-range', datesForPager.length ? dateLabel(datesForPager[0]) + ' – ' + dateLabel(datesForPager[datesForPager.length - 1]) : 'Chưa có khung giờ'));
        var next = el('button', 'hb-calendar__branch hb-calendar__pager-button', 'Ngày sau →'); next.type = 'button'; next.disabled = self.state.busy; next.addEventListener('click', function () { self.movePage(1); }); pager.appendChild(next); calendar.appendChild(pager);
        var head = document.createElement('thead'), rowA = document.createElement('tr'), first = el('th', 'hb-calendar__day-head', 'Thứ ngày'); first.rowSpan = 2; rowA.appendChild(first);
        grid.rooms.forEach(function (room) { var sample = room.slots.filter(function (slot) { return slot.serviceDate === grid.from; }); var th = el('th', 'hb-calendar__room-head', room.name); th.colSpan = Math.max(1, sample.length); rowA.appendChild(th); }); head.appendChild(rowA);
        var rowB = document.createElement('tr'); grid.rooms.forEach(function (room) { room.slots.filter(function (slot) { return slot.serviceDate === grid.from; }).forEach(function (slot) { var th = el('th', 'hb-calendar__slot-head'); th.appendChild(el('span', 'hb-calendar__time', slot.displayTime)); th.appendChild(el('strong', 'hb-calendar__price', money(slot.price))); rowB.appendChild(th); }); }); head.appendChild(rowB); table.appendChild(head);
        var body = document.createElement('tbody'); var dates = []; grid.rooms.forEach(function (room) { room.slots.forEach(function (slot) { if (dates.indexOf(slot.serviceDate) < 0) { dates.push(slot.serviceDate); } }); }); dates.sort().forEach(function (date) { var row = document.createElement('tr'), day = el('th', 'hb-calendar__day' + (date === new Date().toISOString().slice(0, 10) ? ' is-today' : ''), dateLabel(date)); row.appendChild(day); grid.rooms.forEach(function (room) { room.slots.filter(function (slot) { return slot.serviceDate === date; }).forEach(function (slot) { var cell = document.createElement('td'), active = bookingSelection.contains(self.state.selected, room.roomClassId, slot); var label = slot.status === 'booked' ? 'Đã đặt' : slot.status === 'past' ? 'Đã qua giờ' : slot.status === 'unavailable' ? 'Không khả dụng' : ''; var button = el('button', 'hb-calendar__cell hb-calendar__cell--' + slot.status + (active ? ' is-selected' : ''), label); button.type = 'button'; button.disabled = self.state.busy || slot.status !== 'available'; button.setAttribute('aria-pressed', active ? 'true' : 'false'); button.setAttribute('aria-label', room.name + ', ' + date + ', ' + slot.displayTime + ', ' + (active ? 'đang chọn' : label || 'Còn trống')); button.addEventListener('click', function () { self.select(room, slot); }); cell.appendChild(button); row.appendChild(cell); }); }); body.appendChild(row); }); table.appendChild(body); shell.appendChild(table); calendar.appendChild(shell); return calendar;
    };
    Calendar.prototype.renderDetails = function () {
        var self = this, panel = el('aside', 'hb-calendar__details'), selected = this.state.selected;
        panel.appendChild(el('h3', 'hb-calendar__details-title', 'CHI TIẾT ĐẶT PHÒNG'));
        panel.appendChild(el('h4', 'hb-calendar__info-title', 'Thông Tin Đặt Phòng'));
        var range = selected && selected.rooms[0].slots, first = range && range[0], last = range && range[range.length - 1];
        [['Phòng', selected && selected.rooms.map(function (room) { return room.roomName; }).join(', ')], ['Chi nhánh', selected && selected.branchName], ['Ngày', first && (first.serviceDate === last.serviceDate ? first.serviceDate : first.serviceDate + ' – ' + last.serviceDate)], ['Khung giờ', first && (first.displayTime + (range.length > 1 ? ' → ' + last.displayTime : ''))]].forEach(function (item) { var line = el('div', 'hb-calendar__line'); line.appendChild(el('span', null, item[0])); line.appendChild(el('strong', null, item[1] || 'Chưa chọn')); panel.appendChild(line); });
        if (selected) { var quote = this.state.quote, prices = el('div', 'hb-calendar__prices'); prices.appendChild(el('div', 'hb-calendar__line', quote ? 'Tiền phòng: ' + money(quote.roomSubtotal) : 'Tiền phòng: Chờ server báo giá')); if (quote && quote.promotion) { var promo = el('div', 'hb-calendar__promo', 'Giảm ' + quote.promotion.percent + '% cho ' + quote.promotion.minimumConsecutiveSlots + ' ô liên tiếp, từ ' + quote.promotion.minimumRooms + ' phòng'); promo.appendChild(el('div', null, 'Tiết kiệm: ' + money(quote.promotionDiscount))); prices.appendChild(promo); } prices.appendChild(el('div', 'hb-calendar__total', quote ? 'Tổng thanh toán: ' + money(quote.total) : 'Nhấn xác nhận để xem báo giá')); panel.appendChild(prices); }
        if (this.state.guest) { var form = el('form', 'hb-calendar__guest'); [['customerName', 'Họ và tên', 'text'], ['phone', 'Số điện thoại', 'tel'], ['email', 'Email', 'email']].forEach(function (field) { var input = document.createElement('input'); input.name = field[0]; input.type = field[2]; input.placeholder = field[1]; input.required = field[0] !== 'email'; form.appendChild(input); }); form.addEventListener('submit', function (event) { event.preventDefault(); self.createBooking(form); }); var submit = el('button', 'hb-calendar__confirm', 'GỬI YÊU CẦU ĐẶT PHÒNG'); submit.type = 'submit'; form.appendChild(submit); panel.appendChild(form); } else { var confirm = el('button', 'hb-calendar__confirm', 'XÁC NHẬN ĐẶT PHÒNG'); confirm.type = 'button'; confirm.disabled = !selected || this.state.busy; confirm.addEventListener('click', function () { self.openGuest(); }); panel.appendChild(confirm); }
        var legend = el('div', 'hb-calendar__legend'); [['available', 'Trống'], ['selected', 'Đang chọn'], ['booked', 'Đã đặt/Đã qua giờ']].forEach(function (item) { var line = el('span', null, item[1]); line.insertBefore(el('i', 'hb-calendar__legend-pill hb-calendar__legend-pill--' + item[0]), line.firstChild); legend.appendChild(line); }); panel.appendChild(legend); return panel;
    };
    document.addEventListener('DOMContentLoaded', function () { Array.prototype.forEach.call(document.querySelectorAll('.hb-demo'), function (root) { if (!root.dataset.hbReady) { root.dataset.hbReady = '1'; new Calendar(root); } }); });
}());
