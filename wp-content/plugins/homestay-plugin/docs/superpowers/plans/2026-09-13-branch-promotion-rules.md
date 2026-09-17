# Branch Promotion Rules Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use `executing-plans` to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let administrators configure one non-stacking percentage promotion per branch, based on adjacent schedule cells and total rooms, then send the verified reduced room price to KiotViet.

**Architecture:** Extract the schedule interpretation currently embedded in the availability grid into one domain service. The quote service validates the one shared booking range against that service and delegates rule selection to a branch-rule engine. It adjusts only verified room prices; the existing order builder then serializes those prices through its existing `roomClasses[].price` contract. The public calendar becomes a multi-cell rectangle selector, while the admin settings page persists sanitized rule maps.

**Tech Stack:** WordPress/PHP 8.x, WordPress Settings API, existing REST routes, vanilla browser JavaScript, standalone PHP contract scripts using `tests/bootstrap.php`, Node syntax checks.

**Spec:** `docs/promotion-rules-spec.md`

## Global Constraints

- Keep `hotel_booking_promotion_rules` untouched and inactive; use only `hotel_booking_branch_promotion_rules` for this feature.
- A valid promotion selection is adjacent schedule cells for every selected room class, with one common `checkInTime` and `checkOutTime`; operational gaps are allowed.
- The selected rule must satisfy both minimum cells and `Hotel_Booking_Cart::total_quantity()`, and the highest percent wins without stacking.
- Only server-derived prices may affect quote, payment validation, local discount history, or KiotViet payloads.
- Do not add packages, migrations, undocumented KiotViet fields, live `POST /public/order` calls, or secrets.
- `nangtho` is git-ignored in this workspace: verify diffs and file scope, but do not stage or commit an isolated subset of plugin source.
- `vendor/bin/phpunit` is unavailable: retain pre-existing PHPUnit files but put new executable regression coverage in `tests/contract/` and run it directly with `E:\Xampp\php\php.exe`.

## Existing Contract Kept Compatible

`POST /hotel-booking/v1/quote` and `POST /hotel-booking/v1/bookings` keep all current fields: `branchId`, one `checkInTime`, one `checkOutTime`, and `roomClasses[{id,quantity,note}]`. The calendar adds optional `slotSelection[{roomClassId,slots[{checkInTime,checkOutTime}]}]`. Server validates this array against schedule and applies no promotion if it is absent; this preserves legacy callers. Client-supplied price, percent, total, discount, version and cell count remain ignored.

The quote response keeps `roomSubtotal`, `addonSubtotal`, `promotionDiscount`, `total`, `lines`, and `expiresAt`. Add one optional, additive field:

```json
{
  "promotion": {
    "ruleId": "opaque-server-id",
    "percent": 30,
    "minimumConsecutiveSlots": 3,
    "minimumRooms": 1,
    "discount": 90000
  }
}
```

`promotion` is `null` when no rule matches. Invalid ranges continue through the existing `VALIDATION_ERROR`/HTTP 400 path; unavailable rooms continue through `BOOKING_CONFLICT`/HTTP 409 for booking creation. No REST route is added.

## Dependency Graph

```text
Calendar schedule service
       ├── Availability grid uses identical slot order
       └── Quote validates the shared date range and counts cells
               └── Branch-rule store + promotion engine select one rule
                       ├── Quote changes verified room prices
                       │       └── Existing order builder sends those prices to KiotViet
                       └── Admin Settings API persists per-branch rules
Calendar UI ─── sends one shared range and room quantities ─── Quote
```

## Task List

### Task 1: Extract schedule adjacency as a reusable domain service

**Files:**
- Create: `includes/domain/class-hotel-booking-calendar-schedule.php`
- Modify: `includes/domain/class-hotel-booking-availability-grid.php`
- Create: `tests/contract/calendar-schedule.php`

**Interfaces:**

```php
final class Hotel_Booking_Calendar_Schedule {
    /** @return array<int,array{serviceDate:string,checkInTime:DateTimeImmutable,checkOutTime:DateTimeImmutable,displayTime:string}> */
    public function slots_for_room(string $branchName, string $roomName, DateTimeImmutable $from, int $days): array;

    /** @param array<int,array{checkInTime:DateTimeImmutable,checkOutTime:DateTimeImmutable}> $slots
     *  @return array{slotCount:int,checkInTime:DateTimeImmutable,checkOutTime:DateTimeImmutable}|null */
    public function selected_range(string $branchName, string $roomName, array $slots): ?array;
}
```

