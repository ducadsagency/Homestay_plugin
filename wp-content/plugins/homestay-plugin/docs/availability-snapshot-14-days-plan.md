# Availability Snapshot 14 Days Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Render a safe, automatically rolling 14-day booking calendar by serving cached two-day availability snapshots for room classes.

**Architecture:** Keep `Hotel_Booking_Availability_Grid` as the sole live KiotViet reader for one/two-day chunks. Add a transient-backed snapshot repository and a service that merges seven cached chunks into a 14-day response, queues missing chunks through the existing scheduler, and exposes only freshness metadata to the browser. Booking/quote remain live-verified and catalog invalidation marks the affected branch snapshot stale.

**Tech Stack:** WordPress/PHP 8.1, WordPress transients, Action Scheduler with WP-Cron fallback, WordPress REST API, vanilla JavaScript, Node contract tests.

**Spec:** `nangtho/wp-content/plugins/homestay-plugin/docs/availability-snapshot-14-days-spec.md`

## Global Constraints

- Work only under `nangtho/wp-content/plugins/homestay-plugin`.
- Snapshot only represents room classes; do not display or accept a physical `roomId`.
- Never send unverified price, quantity, availability, discount, or total from the browser to KiotViet.
- One refresh job covers exactly two days; jobs for the same range are separated by at least 70 seconds.
- Do not add a database table, migration, dependency, or undocumented KiotViet field.
- A `POST /quote` or `POST /bookings` must still verify availability live.
- Do not create a real KiotViet order during tests.

---

## File Structure

| File | Responsibility |
| --- | --- |
| `includes/domain/class-hotel-booking-availability-snapshot.php` | Pure 14-day range/chunk calculation, immutable response metadata and chunk merge. |
| `includes/repository/class-hotel-booking-availability-snapshot-repository.php` | Store/retrieve/invalidate a normalized two-day grid in WordPress transients. |
| `includes/domain/class-hotel-booking-availability-snapshot-service.php` | Read seven chunks, queue missing refreshes, refresh one chunk live, build public 14-day response. |
| `includes/sync/class-hotel-booking-scheduler.php` | Register and de-duplicate two-day snapshot jobs. |
| `includes/class-hotel-booking-deactivator.php` | Clear queued snapshot jobs on deactivate. |
| `includes/kiotviet/class-hotel-booking-catalog-gateway.php` | Mark a branch snapshot stale when availability invalidates. |
| `includes/rest/class-hotel-booking-catalog-controller.php` | Serve snapshot response for `days=14`; preserve live 1–2-day behaviour. |
| `public/class-hotel-booking-shortcode.php` | Localize the configured KiotViet timezone. |
| `public/js/booking-demo.js` | Request 14 days, render freshness state and roll to the new local KiotViet day. |
| `tests/contract/availability-snapshot.php` | Pure range, merge and stale/pending response contract. |
| `tests/contract/booking-selection.js` | Browser-independent 14-day paging/timezone helper contract. |

## Task 1: Pure snapshot range and merge contract

**Files:**
- Create: `includes/domain/class-hotel-booking-availability-snapshot.php`
- Create: `tests/contract/availability-snapshot.php`

**Interfaces:**
- Produces `Hotel_Booking_Availability_Snapshot::chunk_starts(DateTimeImmutable $from): array<int,DateTimeImmutable>`.
- Produces `Hotel_Booking_Availability_Snapshot::merge(int $branchId, DateTimeImmutable $from, array $chunks): array<string,mixed>`.
- Each returned chunk start is midnight in `Hotel_Booking_Settings::kiotviet_timezone()` and seven starts differ by two days.

- [ ] **Step 1: Write the failing contract test**

```php
$starts = Hotel_Booking_Availability_Snapshot::chunk_starts(
    new DateTimeImmutable('2030-01-10T00:00:00+07:00')
);
hb_contract_same(
    ['2030-01-10', '2030-01-12', '2030-01-14', '2030-01-16', '2030-01-18', '2030-01-20', '2030-01-22'],
    array_map(static fn(DateTimeImmutable $day): string => $day->format('Y-m-d'), $starts),
    'Snapshot 14 ngày phải gồm bảy lô hai ngày.'
);
```

