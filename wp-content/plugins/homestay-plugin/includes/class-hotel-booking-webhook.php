<?php
defined('ABSPATH') || exit;
final class Hotel_Booking_Webhook { public static function is_valid(string $data,string $timestamp,string $retailerCode,string $secretKey,string $signature): bool { if($data===''||$timestamp===''||$retailerCode===''||$secretKey===''||$signature==='') return false; return hash_equals(hash_hmac('sha256',$data.$timestamp.$retailerCode.$secretKey,$secretKey),$signature); } public static function is_fresh(string $timestamp,int $now,int $maxAge): bool { return ctype_digit($timestamp)&&$maxAge>0&&abs($now-(int)$timestamp)<=$maxAge; } }
