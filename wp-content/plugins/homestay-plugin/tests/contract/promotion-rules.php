<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';

/**
 * Catches a regression where invalid branch rules match, thresholds are treated
 * as OR, a higher eligible percentage is missed, or legacy rules are revived.
 */
function promotion_rules_test(): void {
    hotel_booking_test_reset();

    $raw = [
        7 => [
            ['id' => 'two', 'active' => '1', 'minimumConsecutiveSlots' => '2', 'minimumRooms' => '1', 'percent' => '25'],
            ['id' => 'three', 'active' => true, 'minimumConsecutiveSlots' => 3, 'minimumRooms' => 1, 'percent' => 30],
            ['id' => 'inactive', 'active' => '0', 'minimumConsecutiveSlots' => 1, 'minimumRooms' => 1, 'percent' => 99],
            ['id' => '', 'active' => true, 'minimumConsecutiveSlots' => 2, 'minimumRooms' => 1, 'percent' => 20],
            ['id' => 'bad-slots', 'active' => true, 'minimumConsecutiveSlots' => 0, 'minimumRooms' => 1, 'percent' => 20],
            ['id' => 'bad-percent', 'active' => true, 'minimumConsecutiveSlots' => 2, 'minimumRooms' => 1, 'percent' => 101],
        ],
        9 => [
            ['id' => 'other-branch', 'active' => true, 'minimumConsecutiveSlots' => 1, 'minimumRooms' => 1, 'percent' => 40],
        ],
        11 => [
            ['id' => 'first-tie', 'active' => true, 'minimumConsecutiveSlots' => 2, 'minimumRooms' => 1, 'percent' => 35],
            ['id' => 'second-tie', 'active' => true, 'minimumConsecutiveSlots' => 3, 'minimumRooms' => 1, 'percent' => 35],
        ],
        0 => [
            ['id' => 'invalid-branch', 'active' => true, 'minimumConsecutiveSlots' => 1, 'minimumRooms' => 1, 'percent' => 50],
        ],
    ];

    update_option(Hotel_Booking_Branch_Promotion_Rules::OPTION, $raw);
    update_option(Hotel_Booking_Promotion_Engine::OPTION, [[
        'ruleCode' => 'legacy', 'active' => true, 'percent' => 90, 'appliesTo' => 'all',
    ]]);

    $sanitized = Hotel_Booking_Branch_Promotion_Rules::sanitize($raw);
    assert(count($sanitized[7]) === 4);
    assert(str_starts_with($sanitized[7][3]['id'], 'hbpr_'));
    assert(!isset($sanitized[0]));
    assert(Hotel_Booking_Branch_Promotion_Rules::for_branch(7)[0]['active'] === true);
    assert(Hotel_Booking_Branch_Promotion_Rules::for_branch(7)[2]['active'] === false);

    $engine = new Hotel_Booking_Promotion_Engine();
    assert($engine->best_match(7, 3, 1)['id'] === 'three');
    assert($engine->best_match(7, 2, 1)['id'] === 'two');
    assert($engine->best_match(7, 3, 0) === null);
    assert($engine->best_match(7, 1, 5) === null);
    assert($engine->best_match(9, 1, 1)['id'] === 'other-branch');
    assert($engine->best_match(11, 3, 1)['id'] === 'first-tie');
    assert($engine->best_match(7, 99, 99)['percent'] === 30);
    assert($engine->for_room_classes([10])[10] === null);
    $legacyApply = $engine->apply([[
        'id' => 10,
        'quantity' => 1,
        'lineTotal' => Hotel_Booking_Money::from(500000),
    ]]);
    assert($legacyApply['discount']->is_zero());
    assert($legacyApply['applied'] === []);

    echo "PASS: branch promotion rules are sanitized, isolated, and select one best match\n";
}

promotion_rules_test();