- [ ] **Step 2: Run the contract test and verify it fails**

Run: `E:\Xampp\php\php.exe tests/contract/availability-snapshot.php`  
Expected: fail because `Hotel_Booking_Availability_Snapshot` does not exist.

- [ ] **Step 3: Implement the smallest pure domain class**

```php
final class Hotel_Booking_Availability_Snapshot {
    public const PAGE_DAYS = 14;
    public const CHUNK_DAYS = 2;
    public const CHUNK_COUNT = 7;

    /** @return array<int,DateTimeImmutable> */
    public static function chunk_starts(DateTimeImmutable $from): array {
        $from = $from->setTimezone(Hotel_Booking_Settings::kiotviet_timezone())->setTime(0, 0);
        return array_map(
            static fn(int $index): DateTimeImmutable => $from->modify('+' . ($index * self::CHUNK_DAYS) . ' days'),
            range(0, self::CHUNK_COUNT - 1)
        );
    }
}
```

Implement `merge()` so it accepts only chunks whose `from`, `days`, branch and `rooms` shape match; preserves date/room ordering; returns `snapshot.updatedAt`, `pendingChunks`, `totalChunks` and `stale`; never invents an `available` slot for a missing chunk.

- [ ] **Step 4: Extend the contract test**

Test a complete seven-chunk response, a response missing chunks 3–5, a stale chunk, no duplicate date/slot records, and a `booked` status surviving merge.

- [ ] **Step 5: Run checks**

Run:

```powershell
E:\Xampp\php\php.exe tests/contract/availability-snapshot.php
E:\Xampp\php\php.exe -l includes/domain/class-hotel-booking-availability-snapshot.php
```

Expected: PASS and no syntax errors.

- [ ] **Step 6: Commit checkpoint**

```powershell
git add nangtho/wp-content/plugins/homestay-plugin/includes/domain/class-hotel-booking-availability-snapshot.php nangtho/wp-content/plugins/homestay-plugin/tests/contract/availability-snapshot.php
git commit -m "feat: define availability snapshot chunks"
```

## Task 2: Transient repository and snapshot refresh service

**Files:**
- Create: `includes/repository/class-hotel-booking-availability-snapshot-repository.php`
- Create: `includes/domain/class-hotel-booking-availability-snapshot-service.php`
- Modify: `tests/contract/availability-snapshot.php`

**Interfaces:**
- Produces repository methods `get(int $branchId, string $from): ?array`, `put(int $branchId, string $from, array $grid): void`, `mark_stale(?int $branchId = null): void`.
- Produces service methods `fourteen_day_grid(int $branchId, DateTimeImmutable $from): array`, `refresh_chunk(int $branchId, string $from): void`, `invalidate(?int $branchId = null): void`.
- Consumes live `Hotel_Booking_Availability_Grid::for_branch($branchId, $from, 2)` only from `refresh_chunk()`.

- [ ] **Step 1: Write failing fake-repository tests**

Create an in-memory test double with the same `get`/`put` methods. Assert `fourteen_day_grid()` reads cache only, queues exactly seven starts when empty, and returns:

```php
['snapshot' => ['pendingChunks' => 7, 'totalChunks' => 7, 'stale' => true]]
```

Assert `refresh_chunk(7, '2030-01-10')` calls the fake catalog exactly 26 times for the 13 hourly slots across two days and writes one normalized chunk.

- [ ] **Step 2: Run the test and verify it fails**

Run: `E:\Xampp\php\php.exe tests/contract/availability-snapshot.php`  
Expected: fail because the service/repository do not exist.

- [ ] **Step 3: Implement transient persistence**

Use one hashed transient key per `(cache epoch, branchId, chunk start)` and a bounded TTL declared in the repository. Store only normalized public grid data plus ISO-8601 `updatedAt`; do not store raw KiotViet responses, orders or customer data.

