'use strict';

const assert = require('assert');

global.window = {};
global.document = { addEventListener: function () {} };

const selection = require('../../public/js/booking-demo.js');

function slot(start, end, status) {
    return {
        serviceDate: '2030-01-10',
        checkInTime: '2030-01-10T' + start + ':00+07:00',
        checkOutTime: '2030-01-10T' + end + ':00+07:00',
        displayTime: start + '-' + end,
        status: status || 'available'
    };
}

const grid = {
    branch: { name: 'Branch A' },
    rooms: [
        { roomClassId: 70, name: 'Room A', slots: [slot('09:00', '12:00'), slot('13:00', '16:00'), slot('17:00', '20:00')] },
        { roomClassId: 71, name: 'Room B', slots: [slot('09:00', '12:00'), slot('13:00', '16:00'), slot('17:00', '20:00')] }
    ]
};

let selected = selection.choose(null, grid, grid.rooms[0], grid.rooms[0].slots[0]);
selected = selection.choose(selected, grid, grid.rooms[0], grid.rooms[0].slots[1]);
assert.strictEqual(selected.rooms.length, 1, 'two adjacent cells in one room stay selected');
assert.strictEqual(selected.rooms[0].slots.length, 2, 'the contiguous selection contains both cells');

selected = selection.choose(selected, grid, grid.rooms[1], grid.rooms[1].slots[0]);
assert.strictEqual(selected.rooms.length, 2, 'clicking a matching range adds another room');
assert.deepStrictEqual(
    selected.rooms.map(function (room) { return room.slots.map(function (item) { return item.checkInTime; }); }),
    [
        ['2030-01-10T09:00:00+07:00', '2030-01-10T13:00:00+07:00'],
        ['2030-01-10T09:00:00+07:00', '2030-01-10T13:00:00+07:00']
    ],
    'every room uses exactly the same contiguous range'
);

selected = selection.choose(selected, grid, grid.rooms[0], grid.rooms[0].slots[2]);
assert.strictEqual(selected.rooms[0].slots.length, 3, 'extending a range extends every selected room');
assert.strictEqual(selected.rooms[1].slots.length, 3, 'the rectangle remains shared across rooms');

const payload = selection.payload(selected, 7);
assert.deepStrictEqual(payload.roomClasses, [{ id: 70, quantity: 1 }, { id: 71, quantity: 1 }], 'payload has one quantity per selected room');
assert.strictEqual(payload.slotSelection.length, 2, 'payload retains selected cells for server validation');
assert.strictEqual(payload.checkInTime, '2030-01-10T09:00:00+07:00');
assert.strictEqual(payload.checkOutTime, '2030-01-10T20:00:00+07:00');

const unavailableGrid = JSON.parse(JSON.stringify(grid));
unavailableGrid.rooms[1].slots[2].status = 'booked';
let before = selection.choose(null, unavailableGrid, unavailableGrid.rooms[0], unavailableGrid.rooms[0].slots[0]);
before = selection.choose(before, unavailableGrid, unavailableGrid.rooms[0], unavailableGrid.rooms[0].slots[1]);
before = selection.choose(before, unavailableGrid, unavailableGrid.rooms[1], unavailableGrid.rooms[1].slots[0]);
const rejected = selection.choose(before, unavailableGrid, unavailableGrid.rooms[0], unavailableGrid.rooms[0].slots[2]);
assert.strictEqual(rejected.rooms[0].slots.length, 2, 'a range cannot extend when another selected room lacks the matching cell');

assert.strictEqual(selection.pager.days, 2, 'calendar requests two days per page');
assert.strictEqual(selection.pager.shift('2030-01-10', 2), '2030-01-12', 'next page starts two days later');
assert.strictEqual(selection.pager.shift('2030-01-10', -2), '2030-01-08', 'previous page starts two days earlier');
assert.strictEqual(selection.pager.shift('2030-01-31', 2), '2030-02-02', 'page navigation handles month boundaries');

console.log('PASS: booking selection only creates a shared contiguous calendar range');