- [ ] **Step 1: Write failing schedule tests.** Cover two adjacent configured cells with a one-hour operational gap returning `slotCount = 2`; explicit first-and-third cells with the middle cell omitted returning `null`; an overnight cell followed by next service-day cell returning the expected count.

```php
$schedule = new Hotel_Booking_Calendar_Schedule($fixtures);
$range = $schedule->selected_range('Branch A', 'Room A', [$slotOne, $slotTwo]);
assert($range['slotCount'] === 2);
assert($schedule->selected_range('Branch A', 'Room A', [$slotOne, $slotThree]) === null);
```

- [ ] **Step 2: Run the focused test and confirm RED.**

```powershell
E:\Xampp\php\php.exe tests/contract/calendar-schedule.php
```

Expected: failure because `Hotel_Booking_Calendar_Schedule` does not exist.

- [ ] **Step 3: Implement the smallest shared schedule service.** Move default schedules and `hotel_booking_calendar_schedules` filtering from `Hotel_Booking_Availability_Grid` into this service. Generate cells in the same room/day/order sequence as the current grid; `selected_range` only succeeds when its supplied cells exactly equal one uninterrupted subsequence of those cells.

- [ ] **Step 4: Refactor the grid to consume `slots_for_room()`.** Preserve current public grid fields and return `promotion: null`; do not make promotion decisions in availability.

- [ ] **Step 5: Run focused and static checks.**

```powershell
E:\Xampp\php\php.exe tests/contract/calendar-schedule.php
E:\Xampp\php\php.exe -l includes/domain/class-hotel-booking-calendar-schedule.php
E:\Xampp\php\php.exe -l includes/domain/class-hotel-booking-availability-grid.php
```

**Acceptance criteria:** adjacent visual cells with an operating break are valid; skipped cells are invalid; grid output remains structurally compatible.

**Dependencies:** None.  
**Scope:** Medium.

### Task 2: Add sanitized branch-rule storage and best-rule selection

**Files:**
- Create: `includes/domain/class-hotel-booking-branch-promotion-rules.php`
- Modify: `includes/domain/class-hotel-booking-promotion-engine.php`
- Create: `tests/contract/promotion-rules.php`

**Interfaces:**

```php
final class Hotel_Booking_Branch_Promotion_Rules {
    public const OPTION = 'hotel_booking_branch_promotion_rules';
    /** @return array<int,array{id:string,active:bool,minimumConsecutiveSlots:int,minimumRooms:int,percent:int}> */
    public static function for_branch(int $branchId): array;
    /** @return array<int,array<int,array{id:string,active:bool,minimumConsecutiveSlots:int,minimumRooms:int,percent:int}>> */
    public static function sanitize(mixed $raw): array;
}

final class Hotel_Booking_Promotion_Engine {
    /** @return array{id:string,active:bool,minimumConsecutiveSlots:int,minimumRooms:int,percent:int}|null */
    public function best_match(int $branchId, int $slotCount, int $roomQuantity): ?array;
}
```

- [ ] **Step 1: Extend `PromotionEngineTest.php` with failing cases.** Verify invalid option rows are discarded, inactive rules do not match, both thresholds are required, equal eligibility selects the higher percent, equal percent uses stable stored order, and old `hotel_booking_promotion_rules` remains ignored.

```php
update_option(Hotel_Booking_Branch_Promotion_Rules::OPTION, [7 => [
    ['id' => 'two', 'active' => true, 'minimumConsecutiveSlots' => 2, 'minimumRooms' => 1, 'percent' => 25],
    ['id' => 'three', 'active' => true, 'minimumConsecutiveSlots' => 3, 'minimumRooms' => 1, 'percent' => 30],
]]);
assert($engine->best_match(7, 3, 1)['id'] === 'three');
```

- [ ] **Step 2: Run the focused test and confirm RED.**

```powershell
E:\Xampp\php\php.exe tests/contract/promotion-rules.php
```