```php
private function key(int $branchId, string $from): string {
    return 'hb_availability_snapshot_' . md5($this->epoch() . '|' . $branchId . '|' . $from);
}
```

`mark_stale()` must advance only the snapshot epoch option; it must not delete unrelated catalog caches.

- [ ] **Step 4: Implement service with injected queue callback**

```php
public function fourteen_day_grid(int $branchId, DateTimeImmutable $from): array {
    $chunks = [];
    foreach (Hotel_Booking_Availability_Snapshot::chunk_starts($from) as $index => $start) {
        $chunk = $this->repository->get($branchId, $start->format('Y-m-d'));
        if ($chunk === null) {
            ($this->enqueue)($branchId, $start->format('Y-m-d'), $index * 70);
        }
        $chunks[] = $chunk;
    }
    return Hotel_Booking_Availability_Snapshot::merge($branchId, $from, $chunks);
}
```

The production factory must inject `Hotel_Booking_Scheduler::enqueue_availability_snapshot`. `refresh_chunk()` must reject malformed dates/branch IDs before it calls KiotViet.

- [ ] **Step 5: Run tests and lint**

```powershell
E:\Xampp\php\php.exe tests/contract/availability-snapshot.php
E:\Xampp\php\php.exe -l includes/repository/class-hotel-booking-availability-snapshot-repository.php
E:\Xampp\php\php.exe -l includes/domain/class-hotel-booking-availability-snapshot-service.php
```

- [ ] **Step 6: Commit checkpoint**

```powershell
git add nangtho/wp-content/plugins/homestay-plugin/includes/repository/class-hotel-booking-availability-snapshot-repository.php nangtho/wp-content/plugins/homestay-plugin/includes/domain/class-hotel-booking-availability-snapshot-service.php nangtho/wp-content/plugins/homestay-plugin/tests/contract/availability-snapshot.php
git commit -m "feat: cache availability snapshot chunks"
```

## Task 3: Scheduler, invalidation and REST integration

**Files:**
- Modify: `includes/sync/class-hotel-booking-scheduler.php`
- Modify: `includes/class-hotel-booking-deactivator.php`
- Modify: `includes/kiotviet/class-hotel-booking-catalog-gateway.php`
- Modify: `includes/rest/class-hotel-booking-catalog-controller.php`
- Modify: `tests/contract/availability-snapshot.php`
- Modify: `docs/rest-api.md`
- Modify: `docs/openapi.json`

**Interfaces:**
- Produces `Hotel_Booking_Scheduler::enqueue_availability_snapshot(int $branchId, string $from, int $delay = 0): void`.
- Produces hook `hotel_booking_refresh_availability_snapshot` with positional arguments `(int $branchId, string $from)`.
- `GET /availability-grid?days=14` returns a snapshot response; values 1–2 keep their existing direct availability response.

- [ ] **Step 1: Add failing scheduler/response tests**

Assert seven enqueue calls have dates two days apart and delays `[0, 70, 140, 210, 280, 350, 420]`. Assert an invalid branch or date schedules nothing. Assert a 14-day REST result reports pending metadata without invoking the live grid synchronously.

- [ ] **Step 2: Run the contract test and verify it fails**

Run: `E:\Xampp\php\php.exe tests/contract/availability-snapshot.php`  
Expected: fail because no snapshot scheduler hook/public response path exists.

- [ ] **Step 3: Add the scheduler hook without changing existing order jobs**

Add a separate hook constant and callback:

```php
public const HOOK_REFRESH_AVAILABILITY_SNAPSHOT = 'hotel_booking_refresh_availability_snapshot';

add_action(self::HOOK_REFRESH_AVAILABILITY_SNAPSHOT, static function ($branchId, $from): void {
    Hotel_Booking_Availability_Snapshot_Service::create()
        ->refresh_chunk((int) $branchId, self::first_string($from));
}, 10, 2);
```

Implement the new enqueue method with arguments `[$branchId, $from]`; preserve current one-argument order/webhook behaviour. Deactivation clears the new hook through both WordPress and Action Scheduler APIs.

