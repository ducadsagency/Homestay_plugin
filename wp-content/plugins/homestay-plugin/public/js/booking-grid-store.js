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
        var rejection = '';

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
            var slotOrder = {};
            current.rooms.forEach(function (room) {
                rooms[room.id] = room;
                (room.slots || []).forEach(function (slot, position) {
                    slots[room.id + '|' + slot.id] = slot;
                    /* "Liền kề" là liền kề theo sortOrder của DB, không phải theo giờ đồng
                     * hồ: mọi phòng đều chừa giờ dọn nên hai ca liền kề không bao giờ sát
                     * giờ nhau.
                     *
                     * KHÔNG được suy sortOrder từ vị trí trong mảng. Máy chủ lọc bỏ ca đã
                     * tắt bán trước khi gửi, nên mảng co lại còn sortOrder thật thì giữ
                     * nguyên khoảng trống. Tắt một ca ở giữa mà vẫn dùng vị trí thì JS coi
                     * hai ca hai bên là liền kề, cho khách chọn, rồi máy chủ từ chối bằng
                     * HTTP 400 sau khi khách đã điền xong thông tin. */
                    var order = Number(slot.sortOrder);
                    // isFinite chứ không phải ||: sortOrder bằng 0 là giá trị hợp lệ, còn
                    // || sẽ coi 0 là thiếu rồi quay lại đoán bằng vị trí — đúng cái sai mà
                    // dòng này sinh ra để chấm dứt.
                    slotOrder[room.id + '|' + slot.id] = isFinite(order) ? order : (position + 1);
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

            return {
                statuses: statuses,
                rooms: rooms,
                slots: slots,
                slotOrder: slotOrder,
                days: days,
                promotions: promotions
            };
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

        function orderOf(key) {
            var parts = String(key).split('|');
            return index.slotOrder[parts[0] + '|' + parts[1]];
        }

        /** Phạm vi đang chọn: một phòng, một ngày. null khi chưa chọn gì. */
        function scopeOf() {
            if (!state.selection.length) {
                return null;
            }
            var parts = state.selection[0].split('|');
            return { roomId: parts[0], date: parts[2] };
        }

        /** Thứ tự các ca đang chọn, đã sắp tăng dần. */
        function selectedOrders() {
            return state.selection.map(orderOf).sort(function (a, b) {
                return a - b;
            });
        }

        /**
         * Cắt lựa chọn về dải liên tiếp tính từ ca sớm nhất.
         *
         * Cần thiết sau khi tải lại schema: một ô ở giữa vừa bị người khác đặt mất sẽ
         * làm dải đứt đôi, và giữ nguyên cả hai nửa là bán một combo không có thật.
         */
        function enforceRun() {
            if (state.selection.length < 2) {
                return;
            }
            var sorted = state.selection.slice().sort(function (a, b) {
                return orderOf(a) - orderOf(b);
            });
            var run = [sorted[0]];
            for (var i = 1; i < sorted.length; i++) {
                if (orderOf(sorted[i]) !== orderOf(run[run.length - 1]) + 1) {
                    break;
                }
                run.push(sorted[i]);
            }
            state.selection = run;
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
            enforceRun();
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
                /* Ưu đãi combo giảm theo SỐ CA liền kề, nên phần trăm phải tra theo số ca
                 * đang chọn chứ không phải một con số duy nhất.
                 *
                 * Thiếu khoá thì rơi về percent phẳng, và đó là hành vi đúng: máy chủ bỏ
                 * khoá đúng ở những số ca ra 0%, nên "không tìm thấy bậc" nghĩa là "số ca
                 * này không được giảm" — hai bên vẫn ra cùng một con số. Đường lùi này
                 * cũng phục vụ các nguồn khuyến mãi khác không dùng bậc. */
                var tiers = promotion.tiers || {};
                var tiered = tiers[matched.length];
                var percent = tiered === undefined ? (Number(promotion.percent) || 0) : (Number(tiered) || 0);
                var amount = (base * percent) / 100 + (Number(promotion.amount) || 0);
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
                rejection = '';
                var parts = String(key).split('|');
                if (parts.length !== 3 || orderOf(key) === undefined) {
                    rejection = 'notSelectable';
                    return false;
                }
                var order = orderOf(key);
                var position = state.selection.indexOf(key);

                if (position !== -1) {
                    // Bỏ ô giữa sẽ làm đứt dải, nên chỉ cho bỏ ở hai đầu.
                    var current = selectedOrders();
                    if (current.length > 1 && order !== current[0] && order !== current[current.length - 1]) {
                        rejection = 'edgeOnly';
                        return false;
                    }
                    state.selection.splice(position, 1);
                    emit();
                    return true;
                }

                if (!isSelectable(resolveCell(parts[0], parts[1], parts[2]))) {
                    rejection = 'notSelectable';
                    return false;
                }
                if (state.schema.display.multiSelect === false || !state.selection.length) {
                    state.selection = [key];
                    emit();
                    return true;
                }

                var scope = scopeOf();
                // Đổi phòng hoặc đổi ngày là ý định mới, không phải lỗi: bắt đầu lại.
                if (scope.roomId !== parts[0] || scope.date !== parts[2]) {
                    state.selection = [key];
                    rejection = 'scopeReset';
                    emit();
                    return true;
                }

                var orders = selectedOrders();
                if (order !== orders[0] - 1 && order !== orders[orders.length - 1] + 1) {
                    rejection = 'adjacentOnly';
                    return false;
                }
                state.selection.push(key);
                emit();
                return true;
            },

            /**
             * Chọn cả một dải ô. Chỉ giữ phần cùng phòng, cùng ngày và liên tiếp tính
             * từ ô đầu tiên; phần còn lại bị bỏ chứ không làm hỏng cả thao tác.
             *
             * @return {boolean} true nếu lựa chọn có thay đổi
             */
            selectMany: function (keys) {
                rejection = '';
                if (state.schema.display.multiSelect === false) {
                    // Không phải ô nào cũng không chọn được — chỉ là bảng này không cho
                    // kéo nhiều ô. Gán rejection để rejectionText() không rơi về nhầm
                    // "Không chọn được".
                    rejection = 'singleSelectOnly';
                    return false;
                }
                var usable = (keys || []).map(String).filter(function (key) {
                    var parts = key.split('|');
                    return parts.length === 3
                        && orderOf(key) !== undefined
                        && isSelectable(resolveCell(parts[0], parts[1], parts[2]));
                });
                if (!usable.length) {
                    rejection = 'notSelectable';
                    return false;
                }
                var first = usable[0].split('|');
                var scoped = usable.filter(function (key) {
                    var parts = key.split('|');
                    return parts[0] === first[0] && parts[2] === first[2];
                }).sort(function (a, b) {
                    return orderOf(a) - orderOf(b);
                });
                var run = [scoped[0]];
                for (var i = 1; i < scoped.length; i++) {
                    if (orderOf(scoped[i]) !== orderOf(run[run.length - 1]) + 1) {
                        break;
                    }
                    run.push(scoped[i]);
                }
                // scopeOf() đọc state.selection HIỆN TẠI (trước khi gán run bên dưới), nên
                // đây là phạm vi cũ để so với phạm vi mới (first). Đổi phòng/ngày qua kéo
                // dải bất ngờ hơn việc dải bị cắt bớt, nên ưu tiên scopeReset trước
                // adjacentOnly — giống hệt thứ tự toggle() đang dùng ở trên.
                var scope = scopeOf();
                if (scope && (scope.roomId !== first[0] || scope.date !== first[2])) {
                    rejection = 'scopeReset';
                } else if (scoped.length !== usable.length || run.length !== scoped.length) {
                    rejection = 'adjacentOnly';
                }
                state.selection = run;
                emit();
                return true;
            },

            lastRejection: function () {
                return rejection;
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