- [ ] **Step 3: Implement option sanitization and matching.** Accept only positive integer branch keys/thresholds, integer percent 1–100, and server-generated nonempty string IDs. Normalize boolean active values. Preserve rule order and select with a strict `>` comparison so ties remain deterministic.

- [ ] **Step 4: Retire legacy per-room matching from the active path.** Preserve safe `for_room_classes()` null behavior so existing availability callers cannot re-enable old promotions.

- [ ] **Step 5: Run verification.**

```powershell
E:\Xampp\php\php.exe tests/contract/promotion-rules.php
E:\Xampp\php\php.exe -l includes/domain/class-hotel-booking-branch-promotion-rules.php
E:\Xampp\php\php.exe -l includes/domain/class-hotel-booking-promotion-engine.php
```

**Acceptance criteria:** branch isolation, sanitize behavior, AND thresholds, no stacking, and legacy option isolation are proven.

**Dependencies:** Task 1 not required.  
**Scope:** Medium.

### Task 3: Add the per-branch WordPress settings interface

**Files:**
- Modify: `admin/class-hotel-booking-admin.php`
- Modify: `admin/views/settings.php`
- Create: `admin/assets/promotion-settings.js`
- Create: `tests/contract/admin-promotion-settings.php`

**Interfaces:** `Hotel_Booking_Admin::settings()` registers `Hotel_Booking_Branch_Promotion_Rules::OPTION` with `Hotel_Booking_Branch_Promotion_Rules::sanitize`. `render_settings()` supplies cached KiotViet branches and stored rules only to an authenticated `manage_options` page.

- [ ] **Step 1: Write failing settings contract tests.** Assert option registration names the new sanitizer, the view includes an accessible branch selector, each rule row has active/slot/room/percent inputs, and dynamic rows use the same option-array name.

```php
assert(str_contains($view, 'hotel_booking_branch_promotion_rules'));
assert(str_contains($view, 'minimumConsecutiveSlots'));
assert(str_contains($view, 'minimumRooms'));
assert(str_contains($view, 'percent'));
```

- [ ] **Step 2: Run the test and confirm RED.**

```powershell
E:\Xampp\php\php.exe tests/contract/admin-promotion-settings.php
```

- [ ] **Step 3: Register and render the settings.** Add branch data to the existing settings context via the cached catalog gateway, catch catalog read failure as an admin notice, and render all branch rule tables inside the existing `settings_fields()` form. Use escaped branch labels, `checked()`, `esc_attr()`, and a hidden value for each checkbox so inactive state is explicit.

- [ ] **Step 4: Implement scoped progressive enhancement.** Enqueue `promotion-settings.js` only on `Homestay → Cấu hình`. It switches visible branch fieldsets, adds a blank rule row from a `<template>`, and marks a row for deletion; it must work without JavaScript because all branch tables remain submitted.

- [ ] **Step 5: Verify admin contract.**

```powershell
E:\Xampp\php\php.exe tests/contract/admin-promotion-settings.php
E:\Xampp\php\php.exe -l admin/class-hotel-booking-admin.php
E:\Xampp\php\php.exe -l admin/views/settings.php
node --check admin/assets/promotion-settings.js
```

**Acceptance criteria:** an administrator can independently add, toggle, and delete valid rules for any fetched branch; invalid submitted rows do not persist; no catalog credentials or secrets render in the UI.

**Dependencies:** Task 2.  
**Scope:** Medium.

### Task 4: Apply a validated rule in quote and KiotViet prices

**Files:**
- Modify: `includes/domain/class-hotel-booking-quote-service.php`
- Modify: `includes/domain/class-hotel-booking-quote-result.php`
- Create: `tests/contract/promotion-quote.php`

**Interfaces:**

```php
// Quote service obtains branch name from the verified catalog branch list and requires
// each verified room class to return the same non-null slotCount from Calendar_Schedule.
$rule = $this->promotions->best_match($branchId, $slotCount, $cart->total_quantity());

// Quote Result adds this additive public value.
public function promotion(): ?array;
```