- [ ] **Step 4: Cascade invalidation and route 14-day requests**

In `Hotel_Booking_Catalog_Gateway::invalidate()`, invoke snapshot invalidation after advancing the existing catalog epoch. In the REST controller, instantiate snapshot service only for `days === 14`; `days` 1–2 continue to call `Hotel_Booking_Availability_Grid` live. Do not raise the public rate limit or remove validation.

- [ ] **Step 5: Document public contract**

Add the `snapshot` object with `updatedAt`, `pendingChunks`, `totalChunks`, and `stale` to `docs/rest-api.md` and `docs/openapi.json`. Mark it read-only and state that pending chunks are not bookable.

- [ ] **Step 6: Run checks**

```powershell
E:\Xampp\php\php.exe tests/contract/availability-snapshot.php
E:\Xampp\php\php.exe -l includes/sync/class-hotel-booking-scheduler.php
E:\Xampp\php\php.exe -l includes/class-hotel-booking-deactivator.php
E:\Xampp\php\php.exe -l includes/kiotviet/class-hotel-booking-catalog-gateway.php
E:\Xampp\php\php.exe -l includes/rest/class-hotel-booking-catalog-controller.php
```

- [ ] **Step 7: Commit checkpoint**

```powershell
git add nangtho/wp-content/plugins/homestay-plugin/includes/sync/class-hotel-booking-scheduler.php nangtho/wp-content/plugins/homestay-plugin/includes/class-hotel-booking-deactivator.php nangtho/wp-content/plugins/homestay-plugin/includes/kiotviet/class-hotel-booking-catalog-gateway.php nangtho/wp-content/plugins/homestay-plugin/includes/rest/class-hotel-booking-catalog-controller.php nangtho/wp-content/plugins/homestay-plugin/docs/rest-api.md nangtho/wp-content/plugins/homestay-plugin/docs/openapi.json nangtho/wp-content/plugins/homestay-plugin/tests/contract/availability-snapshot.php
git commit -m "feat: serve queued 14 day availability snapshots"
```

## Task 4: Shortcode 14-day rendering and midnight rollover

**Files:**
- Modify: `public/class-hotel-booking-shortcode.php`
- Modify: `public/js/booking-demo.js`
- Modify: `public/css/booking-demo.css`
- Modify: `tests/contract/booking-selection.js`

**Interfaces:**
- Produces localized `hotelBookingDemo.timezone` equal to `Hotel_Booking_Settings::kiotviet_timezone()->getName()`.
- Browser helper `calendarPager.today(timezone): string` produces `YYYY-MM-DD` in that timezone.
- Browser state contains `grid.snapshot`; pending/stale chunks cannot be selected.

- [ ] **Step 1: Write failing JavaScript contracts**

```js
assert.strictEqual(selection.pager.days, 14, 'calendar requests fourteen days per snapshot page');
assert.strictEqual(selection.pager.today('Asia/Ho_Chi_Minh', new Date('2030-01-10T17:30:00Z')), '2030-01-11');
```

Add a pure renderer/helper test that a snapshot with `pendingChunks: 3` returns a status label and never reports a pending slot as selectable.

- [ ] **Step 2: Run the test and verify it fails**

Run: `node tests/contract/booking-selection.js`  
Expected: fail because `days` is currently 2 and timezone-aware `today()` does not exist.

- [ ] **Step 3: Localize timezone and switch request size**

Add only a timezone name to shortcode configuration:

```php
'timezone' => Hotel_Booking_Settings::kiotviet_timezone()->getName(),
```

Change `CALENDAR_PAGE_DAYS` to 14 and implement `calendarPager.today(timezone, now)` with `Intl.DateTimeFormat('en-CA', { timeZone: timezone, year: 'numeric', month: '2-digit', day: '2-digit' })`. Do not derive booking dates from the browser's local timezone.

- [ ] **Step 4: Render snapshot freshness and roll over**

