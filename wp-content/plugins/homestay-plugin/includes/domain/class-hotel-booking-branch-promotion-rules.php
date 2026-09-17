<?php
/**
 * Kho rule khuyến mãi theo chi nhánh.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Branch_Promotion_Rules {
    public const OPTION = 'hotel_booking_branch_promotion_rules';

    /**
     * @return array<int,array{id:string,active:bool,minimumConsecutiveSlots:int,minimumRooms:int,percent:int}>
     */
    public static function for_branch(int $branchId): array {
        $rules = self::sanitize(get_option(self::OPTION, []));
        return $rules[$branchId] ?? [];
    }

    /**
     * @return array<int,array<int,array{id:string,active:bool,minimumConsecutiveSlots:int,minimumRooms:int,percent:int}>>
     */
    public static function sanitize(mixed $raw): array {
        if (!is_array($raw)) {
            return [];
        }

        $existingIds = self::existing_ids(get_option(self::OPTION, []));
        $sanitized = [];
        foreach ($raw as $branchId => $rules) {
            $branchId = self::positive_int($branchId);
            if ($branchId === null || !is_array($rules)) {
                continue;
            }

            $branchRules = [];
            $usedIds = [];
            foreach ($rules as $rule) {
                $normalized = self::sanitize_rule($rule, $existingIds[$branchId] ?? [], $usedIds);
                if ($normalized !== null) {
                    $branchRules[] = $normalized;
                    $usedIds[$normalized['id']] = true;
                }
            }
            if ($branchRules !== []) {
                $sanitized[$branchId] = $branchRules;
            }
        }

        return $sanitized;
    }

    /**
     * @param array<string,bool> $existingIds IDs read from the stored option for this branch.
     * @param array<string,bool> $usedIds IDs already retained during this save.
     * @return array{id:string,active:bool,minimumConsecutiveSlots:int,minimumRooms:int,percent:int}|null
     */
    private static function sanitize_rule(mixed $rule, array $existingIds, array $usedIds): ?array {
        if (!is_array($rule)) {
            return null;
        }

        $active = array_key_exists('active', $rule) ? self::boolean($rule['active']) : null;
        $minimumSlots = array_key_exists('minimumConsecutiveSlots', $rule)
            ? self::positive_int($rule['minimumConsecutiveSlots'])
            : null;
        $minimumRooms = array_key_exists('minimumRooms', $rule)
            ? self::positive_int($rule['minimumRooms'])
            : null;
        $percent = array_key_exists('percent', $rule) ? self::positive_int($rule['percent']) : null;

        if ($active === null || $minimumSlots === null || $minimumRooms === null || $percent === null || $percent > 100) {
            return null;
        }

        $postedId = isset($rule['id']) && is_string($rule['id']) ? sanitize_text_field($rule['id']) : '';
        $id = $postedId !== '' && isset($existingIds[$postedId]) && !isset($usedIds[$postedId])
            ? $postedId
            : self::new_id($existingIds, $usedIds);

        return [
            'id' => $id,
            'active' => $active,
            'minimumConsecutiveSlots' => $minimumSlots,
            'minimumRooms' => $minimumRooms,
            'percent' => $percent,
        ];
    }

    /** @return array<int,array<string,bool>> */
    private static function existing_ids(mixed $raw): array {
        if (!is_array($raw)) {
            return [];
        }

        $ids = [];
        foreach ($raw as $branchId => $rules) {
            $branchId = self::positive_int($branchId);
            if ($branchId === null || !is_array($rules)) {
                continue;
            }
            foreach ($rules as $rule) {
                if (!is_array($rule) || !isset($rule['id']) || !is_string($rule['id'])) {
                    continue;
                }
                $id = sanitize_text_field($rule['id']);
                if ($id !== '') {
                    $ids[$branchId][$id] = true;
                }
            }
        }
        return $ids;
    }

    /** @param array<string,bool> $existingIds @param array<string,bool> $usedIds */
    private static function new_id(array $existingIds, array $usedIds): string {
        do {
            $uuid = function_exists('wp_generate_uuid4')
                ? wp_generate_uuid4()
                : bin2hex(random_bytes(16));
            $id = 'hbpr_' . str_replace('-', '', $uuid);
        } while (isset($existingIds[$id]) || isset($usedIds[$id]));

        return $id;
    }

    private static function positive_int(mixed $value): ?int {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);
        if (!preg_match('/^[1-9][0-9]*$/', $value)) {
            return null;
        }

        $integer = (int) $value;
        return $integer > 0 ? $integer : null;
    }

    private static function boolean(mixed $value): ?bool {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) && ($value === 0 || $value === 1)) {
            return $value === 1;
        }
        if (!is_string($value)) {
            return null;
        }

        return match (strtolower(trim($value))) {
            '1', 'true', 'on', 'yes' => true,
            '0', 'false', 'off', 'no', '' => false,
            default => null,
        };
    }
}