- [ ] **Step 1: Before editing these symbols, run required impact analysis.** Attempt GitNexus upstream impact for `Hotel_Booking_Quote_Service::quote`, `Hotel_Booking_Quote_Result::__construct`, and `Hotel_Booking_Order_Builder::build`. If MCP remains unavailable, record the fallback static callers (`Quote_Controller`, `Booking_Service`, `Order_Builder`) and warn that this is a critical order-price path.

- [ ] **Step 2: Write failing backend tests.** Cover 2 selected cells/1 room at 25%, 3 cells/1 room at 30%, insufficient rooms, skipped schedule cell, two room classes with mismatched schedules, addon exclusion, a forged client `%` ignored, and exact `roomClasses[].price` reduced in the Order Builder payload.

```php
$quote = $service->quote($requestForThreeCells);
assert($quote->promotion_discount()->to_number() === 150000.0);
assert($quote->verified_room_classes()[0]['price'] === '350000.0000');
assert($payload['roomClasses'][0]['price'] === '350000');
```

- [ ] **Step 3: Run focused tests and confirm RED.**

```powershell
E:\Xampp\php\php.exe tests/contract/promotion-quote.php
```

- [ ] **Step 4: Implement server-only validation and pricing.** Parse optional `slotSelection` at the request boundary. Resolve the branch name from verified catalog data, call `selected_range()` for every selected room class, require all returned counts to match the cart range and reject otherwise with `InvalidArgumentException`. If selection is absent, bypass promotion. Use the best rule once, reduce each verified unit price with integer `Hotel_Booking_Money` units, recompute room line totals, compute `promotionDiscount = baseRoomSubtotal - reducedRoomSubtotal`, and expose an additive public promotion DTO. Keep addon prices unchanged. Do not modify the allowed KiotViet field list; the existing builder consumes the reduced verified `price`.

- [ ] **Step 5: Run focused and static checks.**

```powershell
E:\Xampp\php\php.exe tests/contract/promotion-quote.php
E:\Xampp\php\php.exe -l includes/domain/class-hotel-booking-quote-service.php
E:\Xampp\php\php.exe -l includes/domain/class-hotel-booking-quote-result.php
E:\Xampp\php\php.exe -l includes/domain/class-hotel-booking-order-builder.php
```

**Acceptance criteria:** quote total equals the sum of reduced verified room prices plus unchanged addons; exactly one highest rule applies; the order builder emits the same integer room price that quote validates.

**Dependencies:** Tasks 1 and 2.  
**Scope:** Medium, critical risk.

### Task 5: Replace single-cell calendar state with a rectangular selection

**Files:**
- Modify: `public/js/booking-demo.js`
- Modify: `public/css/booking-demo.css`
- Create: `tests/unit/BookingDemoSelectionTest.js`

**Interfaces:** Browser state becomes `{ branch, grid, selection: { roomClassIds, checkInTime, checkOutTime, slots } | null, quote, guest, busy }`. `selection` converts to current cart fields plus additive `slotSelection` only after all selected cells form one valid rectangle.

- [ ] **Step 1: Write a failing Node test for the pure selection helper.** Export or test a browser-independent helper that accepts selected cells and returns a canonical range only when every room has the same ordered cell index sequence.

```javascript
assert.deepStrictEqual(selectionFromCells(twoRoomsTwoCells), {
  roomClassIds: [10, 11], checkInTime: '…09:00…', checkOutTime: '…16:00…', slotCount: 2
});
assert.strictEqual(selectionFromCells(nonAdjacentCells), null);
```

- [ ] **Step 2: Run it and confirm RED.**

```powershell
node tests/unit/BookingDemoSelectionTest.js
```

- [ ] **Step 3: Implement selection behavior.** A first click starts a cell range. Later clicks may extend or shrink only an adjacent cell sequence for the same room range; selecting another room adds the same cell indices. A click that would create a different time range, skipped cell, unavailable cell, or non-rectangular set resets or rejects with visible guidance. Build `roomClasses` by grouping selected `roomClassId` values with quantity 1; include the exact selected cells as `slotSelection`; use the range's first and last timestamps for quote/create.

- [ ] **Step 4: Update accessible presentation.** Mark all selected cells with `aria-pressed="true"`, add a concise live selection summary, show verified quote promotion label/discount when `promotion` is non-null, and preserve keyboard button behavior. CSS must remain scoped under `.hb-calendar`.