Render `Cập nhật lúc …` when `updatedAt` exists and `Đang đồng bộ X/7 lô` when `pendingChunks > 0`. Keep details/confirm disabled until selected slots come from verified chunks. In `Calendar`, check once per minute whether `calendarPager.today(config.timezone)` differs from `state.pageStart`; if it differs, set `pageStart` to today, clear selection/quote and call `loadGrid()`.

Use existing branch-button visual styling for any retained previous/next controls; each movement shifts by 14 days. Add only focused CSS for snapshot status, stale notice and mobile wrapping.

- [ ] **Step 5: Run JavaScript checks**

```powershell
node tests/contract/booking-selection.js
node --check public/js/booking-demo.js
E:\Xampp\php\php.exe -l public/class-hotel-booking-shortcode.php
```

- [ ] **Step 6: Browser verification without booking**

Open the shortcode on localhost and confirm its first network call is `availability-grid` with `days=14`; confirm the UI either shows all 14 cached dates or the explicit pending message. Do not click the submit button or make a POST booking.

- [ ] **Step 7: Commit checkpoint**

```powershell
git add nangtho/wp-content/plugins/homestay-plugin/public/class-hotel-booking-shortcode.php nangtho/wp-content/plugins/homestay-plugin/public/js/booking-demo.js nangtho/wp-content/plugins/homestay-plugin/public/css/booking-demo.css nangtho/wp-content/plugins/homestay-plugin/tests/contract/booking-selection.js
git commit -m "feat: render fourteen day availability snapshots"
```

## Task 5: End-to-end regression verification and release notes

**Files:**
- Modify: `docs/availability-snapshot-14-days-spec.md`
- Modify: `IMPLEMENT-NOTE.md`

- [ ] **Step 1: Run all relevant static/contract checks after the final edit**

```powershell
E:\Xampp\php\php.exe tests/contract/availability-snapshot.php
E:\Xampp\php\php.exe tests/contract/calendar-schedule.php
E:\Xampp\php\php.exe tests/contract/promotion-quote.php
node tests/contract/booking-selection.js
node --check public/js/booking-demo.js
python bin/check-structure.py
python bin/check-strings.py
git diff --check
```

Expected: all new checks pass. If `git diff --check` reports only known historical whitespace in `IMPLEMENT-NOTE.md`, record it separately; do not silently alter unrelated history.

- [ ] **Step 2: Confirm invalidation path manually**

Use a local fake/test fixture to invoke branch snapshot invalidation and verify `stale: true` plus requeue metadata. Do not invoke `POST /bookings` against KiotViet.

- [ ] **Step 3: Update the spec implementation status**

Set the spec status to implemented, record actual snapshot TTL and observed warm-up duration, and state whether Action Scheduler or WP-Cron is active on the target site.

- [ ] **Step 4: Commit checkpoint**

```powershell
git add nangtho/wp-content/plugins/homestay-plugin/docs/availability-snapshot-14-days-spec.md IMPLEMENT-NOTE.md
git commit -m "docs: verify availability snapshot rollout"
```

## Plan Self-Review

- **Spec coverage:** Tasks 1–2 implement seven two-day snapshots and pending/stale merge; Task 3 implements delayed jobs, invalidation and REST response; Task 4 implements UI, timezone rollover and non-selectability; Task 5 verifies every stated completion criterion. Quote and booking live verification are explicitly preserved in Global Constraints and never changed.
- **Placeholder scan:** No TODO/TBD markers or undefined interfaces remain. New symbols are introduced in the interface block of the task that creates them.
- **Type consistency:** Scheduler uses `(int $branchId, string $from)` throughout; chunks always use `Y-m-d`; frontend uses `snapshot.pendingChunks`, `snapshot.totalChunks`, `snapshot.stale` and `snapshot.updatedAt` consistently with the REST shape.

## Execution Handoff

Plan complete and saved to `nangtho/wp-content/plugins/homestay-plugin/docs/availability-snapshot-14-days-plan.md`.

Execution should proceed inline in this session because the worktree already contains user changes that must be preserved; each task requires a review/test checkpoint before the next task starts.
