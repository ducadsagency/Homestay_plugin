/**
 * Trạng thái và phép tính của bảng lịch đặt phòng.
 *
 * Tệp này KHÔNG đụng tới DOM. Nó giữ schema, giữ danh sách ô đang chọn, và tính lại tổng
 * tiền mỗi khi có thay đổi. Component chỉ việc lắng nghe rồi vẽ lại.
 *
 * Không có dữ liệu nào viết cứng ở đây: mọi nhãn lấy từ hotelBookingGrid.strings, mọi con
 * số lấy từ schema do máy chủ trả về.
 *
 * JavaScript thuần, không phụ thuộc thư viện, không cần bước build.
 */
window.HotelBookingGrid = window.HotelBookingGrid || {};

(function (ns) {
    'use strict';

    var config = window.hotelBookingGrid || {};

    ns.config = config;
    ns.text = config.strings || {};

    /* ---------------------------------------------------------------- tiện ích */

    /** Thay token {name} trong chuỗi dịch. */
    function format(template, tokens) {
        var text = String(template || '');
        if (!tokens) {
            return text;
        }
        return text.replace(/\{(\w+)\}/g, function (match, key) {
            return Object.prototype.hasOwnProperty.call(tokens, key) ? String(tokens[key]) : match;
        });
    }

    function money(value, currency, locale) {
        var amount = Number(value) || 0;
        try {
            return new Intl.NumberFormat(locale || config.locale || 'vi-VN', {
                style: 'currency',
                currency: currency || 'VND',
                maximumFractionDigits: 0
            }).format(amount);
        } catch (error) {
            return amount.toLocaleString() + ' ' + (currency || '');
        }
    }

    function el(tag, className, textContent) {
        var node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (textContent !== undefined && textContent !== null && textContent !== '') {
            node.textContent = String(textContent);
        }
        return node;
    }

    function clear(node) {
        while (node && node.firstChild) {
            node.removeChild(node.firstChild);
        }
        return node;
    }

    function cellKey(roomId, slotId, date) {
        return roomId + '|' + slotId + '|' + date;
    }

    /** Đặt biến màu của một ô (hoặc ô mẫu trong chú thích) từ cấu hình trạng thái. */
    function applyColors(node, colors) {
        var map = {
            bg: '--hb-cell-bg',
            border: '--hb-cell-border',
            text: '--hb-cell-text',
            accent: '--hb-cell-accent'
        };
        Object.keys(map).forEach(function (name) {
            if (colors && colors[name]) {
                node.style.setProperty(map[name], colors[name]);
            } else {
                node.style.removeProperty(map[name]);
            }
        });
        return node;
    }

    ns.util = {
        format: format,
        money: money,
        el: el,
        clear: clear,
        cellKey: cellKey,
        applyColors: applyColors
    };

    /* ------------------------------------------------------------------ store */

    /**
     * @param {Object} schema view-model đã chuẩn hoá từ PHP
     */
    ns.createStore = function (schema) {
        var state = {
            schema: normalize(schema),
            selection: [],
            loading: false,
            error: ''
        };
        var listeners = [];
        var index = buildIndex(state.schema);

        /**
         * Điền giá trị mặc định cho các khối còn thiếu.
         *
         * Chép nông trước khi điền: payload truyền vào có thể là object mà nơi khác còn
         * giữ tham chiếu (schema nhúng sẵn trong HTML, phản hồi REST vừa parse), và sửa
         * thẳng vào đó là sửa dữ liệu của người khác.
         */
        function normalize(value) {
            var raw = value && typeof value === 'object' ? value : {};
            var safe = {};
            Object.keys(raw).forEach(function (key) {
                safe[key] = raw[key];
            });
            safe.branches = safe.branches || [];
            safe.statuses = safe.statuses || [];
            safe.legend = safe.legend || [];
            safe.days = safe.days || [];
            safe.rooms = safe.rooms || [];
            safe.cells = safe.cells || {};
            safe.promotions = safe.promotions || [];
            safe.summary = safe.summary || {};
            safe.display = safe.display || {};
            safe.defaults = safe.defaults || {};
            return safe;
        }

        function buildIndex(current) {
            var statuses = {};
            current.statuses.forEach(function (status) {
                statuses[status.key] = status;
            });

            var rooms = {};
            var slots = {};
            current.rooms.forEach(function (room) {
                rooms[room.id] = room;
                (room.slots || []).forEach(function (slot) {
                    slots[room.id + '|' + slot.id] = slot;
                });
            });

            var days = {};
            current.days.forEach(function (day) {
                days[day.date] = day;
            });

            var promotions = {};
            current.promotions.forEach(function (promotion) {
                promotions[promotion.id] = promotion;
            });

            return { statuses: statuses, rooms: rooms, slots: slots, days: days, promotions: promotions };
        }

        function emit() {
            listeners.slice().forEach(function (listener) {
                listener(api);
            });
        }

        /** Ô không có trong payload thì mang trạng thái mặc định và giá của khung giờ. */
        function resolveCell(roomId, slotId, date) {
            var slot = index.slots[roomId + '|' + slotId] || {};
            var raw = state.schema.cells[cellKey(roomId, slotId, date)] || {};
            var day = index.days[date] || {};
            var statusKey = raw.status || state.schema.defaults.status || '';
            if (day.disabled && index.statuses.disabled) {
                statusKey = 'disabled';
            }
            var price = raw.price;
            if (price === null || price === undefined) {
                price = slot.price;
            }
            return {
                key: cellKey(roomId, slotId, date),
                roomId: roomId,
                slotId: slotId,
                date: date,
                status: statusKey,
                price: Number(price) || 0,
                promotionId: raw.promotionId || '',
                label: raw.label || '',
                note: raw.note || ''
            };
        }

        function statusOf(key) {
            return index.statuses[key] || { key: key, label: key, selectable: false, colors: {} };
        }

        function isSelectable(cell) {
            return !!statusOf(cell.status).selectable;
        }

        /** Bỏ khỏi danh sách chọn những ô không còn tồn tại hoặc không còn đặt được. */
        function pruneSelection() {
            state.selection = state.selection.filter(function (key) {
                var parts = key.split('|');
                if (parts.length !== 3) {
                    return false;
                }
                if (!index.slots[parts[0] + '|' + parts[1]] || !index.days[parts[2]]) {
                    return false;
                }
                return isSelectable(resolveCell(parts[0], parts[1], parts[2]));
            });
        }

        /* ------------------------------------------------------------ tính tiền */

        function selectedLines() {
            return state.selection.map(function (key) {
                var parts = key.split('|');
                var cell = resolveCell(parts[0], parts[1], parts[2]);
                return {
                    key: key,
                    cell: cell,
                    room: index.rooms[parts[0]] || {},
                    slot: index.slots[parts[0] + '|' + parts[1]] || {},
                    day: index.days[parts[2]] || { date: parts[2] },
                    price: cell.price
                };
            });
        }

        function hasFilter(promotion) {
            var applies = promotion.appliesTo || {};
            return (applies.rooms || []).length > 0
                || (applies.slots || []).length > 0
                || (applies.dates || []).length > 0;
        }

        function inList(list, value) {
            return !list || !list.length || list.indexOf(value) !== -1;
        }

        /**
         * Ô nào được hưởng một chương trình:
         *   1. có ô gắn đích danh promotionId -> chỉ những ô đó;
         *   2. không có -> lọc theo appliesTo (rooms/slots/dates);
         *   3. appliesTo trống -> áp dụng cho toàn bộ ô đang chọn.
         */
        function matchLines(promotion, lines) {
            var linked = lines.filter(function (line) {
                return line.cell.promotionId === promotion.id;
            });
            if (linked.length) {
                return linked;
            }
            var applies = promotion.appliesTo || {};
            if (!hasFilter(promotion)) {
                return lines;
            }
            return lines.filter(function (line) {
                return inList(applies.rooms, line.cell.roomId)
                    && inList(applies.slots, line.cell.slotId)
                    && inList(applies.dates, line.cell.date);
            });
        }

        /**
         * Tổng tiền tạm tính. Đây là con số cho khách xem trước; giá chốt vẫn do máy chủ
         * xác nhận, cùng nguyên tắc với route /quote của plugin.
         */
        function summary() {
            var lines = selectedLines();
            var currency = state.schema.currency || 'VND';
            var subtotal = lines.reduce(function (sum, line) {
                return sum + line.price;
            }, 0);

            var discounts = [];
            var bonusMinutes = 0;

            (state.schema.promotions || []).forEach(function (promotion) {
                if (promotion.status && promotion.status !== 'active') {
                    return;
                }
                var minSlots = (promotion.appliesTo || {}).minSlots || 0;
                if (minSlots && lines.length < minSlots) {
                    return;
                }
                var matched = matchLines(promotion, lines);
                if (!matched.length) {
                    return;
                }
                var base = matched.reduce(function (sum, line) {
                    return sum + line.price;
                }, 0);
                var amount = (base * (Number(promotion.percent) || 0)) / 100 + (Number(promotion.amount) || 0);
                bonusMinutes += (Number(promotion.bonusMinutes) || 0) * matched.length;
                if (amount > 0) {
                    discounts.push({
                        id: promotion.id,
                        label: promotion.title || promotion.id,
                        amount: Math.min(amount, base)
                    });
                }
            });

            var discountTotal = discounts.reduce(function (sum, item) {
                return sum + item.amount;
            }, 0);
            discountTotal = Math.min(discountTotal, subtotal);

            var net = subtotal - discountTotal;
            var fees = (state.schema.summary.fees || []).map(function (fee) {
                return {
                    id: fee.id,
                    label: fee.label,
                    amount: (net * (Number(fee.percent) || 0)) / 100 + (Number(fee.amount) || 0)
                };
            }).filter(function (fee) {
                return fee.amount > 0;
            });

            var feeTotal = fees.reduce(function (sum, fee) {
                return sum + fee.amount;
            }, 0);

            return {
                currency: currency,
                lines: lines,
                count: lines.length,
                subtotal: subtotal,
                discounts: discounts,
                discountTotal: discountTotal,
                fees: fees,
                feeTotal: feeTotal,
                bonusMinutes: bonusMinutes,
                total: Math.max(0, net + feeTotal),
                minSlots: state.schema.summary.minSlots || 0
            };
        }

        /* ------------------------------------------------------------- công khai */

        var api = {
            getSchema: function () {
                return state.schema;
            },

            setSchema: function (next) {
                state.schema = normalize(next);
                index = buildIndex(state.schema);
                pruneSelection();
                emit();
            },

            getState: function () {
                return { loading: state.loading, error: state.error };
            },

            setLoading: function (value) {
                state.loading = !!value;
                emit();
            },

            setError: function (message) {
                state.error = message || '';
                emit();
            },

            getBranchId: function () {
                return state.schema.activeBranchId || '';
            },

            setBranchId: function (id) {
                state.schema.activeBranchId = id;
                emit();
            },

            getSelection: function () {
                return state.selection.slice();
            },

            isSelected: function (key) {
                return state.selection.indexOf(key) !== -1;
            },

            resolveCell: resolveCell,
            status: statusOf,
            isSelectable: isSelectable,

            /** @return {boolean} true nếu trạng thái chọn có thay đổi */
            toggle: function (key) {
                var parts = key.split('|');
                if (parts.length !== 3) {
                    return false;
                }
                var cell = resolveCell(parts[0], parts[1], parts[2]);
                var position = state.selection.indexOf(key);

                if (position !== -1) {
                    state.selection.splice(position, 1);
                    emit();
                    return true;
                }
                if (!isSelectable(cell)) {
                    return false;
                }
                if (state.schema.display.multiSelect === false) {
                    state.selection = [key];
                } else {
                    state.selection.push(key);
                }
                emit();
                return true;
            },

            /**
             * Chọn cả một dải ô. Ô nào không đặt được thì bỏ qua, không làm hỏng cả dải.
             *
             * @return {boolean} true nếu có ít nhất một ô được thêm vào lựa chọn
             */
            selectMany: function (keys) {
                // Chế độ chọn một ô thì dải không có nghĩa; im lặng bỏ qua còn hơn là
                // lén đổi chế độ mà người cấu hình không biết.
                if (state.schema.display.multiSelect === false) {
                    return false;
                }
                var changed = false;
                (keys || []).forEach(function (key) {
                    var parts = String(key).split('|');
                    if (parts.length !== 3 || state.selection.indexOf(key) !== -1) {
                        return;
                    }
                    if (!isSelectable(resolveCell(parts[0], parts[1], parts[2]))) {
                        return;
                    }
                    state.selection.push(key);
                    changed = true;
                });
                if (changed) {
                    emit();
                }
                return changed;
            },

            clearSelection: function () {
                if (!state.selection.length) {
                    return;
                }
                state.selection = [];
                emit();
            },

            summary: summary,

            subscribe: function (listener) {
                listeners.push(listener);
                return function () {
                    var position = listeners.indexOf(listener);
                    if (position !== -1) {
                        listeners.splice(position, 1);
                    }
                };
            }
        };

        return api;
    };
})(window.HotelBookingGrid);