- [ ] **Step 5: Verify.**

```powershell
node tests/unit/BookingDemoSelectionTest.js
node --check public/js/booking-demo.js
python bin/check-structure.py
python bin/check-strings.py
```

**Acceptance criteria:** no client field decides a discount; only valid rectangles reach quote; a matching quote visibly explains the one server-selected rule.

**Dependencies:** Task 4.  
**Scope:** Medium.

### Task 6: Cross-layer regression gate and handoff

**Files:**
- Modify: `docs/promotion-rules-spec.md`
- Modify: `IMPLEMENT-NOTE.md`

- [ ] **Step 1: Run the complete focused verification set.**

```powershell
E:\Xampp\php\php.exe tests/contract/calendar-schedule.php
E:\Xampp\php\php.exe tests/contract/promotion-rules.php
E:\Xampp\php\php.exe tests/contract/admin-promotion-settings.php
E:\Xampp\php\php.exe tests/contract/promotion-quote.php
node tests/unit/BookingDemoSelectionTest.js
node --check public/js/booking-demo.js
node --check admin/assets/promotion-settings.js
python bin/check-structure.py
python bin/check-strings.py
```

- [ ] **Step 2: Run lint and whitespace checks for every modified PHP/JS file.** Record exact commands and output in `IMPLEMENT-NOTE.md`.

- [ ] **Step 3: Inspect scope without staging ignored source.** Use `git status --short`, `git diff --check`, and direct file review. Run GitNexus `detect_changes()` if it becomes available; otherwise record that fallback was used.

- [ ] **Step 4: Perform human-authorized browser and KiotViet checks.** In a logged-in WordPress session verify admin add/toggle/delete and calendar mouse/keyboard selection. Do not call live booking creation or KiotViet `POST /public/order` without separate test data and authorization.

**Acceptance criteria:** every automated check above passes; manual checks are recorded as run or explicitly pending; no unrelated workspace change is staged or committed.

**Dependencies:** Tasks 1–5.  
**Scope:** Small.

## Checkpoints

### Foundation checkpoint — after Tasks 1–2

- [ ] Schedule cell order is shared by grid and validator.
- [ ] Rule selection is deterministic, branch-isolated, and unable to resurrect legacy rules.
- [ ] Focused tests and PHP lint pass.

### Server-price checkpoint — after Task 4

- [ ] Required blast-radius review has been recorded before editing price/order symbols.
- [ ] A forged client discount cannot change quote or KiotViet price.
- [ ] Quote and order-builder regression tests pass.

### Complete checkpoint — after Tasks 5–6

- [ ] Selection UI communicates one valid rectangle accessibly.
- [ ] Admin settings are capability/nonce/sanitize protected.
- [ ] Automated results, scope check, and pending live verification are documented.

## Risks and mitigations

| Risk | Impact | Mitigation |
| --- | --- | --- |
| Schedule is currently keyed by branch/room names, not IDs | High | Match only verified KiotViet room names, keep the existing filter, and reject ambiguous/missing schedule ranges. |
| Unit-price rounding differs from quote total | Critical | Derive quote totals from the same reduced `Hotel_Booking_Money` unit values serialized by `to_kiotviet_amount()`; test a non-divisible price. |
| Modified client sends forged slot count or discount | High | Request parser ignores price fields; quote counts schedule cells server-side from only branch/time/room selections. |
| KiotViet creates a real order during verification | High | Do not POST live without user-provided disposable data and explicit authorization. |
| Plugin source is ignored by Git | Medium | Keep an explicit scope check and do not stage partial plugin files until repository policy changes. |

## Plan self-review

- Spec coverage: Tasks 1 and 5 implement adjacent-cell selection; Tasks 2 and 3 implement per-branch setup; Task 4 implements best-rule price authority and KiotViet compatibility; Task 6 covers verification and handoff.
- Placeholder scan: no deferred implementation markers or unnamed interfaces are used.
- Interface consistency: Task 1 defines `selected_range`; Task 2 defines `best_match`; Task 4 consumes both and parses additive `slotSelection`; Task 5 emits that selection; no new REST endpoint is required.
