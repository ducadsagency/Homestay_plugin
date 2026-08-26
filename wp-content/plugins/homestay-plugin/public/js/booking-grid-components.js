/**
 * Các component của bảng lịch đặt phòng.
 *
 * Mỗi component nhận (container, store, handlers) và tự vẽ lại phần của mình. Không
 * component nào biết nội dung dữ liệu: chúng chỉ đọc schema trong store.
 *
 * Danh sách: BranchTabs, BookingLegend, BookingGrid (gồm RoomGroup, TimeSlot,
 * BookingCell), BookingSummary, PromotionBanner.
 */
(function (ns) {
    'use strict';

    var util = ns.util;
    var text = ns.text;

    ns.components = ns.components || {};

    /* ------------------------------------------------------------------ icon */

    /** Đường vẽ của icon. Thêm icon mới ở đây, dữ liệu chỉ cần gửi tên. */
    ns.icons = {
        check: ['M20 6 9 17l-5-5'],
        lock: ['M7 11V8a5 5 0 0 1 10 0v3', 'M5 11h14v9H5z'],
        ban: ['M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z', 'M6 6l12 12'],
        moon: ['M20 14.5A8.5 8.5 0 0 1 9.5 4a8.5 8.5 0 1 0 10.5 10.5z'],
        spark: ['M12 3l2.2 5.3L20 10l-5.8 1.7L12 17l-2.2-5.3L4 10l5.8-1.7z'],
        clock: ['M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z', 'M12 7v5l3 2'],
        info: ['M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z', 'M12 11v5', 'M12 8h.01']
    };

    function icon(name) {
        var paths = ns.icons[name];
        if (!paths) {
            return null;
        }
        var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('class', 'hb-icon');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('focusable', 'false');
        paths.forEach(function (definition) {
            var path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            path.setAttribute('d', definition);
            svg.appendChild(path);
        });
        return svg;
    }

    ns.icon = icon;

    /* ------------------------------------------------------------ BranchTabs */

    /** Thanh chuyển chi nhánh. Số lượng chi nhánh do dữ liệu quyết định. */
    ns.components.BranchTabs = function (container, store, onSelect) {
        function render() {
            var schema = store.getSchema();
            util.clear(container);

            if (!schema.branches.length) {
                container.hidden = true;
                return;
            }
            container.hidden = false;
            container.setAttribute('role', 'tablist');
            if (text.branchesLabel) {
                container.setAttribute('aria-label', text.branchesLabel);
            }

            schema.branches.forEach(function (branch) {
                var active = String(branch.id) === String(schema.activeBranchId);
                var tab = util.el('button', 'hb-branch');
                tab.type = 'button';
                tab.setAttribute('role', 'tab');
                tab.setAttribute('aria-selected', active ? 'true' : 'false');
                tab.dataset.branch = branch.id;
                if (branch.disabled) {
                    tab.disabled = true;
                }

                tab.appendChild(util.el('span', 'hb-branch__name', branch.name || branch.id));
                if (branch.subtitle) {
                    tab.appendChild(util.el('span', 'hb-branch__subtitle', branch.subtitle));
                }
                if (branch.badge) {
                    tab.appendChild(util.el('span', 'hb-branch__badge', branch.badge));
                }

                tab.addEventListener('click', function () {
                    if (branch.disabled || active) {
                        return;
                    }
                    onSelect(String(branch.id));
                });

                container.appendChild(tab);
            });
        }

        return { render: render };
    };

    /* --------------------------------------------------------- BookingLegend */

    /** Chú thích trạng thái. Sinh từ cấu hình trạng thái, không viết cứng ô nào. */
    ns.components.BookingLegend = function (container, store) {
        function render() {
            var schema = store.getSchema();
            util.clear(container);

            if (!schema.statuses.length) {
                container.hidden = true;
                return;
            }
            container.hidden = false;

            if (text.legendTitle) {
                container.appendChild(util.el('p', 'hb-legend__title', text.legendTitle));
            }

            var order = schema.legend.length ? schema.legend : schema.statuses.map(function (status) {
                return status.key;
            });

            order.forEach(function (key) {
                var status = store.status(key);
                var item = util.el('span', 'hb-legend__item hb-legend__item--' + key);

                var swatch = util.el('span', 'hb-legend__swatch');
                util.applyColors(swatch, status.colors);
                // Viền nhấn bám vào việc trạng thái CÓ khai báo màu accent hay không,
                // chứ không bám vào tên khoá: backend đổi 'promotion' thành tên khác thì
                // chú thích vẫn hiển thị đúng.
                if (status.colors && status.colors.accent) {
                    swatch.dataset.accent = 'true';
                }
                var mark = icon(status.icon);
                if (mark) {
                    swatch.appendChild(mark);
                }
                item.appendChild(swatch);
                item.appendChild(util.el('span', 'hb-legend__label', status.label || key));
                if (status.description) {
                    item.title = status.description;
                }
                container.appendChild(item);
            });
        }

        return { render: render };
    };

    /* ------------------------------------------------------------ BookingCell */

    /**
     * Cập nhật phần phụ thuộc lựa chọn của một ô. Tách riêng để khi khách bấm chọn thì
     * chỉ sửa đúng một ô, không dựng lại cả bảng.
     */
    function decorateCell(node, store, cell) {
        var selected = store.isSelected(cell.key);
        var base = store.status(cell.status);
        var status = selected ? store.status('selected') : base;

        node.classList.toggle('is-selected', selected);
        // aria-pressed chỉ có nghĩa với ô bật/tắt được. Gắn nó lên ô đã đặt sẽ khiến
        // trình đọc màn hình mời người dùng bấm một thứ không bấm được.
        if (store.isSelectable(cell)) {
            node.setAttribute('aria-pressed', selected ? 'true' : 'false');
        } else {
            node.removeAttribute('aria-pressed');
        }
        util.applyColors(node, (status.colors && Object.keys(status.colors).length) ? status.colors : base.colors);

        // Icon đi theo trạng thái đang hiển thị, nên ô vừa chọn đổi sang icon của
        // trạng thái `selected` và trả về icon gốc khi bỏ chọn.
        var holder = node.querySelector('.hb-cell__icon');
        if (holder) {
            var mark = icon(status.icon || base.icon);
            util.clear(holder);
            if (mark) {
                holder.appendChild(mark);
            }
        }

        var label = util.format(text.cellLabel, {
            room: cell.roomLabel || '',
            slot: cell.slotLabel || '',
            day: cell.dayLabel || ''
        });
        var state = selected ? (text.cellSelected || '') : (base.label || '');
        node.setAttribute('aria-label', (label + ' — ' + state).trim());
    }

    /** Một ô đặt phòng. Toàn bộ màu đến từ cấu hình trạng thái. */
    function BookingCell(store, cell, context) {
        var status = store.status(cell.status);
        var schema = store.getSchema();
        var node = util.el('button', 'hb-cell');

        node.type = 'button';
        node.dataset.key = cell.key;
        node.dataset.status = cell.status;
        node.dataset.row = context.row;
        node.dataset.col = context.col;
        if (context.groupEnd) {
            node.classList.add('hb-cell--group-end');
        }
        if (cell.promotionId) {
            node.classList.add('is-promo');
        }
        // aria-disabled thay cho disabled: ô "đã đặt" mang thông tin quan trọng nhất của
        // bảng, mà thuộc tính disabled lại đẩy nó ra khỏi tab order nên người dùng bàn
        // phím và trình đọc màn hình không bao giờ biết ca đó đã kín. Việc chặn chọn đã
        // do store lo (isSelectable), không cần trình duyệt chặn hộ.
        if (!status.selectable) {
            node.setAttribute('aria-disabled', 'true');
        }

        // Chỗ chứa icon luôn tồn tại để decorateCell đổi icon mà không phải dựng lại ô.
        node.appendChild(util.el('span', 'hb-cell__icon'));

        if (cell.label) {
            node.appendChild(util.el('span', 'hb-cell__label', cell.label));
        }
        if (schema.display.showCellPrice !== false && cell.price > 0 && status.selectable) {
            node.appendChild(util.el('span', 'hb-cell__price', util.money(cell.price, schema.currency)));
        }
        if (cell.note) {
            node.title = cell.note;
        }

        decorateCell(node, store, cell);
        return node;
    }

    ns.components.BookingCell = BookingCell;

    /* -------------------------------------------------------- TimeSlot / Room */

    /** Tiêu đề một khung giờ. */
    function TimeSlot(schema, slot, groupEnd) {
        var node = util.el('div', 'hb-slot' + (groupEnd ? ' hb-slot--group-end' : ''));

        var time = util.el('span', 'hb-slot__time');
        if (slot.overnight) {
            var mark = icon(slot.icon || 'moon');
            if (mark) {
                time.appendChild(mark);
            }
            node.title = text.overnight || '';
        }
        var range = slot.label || [slot.start, slot.end].filter(Boolean).join(' – ');
        time.appendChild(util.el('span', null, range));
        node.appendChild(time);

        if (slot.duration) {
            node.appendChild(util.el('span', 'hb-slot__meta', slot.duration));
        }
        if (schema.display.showSlotPrice !== false && slot.price) {
            node.appendChild(util.el('span', 'hb-slot__price', util.money(slot.price, schema.currency)));
        }
        return node;
    }

    ns.components.TimeSlot = TimeSlot;

    /** Tiêu đề một phòng, trải ngang toàn bộ khung giờ của phòng đó. */
    function RoomGroup(room, span) {
        var node = util.el('div', 'hb-room');
        node.style.gridColumn = 'span ' + span;
        if (room.colors && room.colors.accent) {
            node.style.setProperty('--hb-room-bg', room.colors.accent);
        }
        if (room.colors && room.colors.text) {
            node.style.setProperty('--hb-room-text', room.colors.text);
        }
        node.appendChild(util.el('span', 'hb-room__name', room.name || room.id));
        if (room.subtitle) {
            node.appendChild(util.el('span', 'hb-room__subtitle', room.subtitle));
        }
        return node;
    }

    ns.components.RoomGroup = RoomGroup;

    /* ----------------------------------------------------------- BookingGrid */

    /**
     * Bảng lịch: cột trái là ngày, phần còn lại là các nhóm phòng.
     *
     * Dùng CSS Grid một tầng với hàng bọc `display: contents`, nhờ vậy vừa sticky được
     * cột ngày và hai hàng tiêu đề, vừa giữ được cấu trúc hàng trong DOM.
     */
    ns.components.BookingGrid = function (container, store, onToggle, onRange) {
        var cellNodes = {};
        // Khoá của từng hàng theo đúng thứ tự cột, để chọn dải Shift+click.
        var rowKeys = [];
        var anchorKey = '';
        var table = null;

        function render() {
            var schema = store.getSchema();
            cellNodes = {};
            rowKeys = [];
            anchorKey = '';
            util.clear(container);

            var rooms = schema.rooms.filter(function (room) {
                return (room.slots || []).length > 0;
            });

            // Rỗng cả chi nhánh lẫn phòng nghĩa là chưa cắm nguồn dữ liệu nào; câu
            // "chi nhánh này chưa có phòng" sẽ đẩy người vận hành đi tìm nhầm chỗ.
            //
            // Chỉ rỗng chi nhánh thì KHÔNG chặn: một cơ sở duy nhất không cần tab chi
            // nhánh vẫn phải xem được bảng, và BranchTabs tự ẩn khi không có gì để hiện.
            if (!schema.branches.length && !rooms.length) {
                container.appendChild(util.el('p', 'hb-grid__placeholder', text.noBranches || ''));
                return;
            }
            if (!schema.days.length) {
                container.appendChild(util.el('p', 'hb-grid__placeholder', text.noDays || ''));
                return;
            }
            if (!rooms.length) {
                container.appendChild(util.el('p', 'hb-grid__placeholder', text.noRooms || ''));
                return;
            }

            var columns = rooms.reduce(function (sum, room) {
                return sum + room.slots.length;
            }, 0);

            var board = util.el('div', 'hb-board');
            table = util.el('div', 'hb-board__table');
            table.style.setProperty('--hb-columns', String(columns));
            if (text.gridLabel) {
                board.setAttribute('aria-label', text.gridLabel);
                board.setAttribute('role', 'group');
            }

            table.appendChild(roomHeaderRow(rooms));
            table.appendChild(slotHeaderRow(schema, rooms));
            schema.days.forEach(function (day, rowIndex) {
                table.appendChild(dayRow(rooms, day, rowIndex));
            });

            table.addEventListener('keydown', onKeydown);
            board.appendChild(table);
            container.appendChild(board);
            applySize(schema.display);
        }

        function applySize(display) {
            var root = container.closest ? container.closest('.hb-grid') : null;
            if (!root || !display) {
                return;
            }
            // Chỉ đặt nhóm *-base: CSS tự dẫn xuất kích thước thật nên media query cho
            // màn hình hẹp vẫn thu nhỏ được ô.
            if (display.cellWidth) {
                root.style.setProperty('--hb-cell-w-base', display.cellWidth + 'px');
            }
            if (display.dayColumnWidth) {
                root.style.setProperty('--hb-day-w-base', display.dayColumnWidth + 'px');
            }
            if (display.maxHeight) {
                root.style.setProperty('--hb-board-max-h-base', display.maxHeight + 'px');
            }
        }

        function roomHeaderRow(rooms) {
            var row = util.el('div', 'hb-board__row');
            row.appendChild(util.el('div', 'hb-board__corner hb-board__corner--rooms'));
            rooms.forEach(function (room) {
                row.appendChild(RoomGroup(room, room.slots.length));
            });
            return row;
        }

        function slotHeaderRow(schema, rooms) {
            var row = util.el('div', 'hb-board__row');
            row.appendChild(util.el(
                'div',
                'hb-board__corner hb-board__corner--slots',
                text.dayColumnLabel || ''
            ));
            rooms.forEach(function (room) {
                room.slots.forEach(function (slot, position) {
                    row.appendChild(TimeSlot(schema, slot, position === room.slots.length - 1));
                });
            });
            return row;
        }

        function dayRow(rooms, day, rowIndex) {
            var row = util.el('div', 'hb-board__row');
            row.appendChild(dayHeader(day));

            var keys = [];
            rowKeys[rowIndex] = keys;

            var column = 0;
            rooms.forEach(function (room) {
                room.slots.forEach(function (slot, position) {
                    var cell = store.resolveCell(room.id, slot.id, day.date);
                    cell.roomLabel = room.name || room.id;
                    cell.slotLabel = slot.label || [slot.start, slot.end].filter(Boolean).join(' – ');
                    cell.dayLabel = [day.weekday, day.label || day.date].filter(Boolean).join(' ');

                    var node = BookingCell(store, cell, {
                        row: rowIndex,
                        col: column,
                        groupEnd: position === room.slots.length - 1
                    });
                    cellNodes[cell.key] = { node: node, cell: cell };
                    keys.push(cell.key);
                    row.appendChild(node);
                    column++;
                });
            });
            return row;
        }

        function dayHeader(day) {
            var classes = 'hb-day'
                + (day.isWeekend ? ' hb-day--weekend' : '')
                + (day.isToday ? ' hb-day--today' : '');
            var node = util.el('div', classes);
            if (day.weekday) {
                node.appendChild(util.el('span', 'hb-day__weekday', day.weekday));
            }
            node.appendChild(util.el('span', 'hb-day__date', day.label || day.date));
            if (day.badge) {
                node.appendChild(util.el('span', 'hb-day__badge', day.badge));
            }
            if (day.isToday && text.today) {
                node.title = text.today;
            }
            return node;
        }

        /** Điều hướng bằng phím mũi tên giữa các ô, như bảng tính. */
        function onKeydown(event) {
            var moves = { ArrowLeft: [0, -1], ArrowRight: [0, 1], ArrowUp: [-1, 0], ArrowDown: [1, 0] };
            var move = moves[event.key];
            var current = event.target;
            if (!move || !current || !current.classList || !current.classList.contains('hb-cell')) {
                return;
            }
            var row = Number(current.dataset.row) + move[0];
            var col = Number(current.dataset.col) + move[1];
            var next = table.querySelector('.hb-cell[data-row="' + row + '"][data-col="' + col + '"]');
            if (next) {
                event.preventDefault();
                next.focus();
            }
        }

        /** Chỉ vẽ lại phần phụ thuộc lựa chọn của từng ô. */
        function syncSelection() {
            Object.keys(cellNodes).forEach(function (key) {
                var entry = cellNodes[key];
                decorateCell(entry.node, store, entry.cell);
            });
        }

        /**
         * Dải ô giữa hai lần bấm, chỉ trong cùng một hàng.
         *
         * Dải theo hình chữ nhật (từ ca chiều thứ Hai tới ca sáng thứ Năm) gần như luôn
         * là ngoài ý muốn, nên khác hàng thì coi như bấm thường.
         */
        function rangeBetween(fromKey, toKey) {
            var from = cellNodes[fromKey];
            var to = cellNodes[toKey];
            if (!from || !to) {
                return [];
            }
            var fromRow = Number(from.node.dataset.row);
            var toRow = Number(to.node.dataset.row);
            if (fromRow !== toRow || !rowKeys[fromRow]) {
                return [];
            }
            var a = Number(from.node.dataset.col);
            var b = Number(to.node.dataset.col);
            return rowKeys[fromRow].slice(Math.min(a, b), Math.max(a, b) + 1);
        }

        container.addEventListener('click', function (event) {
            var node = event.target && event.target.closest ? event.target.closest('.hb-cell') : null;
            if (!node) {
                return;
            }
            var key = node.dataset.key;

            // Ô không đặt được vẫn đi tiếp: store từ chối và trả về false, nhờ đó nơi gọi
            // đọc được lý do ra cho trình đọc màn hình thay vì im lặng.
            if (event.shiftKey && anchorKey && anchorKey !== key && typeof onRange === 'function') {
                var range = rangeBetween(anchorKey, key);
                if (range.length) {
                    onRange(range);
                    return;
                }
            }

            anchorKey = key;
            onToggle(key);
        });

        return { render: render, syncSelection: syncSelection };
    };

    /* -------------------------------------------------------- BookingSummary */

    /** Khối tổng tiền. Mọi con số tính từ các ô khách đang chọn. */
    ns.components.BookingSummary = function (container, store, handlers) {
        function render() {
            var schema = store.getSchema();
            var data = store.summary();
            util.clear(container);

            if (!schema.rooms.length) {
                container.hidden = true;
                return;
            }
            container.hidden = false;

            var box = util.el('div', 'hb-summary');
            box.appendChild(linesColumn(data));
            box.appendChild(totalsColumn(schema, data));
            container.appendChild(box);
        }

        function linesColumn(data) {
            var column = util.el('div', 'hb-summary__main');
            column.appendChild(util.el('h3', 'hb-summary__title', text.summaryTitle || ''));
            column.appendChild(util.el(
                'p',
                'hb-summary__count',
                util.format(text.selectedCount, { count: data.count })
            ));

            if (!data.count) {
                column.appendChild(util.el('p', 'hb-summary__hint', text.emptySelection || ''));
                return column;
            }

            var list = util.el('ul', 'hb-summary__lines');
            data.lines.forEach(function (line) {
                var item = util.el('li', 'hb-summary__line');
                var main = util.el('div', 'hb-summary__line-main');
                main.appendChild(util.el('span', 'hb-summary__line-title', line.room.name || line.cell.roomId));
                main.appendChild(util.el('span', 'hb-summary__line-meta', [
                    line.slot.label || [line.slot.start, line.slot.end].filter(Boolean).join(' – '),
                    [line.day.weekday, line.day.label || line.day.date].filter(Boolean).join(' ')
                ].filter(Boolean).join(' · ')));
                item.appendChild(main);
                item.appendChild(util.el('span', 'hb-summary__amount', util.money(line.price, data.currency)));
                list.appendChild(item);
            });
            column.appendChild(list);
            return column;
        }

        function totalsColumn(schema, data) {
            var column = util.el('div', 'hb-summary__totals');

            column.appendChild(row(text.subtotal, util.money(data.subtotal, data.currency)));

            data.discounts.forEach(function (discount) {
                column.appendChild(row(
                    discount.label,
                    '-' + util.money(discount.amount, data.currency),
                    'hb-summary__row--discount'
                ));
            });

            data.fees.forEach(function (fee) {
                column.appendChild(row(fee.label, util.money(fee.amount, data.currency)));
            });

            column.appendChild(row(text.total, util.money(data.total, data.currency), 'hb-summary__row--total'));

            if (data.bonusMinutes > 0) {
                column.appendChild(util.el(
                    'p',
                    'hb-summary__perk',
                    util.format(text.bonusMinutes, { minutes: data.bonusMinutes })
                ));
            }

            var actions = util.el('div', 'hb-summary__actions');
            var book = util.el('button', 'hb-button', schema.summary.ctaLabel || text.book || '');
            book.type = 'button';
            book.disabled = data.count === 0 || (data.minSlots > 0 && data.count < data.minSlots);
            book.addEventListener('click', function () {
                handlers.onBook(data);
            });
            actions.appendChild(book);

            if (data.count > 0) {
                var reset = util.el('button', 'hb-button hb-button--ghost', text.clearSelection || '');
                reset.type = 'button';
                reset.addEventListener('click', handlers.onClear);
                actions.appendChild(reset);
            }
            column.appendChild(actions);

            if (data.minSlots > 0 && data.count < data.minSlots) {
                column.appendChild(util.el(
                    'p',
                    'hb-summary__hint',
                    util.format(text.minSlotsHint, { count: data.minSlots })
                ));
            }
            if (schema.summary.note) {
                column.appendChild(util.el('p', 'hb-summary__note', schema.summary.note));
            }
            return column;
        }

        function row(label, value, extra) {
            var node = util.el('div', 'hb-summary__row' + (extra ? ' ' + extra : ''));
            node.appendChild(util.el('span', null, label || ''));
            node.appendChild(util.el('span', 'hb-summary__amount', value));
            return node;
        }

        return { render: render };
    };

    /* ------------------------------------------------------- PromotionBanner */

    /** Danh sách khuyến mãi. Frontend chỉ render đúng những gì backend gửi lên. */
    ns.components.PromotionBanner = function (container, store) {
        var stateLabels = {
            active: 'promotionActive',
            upcoming: 'promotionUpcoming',
            expired: 'promotionExpired'
        };

        function render() {
            var schema = store.getSchema();
            util.clear(container);

            if (!schema.promotions.length) {
                container.hidden = true;
                return;
            }
            container.hidden = false;

            container.appendChild(util.el('h3', 'hb-promos__title', text.promotionsTitle || ''));

            var list = util.el('ul', 'hb-promos__list');
            schema.promotions.forEach(function (promotion) {
                list.appendChild(card(schema, promotion));
            });
            container.appendChild(list);
        }

        function card(schema, promotion) {
            var item = util.el('li', 'hb-promo hb-promo--' + (promotion.status || 'active')
                + (promotion.highlight ? ' hb-promo--highlight' : ''));

            var head = util.el('div', 'hb-promo__head');
            head.appendChild(util.el('h4', 'hb-promo__title', promotion.title || promotion.id));
            if (promotion.badge) {
                head.appendChild(util.el('span', 'hb-promo__badge', promotion.badge));
            }
            item.appendChild(head);

            var values = [];
            if (promotion.percent > 0) {
                values.push(util.format(text.promotionPercent, { percent: promotion.percent }));
            }
            if (promotion.amount > 0) {
                values.push(util.format(text.promotionAmount, {
                    amount: util.money(promotion.amount, schema.currency)
                }));
            }
            if (promotion.bonusMinutes > 0) {
                values.push(util.format(text.bonusMinutes, { minutes: promotion.bonusMinutes }));
            }
            if (values.length) {
                item.appendChild(util.el('p', 'hb-promo__value', values.join(' · ')));
            }

            if (promotion.description) {
                item.appendChild(util.el('p', 'hb-promo__text', promotion.description));
            }

            if ((promotion.conditions || []).length) {
                var conditions = util.el('ul', 'hb-promo__conditions');
                promotion.conditions.forEach(function (line) {
                    conditions.appendChild(util.el('li', null, line));
                });
                item.appendChild(conditions);
            }

            if (promotion.startsAt || promotion.endsAt) {
                item.appendChild(util.el('p', 'hb-promo__period', util.format(text.promotionPeriod, {
                    from: promotion.startsAt || '',
                    to: promotion.endsAt || ''
                })));
            }

            var stateKey = stateLabels[promotion.status];
            if (stateKey && text[stateKey]) {
                item.appendChild(util.el('span', 'hb-promo__state', text[stateKey]));
            }
            return item;
        }

        return { render: render };
    };
})(window.HotelBookingGrid);
